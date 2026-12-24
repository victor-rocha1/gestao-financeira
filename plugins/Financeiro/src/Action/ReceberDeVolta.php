<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\CicloDoCartao;
use Financeiro\Service\SaldosDasContas;

/**
 * Receber de volta o dinheiro de um gasto (HU-36, regras 4 e 8 da Arquitetura). Nunca é
 * receita.
 *
 * - Estorno da loja ou reembolso de um gasto seu: a conta (ou o cartão, na fatura aberta na
 *   data) recebe e a categoria original perde o valor, no mês da devolução. Vai até a sua
 *   parte do gasto.
 * - A pessoa com quem o gasto foi dividido devolve a parte dela: a conta recebe e a conta da
 *   pessoa perde o valor, abatendo o que ela deve. Vai até o que ela ainda deve.
 *
 * Campos: `valor_centavos`, `data` (Date), `descricao`, `chave_envio`, `pessoa_id` (vazio: a
 * loja) e `conta_id` (vazio: no cartão da compra).
 */
final class ReceberDeVolta
{
    use LocatorAwareTrait;

    public function __construct(private readonly GravarLancamento $gravar)
    {
    }

    /**
     * O gasto ou a compra no cartão que pode receber de volta, do perfil aberto e não excluído.
     */
    public function original(int $id): ?Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento|null */
        return $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.id' => $id,
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo IN' => [TipoLancamento::Gasto->value, TipoLancamento::CompraCartao->value],
            ])
            ->first();
    }

    /**
     * A sua parte do gasto: o que as linhas da categoria somam.
     */
    public static function suaParte(Lancamento $original): int
    {
        $total = 0;
        foreach ($original->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $total += $linha->valor_centavos;
            }
        }

        return $total;
    }

    /**
     * Com quem o gasto foi dividido: a conta de pessoa sem "guardado em".
     */
    public function pessoaDoGasto(Lancamento $original): ?int
    {
        $contas = array_filter(array_map(
            fn($linha): ?int => $linha->guardado_em_conta_id === null && $linha->valor_centavos > 0 ? $linha->conta_id : null,
            $original->linhas,
        ));
        foreach ($contas as $conta) {
            if ($this->fetchTable('Financeiro.Contas')->pessoaAtiva($conta)) {
                return $conta;
            }
        }

        return null;
    }

    /**
     * @param array{valor_centavos: int, data: \Cake\I18n\Date, descricao: string|null, chave_envio: string, pessoa_id: int|null, conta_id: int|null} $dados
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function executar(int $lancamentoId, array $dados): Lancamento
    {
        $original = $this->original($lancamentoId);
        if ($original === null) {
            throw new LancamentoRecusadoException('Só um gasto recebe de volta.');
        }
        $valor = $dados['valor_centavos'];
        if ($valor <= 0) {
            throw new LancamentoRecusadoException('Informe um valor maior que zero.');
        }
        /** @var \Financeiro\Model\Table\ContasTable $contas */
        $contas = $this->fetchTable('Financeiro.Contas');
        $pessoa = $dados['pessoa_id'];

        if ($pessoa !== null) {
            if ($pessoa !== $this->pessoaDoGasto($original)) {
                throw new LancamentoRecusadoException('Este gasto não foi dividido com esta pessoa.');
            }
            $this->conferirDivida($pessoa, $valor);
            if (!$contas->guardaDinheiro($dados['conta_id'])) {
                throw new LancamentoRecusadoException('Escolha em qual conta o dinheiro entrou.');
            }

            return $this->criar(TipoLancamento::Reembolso, $dados, [
                ['conta_id' => $dados['conta_id'], 'valor_centavos' => $valor],
                ['conta_id' => $pessoa, 'valor_centavos' => -$valor],
            ]);
        }

        $sua = self::suaParte($original);
        if ($valor > $sua) {
            throw new LancamentoRecusadoException(sprintf('Maior que o gasto: %s.', Formatador::formatarMoeda($sua)));
        }
        $categoria = null;
        foreach ($original->linhas as $linha) {
            $categoria ??= $linha->categoria_id;
        }
        $abate = ['categoria_id' => $categoria, 'valor_centavos' => -$valor, 'competencia' => $dados['data']->firstOfMonth()];

        if ($dados['conta_id'] === null) {
            if ($original->tipo !== TipoLancamento::CompraCartao->value) {
                throw new LancamentoRecusadoException('Escolha em qual conta o dinheiro entrou.');
            }

            // O estorno no cartão abate a fatura aberta na data; ela nasce na mesma transação.
            /** @var \Financeiro\Model\Entity\Lancamento */
            return $this->fetchTable('Financeiro.Faturas')->getConnection()->transactional(
                fn(): Lancamento => $this->criar(TipoLancamento::Estorno, $dados, [$this->noCartao($original, $dados, $valor), $abate]),
            );
        }
        if (!$contas->guardaDinheiro($dados['conta_id'])) {
            throw new LancamentoRecusadoException('Escolha em qual conta o dinheiro entrou.');
        }

        return $this->criar(TipoLancamento::Estorno, $dados, [
            ['conta_id' => $dados['conta_id'], 'valor_centavos' => $valor],
            $abate,
        ]);
    }

    /**
     * Corrige o valor recebido de volta: a mesma conta (ou fatura), pessoa, categoria e data. A
     * pessoa não devolve mais do que deve, contando sem esta devolução.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function editarValor(int $id, int $versao, int $valor): Lancamento
    {
        if ($valor <= 0) {
            throw new LancamentoRecusadoException('Informe um valor maior que zero.');
        }
        /** @var \Financeiro\Model\Entity\Lancamento $atual */
        $atual = $this->fetchTable('Financeiro.Lancamentos')->find()->contain(['Linhas'])
            ->where(['Lancamentos.id' => $id, 'Lancamentos.tipo IN' => [TipoLancamento::Estorno->value, TipoLancamento::Reembolso->value]])
            ->firstOrFail();

        return $this->gravar->substituir($id, $versao, function () use ($atual, $valor): Lancamento {
            $linhas = [];
            foreach ($atual->linhas as $linha) {
                $sai = $linha->valor_centavos < 0;
                if ($sai && $linha->conta_id !== null) {
                    $this->conferirDivida($linha->conta_id, $valor);
                }
                $linhas[] = ['valor_centavos' => $sai ? -$valor : $valor] + array_filter([
                    'conta_id' => $linha->conta_id,
                    'categoria_id' => $linha->categoria_id,
                    'fatura_id' => $linha->fatura_id,
                    'competencia' => $linha->competencia,
                ], fn(mixed $campo): bool => $campo !== null);
            }

            return $this->criar(TipoLancamento::from($atual->tipo), [
                'valor_centavos' => $valor,
                'data' => $atual->data,
                'descricao' => $atual->descricao,
                'chave_envio' => $atual->chave_envio,
            ], $linhas);
        });
    }

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException Maior que o que a pessoa deve.
     */
    private function conferirDivida(int $pessoa, int $valor): void
    {
        $deve = (new SaldosDasContas())->aReceber($pessoa);
        if ($valor > $deve) {
            throw new LancamentoRecusadoException(sprintf(
                'Maior que o que %s deve: %s.',
                $this->fetchTable('Financeiro.Contas')->get($pessoa)->nome,
                Formatador::formatarMoeda(max(0, $deve)),
            ));
        }
    }

    /**
     * A linha do cartão da compra, na fatura que recebe a data da devolução.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function noCartao(Lancamento $original, array $dados, int $valor): array
    {
        $contaDoCartao = null;
        foreach ($original->linhas as $linha) {
            $contaDoCartao ??= $linha->fatura_id !== null ? $linha->conta_id : null;
        }
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()
            ->contain(['Contas'])
            ->where(['Cartoes.conta_id' => $contaDoCartao, 'Contas.arquivada_em IS' => null, 'Contas.tipo' => TipoConta::Cartao->value])
            ->first();
        if ($cartao === null) {
            throw new LancamentoRecusadoException('O cartão desta compra foi arquivado: escolha uma conta.');
        }
        $mes = (new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento))->faturaDaCompra($dados['data']);
        /** @var \Financeiro\Model\Table\FaturasTable $faturas */
        $faturas = $this->fetchTable('Financeiro.Faturas');

        return ['conta_id' => $cartao->conta_id, 'valor_centavos' => $valor, 'fatura_id' => $faturas->garantir($cartao, $mes)->id];
    }

    /**
     * @param array<string, mixed> $dados
     * @param list<array<string, mixed>> $linhas
     */
    private function criar(TipoLancamento $tipo, array $dados, array $linhas): Lancamento
    {
        return $this->gravar->criar([
            'chave_envio' => $dados['chave_envio'],
            'tipo' => $tipo->value,
            'data' => $dados['data'],
            'descricao' => $dados['descricao'],
            'valor_total_centavos' => $dados['valor_centavos'],
            'linhas' => $linhas,
        ]);
    }
}
