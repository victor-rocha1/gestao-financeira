<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\SaldosDasContas;

/**
 * Movimentar conta (HU-10): transferir, entrada, retirada e ajustar saldo. Monta as linhas e
 * grava pela GravarLancamento (tudo ou nada, envio repetido recusado).
 *
 * Dinheiro de uma pessoa (conta do tipo pessoa) entra e sai da parte dela: a linha da pessoa
 * diz em que conta o dinheiro está (`guardado_em_conta_id`), e o seu patrimônio não muda.
 *
 * Campos comuns: `valor_centavos`, `data` (Date), `descricao` e `chave_envio`. `pessoa_id`
 * vazio quer dizer "meu".
 */
final class MovimentarConta
{
    use LocatorAwareTrait;

    /**
     * Nome da categoria do ajuste, criada se o perfil ainda não tiver uma do grupo `ajuste`.
     */
    public const CATEGORIA_DO_AJUSTE = 'Ajuste de saldo';

    public function __construct(private readonly GravarLancamento $gravar)
    {
    }

    /**
     * Edita uma movimentação (HU-36) pela mesma operação que a criou, com as mesmas regras: a
     * retirada vai até o disponível e o ajuste acerta com o saldo do banco, contando sem ela.
     * Trocar a conta devolve o valor à antiga, porque as linhas são trocadas.
     *
     * @param string $operacao transferir, entrada, retirada ou ajustar.
     * @param array<string, mixed> $dados Os campos da operação, sem `chave_envio`.
     */
    public function editar(int $id, int $versao, string $operacao, array $dados): Lancamento
    {
        if (!in_array($operacao, ['transferir', 'entrada', 'retirada', 'ajustar'], true)) {
            throw new LancamentoRecusadoException('Movimentação desconhecida.');
        }

        return $this->gravar->substituir($id, $versao, fn(): Lancamento => $this->{$operacao}(['chave_envio' => null] + $dados));
    }

    /**
     * Tira de uma conta e põe na outra. Não conta como gasto nem receita.
     *
     * @param array<string, mixed> $dados Com `origem_id` e `destino_id`.
     */
    public function transferir(array $dados): Lancamento
    {
        if ($dados['origem_id'] === $dados['destino_id']) {
            throw new LancamentoRecusadoException('Escolha contas diferentes para transferir.');
        }
        $valor = $dados['valor_centavos'];

        return $this->criar(TipoLancamento::Transferencia, $dados, [
            ['conta_id' => $dados['origem_id'], 'valor_centavos' => -$valor],
            ['conta_id' => $dados['destino_id'], 'valor_centavos' => $valor],
        ]);
    }

    /**
     * Dinheiro que entrou numa conta: seu (receita, com a categoria de entrada) ou da pessoa.
     *
     * @param array<string, mixed> $dados Com `conta_id` e `categoria_id` (sua) ou `pessoa_id`.
     */
    public function entrada(array $dados): Lancamento
    {
        $valor = $dados['valor_centavos'];
        $conta = ['conta_id' => $dados['conta_id'], 'valor_centavos' => $valor];
        if ($dados['pessoa_id'] !== null) {
            return $this->criar(TipoLancamento::MovimentoTerceiro, $dados, [
                $conta,
                ['conta_id' => $dados['pessoa_id'], 'valor_centavos' => -$valor, 'guardado_em_conta_id' => $dados['conta_id']],
            ]);
        }

        return $this->criar(TipoLancamento::Receita, $dados, [
            $conta,
            [
                'categoria_id' => $dados['categoria_id'],
                'valor_centavos' => -$valor,
                'competencia' => $dados['data']->firstOfMonth(),
            ],
        ]);
    }

