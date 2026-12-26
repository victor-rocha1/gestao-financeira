<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\CicloDoCartao;

/**
 * Compra no cartão de crédito (HU-16), à vista ou parcelada.
 *
 * Cada parcela tem duas linhas: a categoria recebe a parcela no mês dela, a partir do mês da
 * compra (D1), e o cartão perde a parcela na fatura dela (CicloDoCartao). Os centavos que
 * sobram da divisão vão para as primeiras parcelas. As faturas que faltam são criadas na mesma
 * transação: se a gravação for recusada, nenhuma fica.
 */
final class LancarCompraNoCartao
{
    use LocatorAwareTrait;

    public const MAXIMO_DE_PARCELAS = 48;

    public function __construct(private readonly GravarLancamento $gravar)
    {
    }

    /**
     * @param array{valor_centavos: int, categoria_id: int, cartao_id: int, parcelas: int, data: \Cake\I18n\Date, descricao: string|null, chave_envio: string} $compra
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function executar(array $compra): Lancamento
    {
        $parcelas = $compra['parcelas'];
        if ($parcelas < 1 || $parcelas > self::MAXIMO_DE_PARCELAS) {
            throw new LancamentoRecusadoException('Escolha de 1 a ' . self::MAXIMO_DE_PARCELAS . ' parcelas.');
        }
        if ($compra['valor_centavos'] < $parcelas) {
            throw new LancamentoRecusadoException('Cada parcela precisa de pelo menos um centavo.');
        }
        $cartao = $this->cartao($compra['cartao_id']);
        $pessoa = $compra['pessoa_id'] ?? null;
        if ($pessoa !== null) {
            $parte = (int)($compra['parte_centavos'] ?? 0);
            if ($parte <= 0 || $parte >= $compra['valor_centavos']) {
                throw new LancamentoRecusadoException('A parte dela precisa ser maior que zero e menor que o valor.');
            }
            if (!$this->fetchTable('Financeiro.Contas')->pessoaAtiva($pessoa)) {
                throw new LancamentoRecusadoException('Escolha de quem é.');
            }
        }

        /** @var \Financeiro\Model\Entity\Lancamento */
        return $this->fetchTable('Financeiro.Faturas')->getConnection()->transactional(
            fn(): Lancamento => $this->gravar->criar([
                'chave_envio' => $compra['chave_envio'],
                'tipo' => TipoLancamento::CompraCartao->value,
                'data' => $compra['data'],
                'descricao' => $compra['descricao'],
                'valor_total_centavos' => $compra['valor_centavos'],
                'parcelas' => $parcelas,
                'linhas' => $this->linhas($cartao, $compra),
            ]),
        );
    }

    /**
     * Cartão ativo do perfil aberto, com a conta.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function cartao(int $id): Cartao
    {
        $tabela = $this->fetchTable('Financeiro.Cartoes');
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $tabela->find()
            ->contain(['Contas'])
            ->where([$tabela->aliasField('id') => $id, 'Contas.arquivada_em IS' => null])
            ->first();
        if ($cartao === null) {
            throw new LancamentoRecusadoException('Escolha o cartão.');
        }

        return $cartao;
    }

    /**
     * @param array<string, mixed> $compra
     * @return array<int, array<string, mixed>>
     */
    private function linhas(Cartao $cartao, array $compra): array
    {
        /** @var \Cake\I18n\Date $data */
        $data = $compra['data'];
        $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);
        $parcelado = $compra['parcelas'] > 1;
        $meses = $ciclo->faturasDasParcelas($data, $compra['parcelas']);
        $valores = Dinheiro::dividir($compra['valor_centavos'], $compra['parcelas']);
        $pessoa = $compra['pessoa_id'] ?? null;
        $parte = $pessoa === null ? 0 : (int)$compra['parte_centavos'];
        $linhas = [
            ...self::linhasDaCategoria($compra['categoria_id'], $data, $valores, $parte, $parcelado),
            ...self::linhasDasFaturas($cartao, $valores, $meses, $parcelado),
        ];
        // A parte da pessoa (HU-36) é o que ela deve, de uma vez, fora das parcelas.
        if ($pessoa !== null) {
            $linhas[] = ['conta_id' => $pessoa, 'valor_centavos' => $parte];
        }

        return $linhas;
    }

    /**
     * As linhas do cartão, uma por parcela na fatura dela.
     *
     * @param list<int> $valores O valor de cada parcela no cartão.
     * @param list<\Cake\I18n\Date> $meses O mês da fatura de cada parcela.
     * @return list<array<string, mixed>>
     */
    public static function linhasDasFaturas(Cartao $cartao, array $valores, array $meses, bool $parcelado): array
    {
        /** @var \Financeiro\Model\Table\FaturasTable $faturas */
        $faturas = TableRegistry::getTableLocator()->get('Financeiro.Faturas');
        $linhas = [];
        foreach ($valores as $indice => $valor) {
            $linhas[] = [
                'conta_id' => $cartao->conta_id,
                'valor_centavos' => -$valor,
                'fatura_id' => $faturas->garantir($cartao, $meses[$indice])->id,
                'parcela' => $parcelado ? $indice + 1 : null,
            ];
        }

        return $linhas;
    }

    /**
     * As linhas da categoria, uma por parcela no mês dela. Com parte de outra pessoa (HU-36),
     * cada parcela perde a sua fração dela; parcela que fica sem nada não tem linha.
     *
     * @param list<int> $valores O valor de cada parcela no cartão.
     * @return list<array<string, mixed>>
     */
    public static function linhasDaCategoria(int $categoriaId, Date $data, array $valores, int $parte, bool $parcelado): array
    {
        $dela = Dinheiro::dividir($parte, count($valores));
        $linhas = [];
        foreach ($valores as $indice => $valor) {
            $minha = $valor - $dela[$indice];
            if ($minha < 0) {
                throw new LancamentoRecusadoException('A parte dela ficaria maior que uma parcela.');
            }
            if ($minha === 0) {
                continue;
            }
            $linhas[] = [
                'categoria_id' => $categoriaId,
                'valor_centavos' => $minha,
                'competencia' => $data->firstOfMonth()->addMonths($indice),
                'parcela' => $parcelado ? $indice + 1 : null,
            ];
        }

        return $linhas;
    }
}
