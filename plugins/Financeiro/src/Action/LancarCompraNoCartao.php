<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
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
        $linhas = [];
        foreach (Dinheiro::dividir($compra['valor_centavos'], $compra['parcelas']) as $indice => $valor) {
            $parcela = $parcelado ? $indice + 1 : null;
            $linhas[] = [
                'categoria_id' => $compra['categoria_id'],
                'valor_centavos' => $valor,
                'competencia' => $data->firstOfMonth()->addMonths($indice),
                'parcela' => $parcela,
            ];
            $linhas[] = [
                'conta_id' => $cartao->conta_id,
                'valor_centavos' => -$valor,
                'fatura_id' => $this->fatura($cartao, $ciclo, $meses[$indice]),
                'parcela' => $parcela,
            ];
        }

        return $linhas;
    }

    /**
     * A fatura do cartão no mês; se ainda não existe, é criada com as datas do ciclo.
     */
    private function fatura(Cartao $cartao, CicloDoCartao $ciclo, Date $mes): int
    {
        $faturas = $this->fetchTable('Financeiro.Faturas');
        $fatura = $faturas->find()->where([
            $faturas->aliasField('cartao_id') => $cartao->id,
            $faturas->aliasField('mes') => $mes,
        ])->first();
        if ($fatura === null) {
            $fatura = $faturas->saveOrFail($faturas->newEntity([
                'cartao_id' => $cartao->id,
                'mes' => $mes,
                'fecha_em' => $ciclo->fechamento($mes),
                'vence_em' => $ciclo->vencimento($mes),
            ]));
        }

        return (int)$fatura->get('id');
    }
}
