<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\FaturasDoCartao;

/**
 * Editar e excluir uma compra no cartão (HU-20).
 *
 * Só as parcelas em faturas abertas mudam; as de faturas fechadas ou pagas ficam travadas
 * (Arquitetura, Cartões). Categoria e descrição mudam em todas. O valor total novo, menos o que
 * já está nas travadas, se divide pelas parcelas que faltam. Cada parcela fica na fatura em que
 * foi gravada, mesmo que o ciclo do cartão tenha mudado depois; as novas seguem uma por mês
 * depois da última. Cartão e data da compra não mudam aqui.
 *
 * Excluir sem parcela travada exclui a compra (volta com Restaurar); com travadas, tira só as
 * outras, como uma edição (volta com Desfazer). Tudo passa pela GravarLancamento, que guarda o
 * histórico para o Desfazer.
 */
final class EditarCompraNoCartao
{
    use LocatorAwareTrait;

    public const TUDO_TRAVADO = 'Todas as parcelas estão em faturas fechadas: só a categoria e a descrição mudam.';

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * @param array{valor_centavos: int, parcelas: int, categoria_id: int, descricao: string|null} $dados
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function editar(int $id, int $versao, array $dados): Lancamento
    {
        $compra = $this->compra($id);
        // A compra de antes de 2027 tem só as parcelas que faltam: quem a corrige é a Abertura.
        if ($compra['lancamento']->data->lessThan(new Date(GravarLancamento::INICIO))) {
            throw new LancamentoRecusadoException('Esta compra veio da Abertura: corrija no passo 4 da Abertura.');
        }
        $total = count($compra['parcelas']);
        $travadas = $compra['travadas'];
        $parcelas = $dados['parcelas'];
        $valor = $dados['valor_centavos'];
        if ($travadas === $total) {
            if ($parcelas !== $compra['lancamento']->parcelas || $valor !== $compra['lancamento']->valor_total_centavos) {
                throw new LancamentoRecusadoException(self::TUDO_TRAVADO);
            }
            $parcelas = $total;
        } elseif ($parcelas <= $travadas) {
            throw new LancamentoRecusadoException(sprintf('Escolha pelo menos %d parcelas: %d já estão em faturas fechadas.', $travadas + 1, $travadas));
        }
        if ($parcelas > LancarCompraNoCartao::MAXIMO_DE_PARCELAS) {
            throw new LancamentoRecusadoException('Escolha de 1 a ' . LancarCompraNoCartao::MAXIMO_DE_PARCELAS . ' parcelas.');
        }
        $resto = $valor - $compra['valor_travado'];
        if ($travadas < $total && $resto < $parcelas - $travadas) {
            throw new LancamentoRecusadoException($travadas === 0
                ? 'Cada parcela precisa de pelo menos um centavo.'
                : sprintf('O valor total precisa passar de %s, que já estão em faturas fechadas.', Formatador::formatarMoeda($compra['valor_travado'])));
        }

        return $this->gravar($id, $versao, $compra, $dados['categoria_id'], $dados['descricao'], $valor, $parcelas);
    }

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function excluir(int $id, int $versao): Lancamento
    {
        $compra = $this->compra($id);
        $travadas = $compra['travadas'];
        if ($travadas === 0) {
            return $this->gravar->excluir($id, $versao);
        }
        if ($travadas === count($compra['parcelas'])) {
            throw new LancamentoRecusadoException(self::TUDO_TRAVADO);
        }
        $lancamento = $compra['lancamento'];

        return $this->gravar($id, $versao, $compra, $compra['categoria_id'], $lancamento->descricao, $compra['valor_travado'], $travadas);
    }

    /**
     * @return array{lancamento: \Financeiro\Model\Entity\Lancamento, cartao: \Financeiro\Model\Entity\Cartao, categoria_id: int, parcelas: list<array{numero: int, mes: \Cake\I18n\Date, valor: int, travada: bool}>, travadas: int, valor_travado: int}
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function compra(int $id): array
    {
        $compra = (new FaturasDoCartao())->parcelasDaCompra($id, $this->hoje);
        if ($compra === null) {
            throw new LancamentoRecusadoException('Compra no cartão não encontrada.');
        }

        return $compra;
    }

    /**
     * Grava a compra com as travadas como estavam (só a categoria nova) e as outras refeitas.
     *
     * @param array<string, mixed> $compra
     */
    private function gravar(int $id, int $versao, array $compra, int $categoriaId, ?string $descricao, int $valor, int $parcelas): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $compra['lancamento'];
        /** @var \Financeiro\Model\Entity\Cartao $cartao */
        $cartao = $compra['cartao'];
        $travadas = $compra['travadas'];
        // Parcelada com parcela travada continua numerada ("Parcela 1 de 1"), mesmo que reste uma.
        $parcelado = $parcelas > 1 || ($travadas > 0 && $lancamento->parcelas > 1);
        $valores = array_column(array_slice($compra['parcelas'], 0, $travadas), 'valor');
        if ($parcelas > $travadas) {
            $valores = [...$valores, ...Dinheiro::dividir($valor - $compra['valor_travado'], $parcelas - $travadas)];
        }
        // Cada parcela fica na fatura gravada; as que passarem do que existia seguem uma por mês.
        $meses = array_column($compra['parcelas'], 'mes');
        $ultima = end($meses);
        for ($indice = 1; count($meses) < $parcelas; $indice++) {
            $meses[] = $ultima->addMonths($indice);
        }
        $meses = array_slice($meses, 0, $parcelas);

        /** @var \Financeiro\Model\Entity\Lancamento */
        return $this->fetchTable('Financeiro.Faturas')->getConnection()->transactional(
            fn(): Lancamento => $this->gravar->editar($id, $versao, [
                'tipo' => TipoLancamento::CompraCartao->value,
                'data' => $lancamento->data,
                'descricao' => $descricao,
                'valor_total_centavos' => $valor,
                'parcelas' => $parcelas,
                'linhas' => $this->linhas($cartao, $lancamento->data, $categoriaId, $valores, $meses, $parcelado),
            ]),
        );
    }

    /**
     * @param list<int> $valores
     * @param list<\Cake\I18n\Date> $meses
     * @return list<array<string, mixed>>
     */
    private function linhas(Cartao $cartao, Date $data, int $categoriaId, array $valores, array $meses, bool $parcelado): array
    {
        /** @var \Financeiro\Model\Table\FaturasTable $faturas */
        $faturas = $this->fetchTable('Financeiro.Faturas');
        $linhas = [];
        foreach ($valores as $indice => $valor) {
            $parcela = $parcelado ? $indice + 1 : null;
            $linhas[] = [
                'categoria_id' => $categoriaId,
                'valor_centavos' => $valor,
                'competencia' => $data->firstOfMonth()->addMonths($indice),
                'parcela' => $parcela,
            ];
            $linhas[] = [
                'conta_id' => $cartao->conta_id,
                'valor_centavos' => -$valor,
                'fatura_id' => $faturas->garantir($cartao, $meses[$indice])->id,
                'parcela' => $parcela,
            ];
        }

        return $linhas;
    }
}