    /**
     * Dinheiro que saiu sem ser gasto: para a carteira ou entregue à pessoa dona dele.
     *
     * @param array<string, mixed> $dados Com `conta_id`, `destino_id` e `pessoa_id`.
     */
    public function retirada(array $dados): Lancamento
    {
        $valor = $dados['valor_centavos'];
        $origem = $dados['conta_id'];
        $pessoa = $dados['pessoa_id'];
        $destino = $this->fetchTable('Financeiro.Contas')->get($dados['destino_id']);
        $paraPessoa = $destino->tipo === TipoConta::Pessoa->value;
        if ($paraPessoa && $pessoa !== $destino->id) {
            throw new LancamentoRecusadoException(sprintf(
                'O que vai para %s sai da parte dela. Dinheiro seu dado a ela é um gasto: lance pelo botão Lançar.',
                $destino->nome,
            ));
        }
        if (!$paraPessoa && $destino->tipo !== TipoConta::Carteira->value) {
            throw new LancamentoRecusadoException('A retirada vai para a carteira ou para a pessoa.');
        }
        $disponivel = (new SaldosDasContas())->disponivel($origem, $pessoa);
        if ($valor > $disponivel) {
            throw new LancamentoRecusadoException(sprintf(
                'Maior que o disponível: %s %s nesta conta.',
                Formatador::formatarMoeda(max(0, $disponivel)),
                $pessoa === null ? 'seu' : 'dela',
            ));
        }

        $sai = ['conta_id' => $origem, 'valor_centavos' => -$valor];
        if ($paraPessoa) {
            return $this->criar(TipoLancamento::MovimentoTerceiro, $dados, [
                $sai,
                ['conta_id' => $pessoa, 'valor_centavos' => $valor, 'guardado_em_conta_id' => $origem],
            ]);
        }
        $entra = ['conta_id' => $destino->id, 'valor_centavos' => $valor];
        if ($pessoa === null) {
            return $this->criar(TipoLancamento::Transferencia, $dados, [$sai, $entra]);
        }

        // Dinheiro dela que foi para a carteira: continua dela, guardado em outro lugar.
        return $this->criar(TipoLancamento::MovimentoTerceiro, $dados, [
            $sai,
            $entra,
            ['conta_id' => $pessoa, 'valor_centavos' => $valor, 'guardado_em_conta_id' => $origem],
            ['conta_id' => $pessoa, 'valor_centavos' => -$valor, 'guardado_em_conta_id' => $destino->id],
        ]);
    }

    /**
     * Acerta o saldo com o do banco: a diferença vira uma movimentação do tipo ajuste, com o
     * motivo na descrição. Nunca sobrescreve o saldo.
     *
     * @param array<string, mixed> $dados Com `conta_id`, `saldo_centavos` (o do banco) e `motivo`.
     */
    public function ajustar(array $dados): Lancamento
    {
        $diferenca = $dados['saldo_centavos'] - (new SaldosDasContas())->saldoDe($dados['conta_id']);
        if ($diferenca === 0) {
            throw new LancamentoRecusadoException('O saldo já está igual ao do banco.');
        }
        $descricao = trim((string)$dados['motivo']);
        if ($dados['descricao'] !== null && $dados['descricao'] !== '') {
            $descricao .= ': ' . $dados['descricao'];
        }

        /** @var \Financeiro\Model\Table\CategoriasTable $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias');

        // A categoria do ajuste, se faltar, nasce na transação do lançamento: recusado, ela não fica.
        return $categorias->getConnection()->transactional(fn(): Lancamento => $this->criar(
            TipoLancamento::Ajuste,
            ['valor_centavos' => abs($diferenca), 'descricao' => $descricao] + $dados,
            [
                ['conta_id' => $dados['conta_id'], 'valor_centavos' => $diferenca],
                [
                    'categoria_id' => $categorias->principalDoGrupo('ajuste', self::CATEGORIA_DO_AJUSTE),
                    'valor_centavos' => -$diferenca,
                    'competencia' => $dados['data']->firstOfMonth(),
                ],
            ],
        ));
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<int, array<string, mixed>> $linhas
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
