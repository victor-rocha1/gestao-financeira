<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\FaturasDoCartao;

/**
 * Pagar uma fatura (HU-18; Arquitetura, Cartões): tudo ou nada, numa transação.
 *
 * - O pagamento sai da conta e abate da fatura: cartão +valor (na fatura), conta −valor. Não é
 *   gasto: o gasto foi cada compra.
 * - Pagou parte de uma fatura já fechada: o restante passa para a fatura seguinte (cartão +
 *   nesta, − na seguinte) e os juros informados entram na seguinte como gasto da categoria
 *   escolhida (categoria +, cartão − na seguinte).
 * - Tudo num lançamento só: excluir ou desfazer leva o pagamento, o restante e os juros juntos.
 * - Parte de uma fatura ainda aberta é adiantamento: nada passa adiante.
 * - Só paga o que falta: nem fatura futura, nem mais do que falta.
 */
final class PagarFatura
{
    use LocatorAwareTrait;

    public function __construct(private readonly GravarLancamento $gravar)
    {
    }

    /**
     * @param array{valor_centavos: int, conta_id: int, data: \Cake\I18n\Date, juros_centavos: int, juros_categoria_id: int|null, chave_envio: string} $pagamento
     * @return array{pagamento: \Financeiro\Model\Entity\Lancamento, restante: int} Restante: o que passou para a fatura seguinte.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function executar(int $cartaoId, Date $mes, array $pagamento): array
    {
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->contain(['Contas'])->where(['Cartoes.id' => $cartaoId])->first();
        if ($cartao === null) {
            throw new LancamentoRecusadoException('Cartão não encontrado.');
        }
        $mes = $mes->firstOfMonth();
        $valor = $pagamento['valor_centavos'];
        $juros = $pagamento['juros_centavos'];
        $data = $pagamento['data'];
        if ($valor <= 0 || $juros < 0) {
            throw new LancamentoRecusadoException('Informe um valor maior que zero.');
        }
        if (!$this->contaQuePaga($pagamento['conta_id'])) {
            throw new LancamentoRecusadoException('Escolha a conta que paga a fatura.');
        }
        $fatura = (new FaturasDoCartao())->fatura($cartao, $mes, $data);
        if ($fatura['situacao'] === 'futura' || $fatura['falta'] === 0) {
            throw new LancamentoRecusadoException('Esta fatura não tem nada a pagar.');
        }
        if ($valor > $fatura['falta']) {
            throw new LancamentoRecusadoException('Maior que o que falta pagar: ' . Formatador::formatarMoeda($fatura['falta']) . '.');
        }
        $restante = 0;
        if ($valor < $fatura['falta'] && !$fatura['fecha_em']->greaterThan($data)) {
            $restante = $fatura['falta'] - $valor;
        }
        if ($juros > 0 && $restante === 0) {
            throw new LancamentoRecusadoException('Juros só entram no pagamento parcial de uma fatura fechada.');
        }
        if ($juros > 0 && !$this->categoriaDeGasto($pagamento['juros_categoria_id'])) {
            throw new LancamentoRecusadoException('Escolha a categoria dos juros.');
        }

        /** @var \Financeiro\Model\Table\FaturasTable $faturas */
        $faturas = $this->fetchTable('Financeiro.Faturas');
        $nomeDoMes = Formatador::nomeDoMes($mes);
        $conta = $cartao->conta_id;

        return $faturas->getConnection()->transactional(function () use ($faturas, $cartao, $mes, $pagamento, $valor, $restante, $juros, $data, $nomeDoMes, $conta): array {
            $estaFatura = $faturas->garantir($cartao, $mes)->id;
            $linhas = [
                ['conta_id' => $conta, 'valor_centavos' => $valor, 'fatura_id' => $estaFatura],
                ['conta_id' => $pagamento['conta_id'], 'valor_centavos' => -$valor],
            ];
            if ($restante > 0) {
                $seguinte = $faturas->garantir($cartao, $mes->addMonths(1))->id;
                $linhas[] = ['conta_id' => $conta, 'valor_centavos' => $restante, 'fatura_id' => $estaFatura];
                $linhas[] = ['conta_id' => $conta, 'valor_centavos' => -$restante, 'fatura_id' => $seguinte];
                if ($juros > 0) {
                    $linhas[] = ['categoria_id' => $pagamento['juros_categoria_id'], 'valor_centavos' => $juros, 'competencia' => $data->firstOfMonth()];
                    $linhas[] = ['conta_id' => $conta, 'valor_centavos' => -$juros, 'fatura_id' => $seguinte];
                }
            }
            $lancamento = $this->gravar->criar([
                'chave_envio' => $pagamento['chave_envio'],
                'tipo' => TipoLancamento::PagamentoFatura->value,
                'data' => $data,
                'descricao' => "Fatura de $nomeDoMes",
                // O GravarLancamento confere o total com o que entrou: pago, restante e juros.
                'valor_total_centavos' => $valor + $restante + $juros,
                'linhas' => $linhas,
            ]);

            return ['pagamento' => $lancamento, 'restante' => $restante];
        });
    }

    /**
     * Corrige o valor pago: refaz o pagamento com a mesma conta, data e categoria dos juros, como
     * se ele não existisse. O restante que passou para a fatura seguinte muda junto, e os juros
     * saem se a fatura ficar paga por inteiro.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function editarValor(int $id, int $versao, int $valor): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento $atual */
        $atual = $this->fetchTable('Financeiro.Lancamentos')->find()->contain(['Linhas'])
            ->where(['Lancamentos.id' => $id, 'Lancamentos.tipo' => TipoLancamento::PagamentoFatura->value])
            ->firstOrFail();
        $fatura = null;
        $conta = null;
        $juros = null;
        foreach ($atual->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $juros = $linha;
            } elseif ($linha->fatura_id === null) {
                $conta = $linha->conta_id;
            } elseif ($linha->valor_centavos > 0) {
                $fatura = $linha->fatura_id;
            }
        }
        /** @var \Financeiro\Model\Entity\Fatura $fatura */
        $fatura = $this->fetchTable('Financeiro.Faturas')->get($fatura);
        /** @var \Financeiro\Model\Entity\Cartao $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->get($fatura->cartao_id);

        return $this->gravar->substituir($id, $versao, function () use ($atual, $valor, $fatura, $cartao, $conta, $juros): Lancamento {
            $falta = (new FaturasDoCartao())->fatura($cartao, $fatura->mes, $atual->data)['falta'];

            return $this->executar((int)$cartao->id, $fatura->mes, [
                'valor_centavos' => $valor,
                'conta_id' => (int)$conta,
                'data' => $atual->data,
                'juros_centavos' => $valor < $falta ? (int)$juros?->valor_centavos : 0,
                'juros_categoria_id' => $juros?->categoria_id,
                'chave_envio' => (string)$atual->chave_envio,
            ])['pagamento'];
        });
    }

    private function contaQuePaga(int $id): bool
    {
        $contas = $this->fetchTable('Financeiro.Contas');

        return $contas->find()->where([
            'Contas.id' => $id,
            'Contas.tipo IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo()),
            'Contas.arquivada_em IS' => null,
        ])->count() === 1;
    }

    private function categoriaDeGasto(?int $id): bool
    {
        return $id !== null && $this->fetchTable('Financeiro.Categorias')->find()->where([
            'Categorias.id' => $id,
            'Categorias.grupo' => 'gasto',
            'Categorias.arquivada_em IS' => null,
        ])->count() === 1;
    }
}
