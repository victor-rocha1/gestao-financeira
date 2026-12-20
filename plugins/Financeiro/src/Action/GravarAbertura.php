<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Utility\Text;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Abertura (HU-14): a posição de 31/12/2026 do perfil aberto, sem virar receita.
 *
 * - Passo 1, `saldos`: o saldo de cada conta como o banco mostra, lançado contra o patrimônio
 *   inicial (conta +, patrimônio −).
 * - Passo 2, `terceiros`: quanto desse dinheiro é de uma pessoa. Sai do patrimônio e vai para
 *   a conta dela, guardado na conta onde está (patrimônio +, pessoa − com "guardado em").
 *
 * Um lançamento por conta (e por pessoa e conta). Salvar de novo edita o que existe; zero
 * exclui. Cada passo grava tudo ou nada e avança o passo do perfil, sem travar a Abertura.
 */
final class GravarAbertura
{
    use LocatorAwareTrait;

    public function __construct(private readonly GravarLancamento $gravar)
    {
    }

    /**
     * @param array<int, int> $saldos Conta (banco ou carteira) => centavos, zero ou mais.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function saldos(array $saldos): void
    {
        $this->naTransacao(function () use ($saldos): void {
            $posicao = (new PosicaoDeAbertura())->ler();
            $contas = $this->contas();
            $patrimonio = $this->patrimonio($contas);
            foreach ($saldos as $contaId => $valor) {
                $conta = $this->conta($contas, $contaId, TipoConta::comSaldo());
                $this->conferirValor($valor);
                $guardado = 0;
                foreach ($posicao['terceiros'] as $porConta) {
                    $guardado += $porConta[$contaId] ?? 0;
                }
                if ($valor < $guardado) {
                    throw new LancamentoRecusadoException(sprintf(
                        'O saldo de %s fica menor que o dinheiro de terceiros guardado nela. Ajuste o passo 2 antes.',
                        $conta->nome,
                    ));
                }
                $this->acertar($posicao['lancamentos']['saldos'][$contaId] ?? null, $valor, [
                    ['conta_id' => $contaId, 'valor_centavos' => $valor],
                    ['conta_id' => $patrimonio, 'valor_centavos' => -$valor],
                ]);
            }
            $this->avancar(2);
        });
    }

    /**
     * @param array<int, array<int, int>> $valores Pessoa => [conta onde está guardado => centavos].
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function terceiros(array $valores): void
    {
        $this->naTransacao(function () use ($valores): void {
            $posicao = (new PosicaoDeAbertura())->ler();
            $contas = $this->contas();
            $patrimonio = $this->patrimonio($contas);
            $novos = $posicao['terceiros'];
            foreach ($valores as $pessoaId => $porConta) {
                $this->conta($contas, $pessoaId, [TipoConta::Pessoa]);
                foreach ($porConta as $contaId => $valor) {
                    $this->conta($contas, $contaId, TipoConta::comSaldo());
                    $this->conferirValor($valor);
                    $novos[$pessoaId][$contaId] = $valor;
                }
            }
            foreach ($valores as $pessoaId => $porConta) {
                foreach ($porConta as $contaId => $valor) {
                    $guardado = array_sum(array_map(fn(array $daPessoa): int => $daPessoa[$contaId] ?? 0, $novos));
                    if ($guardado > ($posicao['saldos'][$contaId] ?? 0)) {
                        throw new LancamentoRecusadoException(sprintf(
                            'O que é de %s em %s passa do saldo dela em 31/12/2026.',
                            $contas[$pessoaId]->nome,
                            $contas[$contaId]->nome,
                        ));
                    }
                    $this->acertar($posicao['lancamentos']['terceiros'][$pessoaId][$contaId] ?? null, $valor, [
                        ['conta_id' => $patrimonio, 'valor_centavos' => $valor],
                        ['conta_id' => $pessoaId, 'valor_centavos' => -$valor, 'guardado_em_conta_id' => $contaId],
                    ]);
                }
            }
            $this->avancar(3);
        });
    }

    /**
     * Cria, edita ou exclui o lançamento da Abertura para chegar ao valor pedido.
     *
     * @param array<int, array<string, int>> $linhas
     */
    private function acertar(?Lancamento $existente, int $valor, array $linhas): void
    {
        $dados = [
            'tipo' => TipoLancamento::Abertura->value,
            'data' => new Date(GravarLancamento::ABERTURA),
            'descricao' => null,
            'valor_total_centavos' => $valor,
            'linhas' => $linhas,
        ];
        if ($existente === null) {
            if ($valor > 0) {
                $this->gravar->criar(['chave_envio' => Text::uuid()] + $dados);
            }
        } elseif ($valor === 0) {
            $this->gravar->excluir($existente->id, $existente->versao);
        } elseif ($valor !== $existente->valor_total_centavos) {
            $this->gravar->editar($existente->id, $existente->versao, $dados);
        }
    }

    /**
     * @return array<int, \Financeiro\Model\Entity\Conta>
     */
    private function contas(): array
    {
        return $this->fetchTable('Financeiro.Contas')->find()
            ->where(['Contas.arquivada_em IS' => null])
            ->all()
            ->indexBy('id')
            ->toArray();
    }

    /**
     * @param array<int, \Financeiro\Model\Entity\Conta> $contas
     */
    private function patrimonio(array $contas): int
    {
        foreach ($contas as $conta) {
            if ($conta->tipo === TipoConta::PatrimonioInicial->value) {
                return $conta->id;
            }
        }
        throw new LancamentoRecusadoException('Falta a conta de patrimônio inicial deste perfil.');
    }

    /**
     * @param array<int, \Financeiro\Model\Entity\Conta> $contas
     * @param list<\Financeiro\Enum\TipoConta> $tipos
     */
    private function conta(array $contas, mixed $id, array $tipos): \Financeiro\Model\Entity\Conta
    {
        $conta = is_int($id) ? ($contas[$id] ?? null) : null;
        $aceitos = array_map(fn(TipoConta $tipo): string => $tipo->value, $tipos);
        if ($conta === null || !in_array($conta->tipo, $aceitos, true)) {
            throw new LancamentoRecusadoException('Conta não encontrada neste perfil.');
        }

        return $conta;
    }

    private function conferirValor(mixed $valor): void
    {
        if (!is_int($valor) || $valor < 0) {
            throw new LancamentoRecusadoException('O valor precisa ser em centavos inteiros, zero ou mais.');
        }
    }

    /**
     * Guarda o passo a que a Abertura chegou (nunca volta) e o dia da posição.
     */
    private function avancar(int $passo): void
    {
        $perfis = $this->fetchTable('Financeiro.Perfis');
        $perfil = $perfis->get(PerfilAberto::id());
        $perfil->set('abertura_passo', max($passo, (int)$perfil->get('abertura_passo')));
        $perfil->set('abertura_data', new Date(GravarLancamento::ABERTURA));
        $perfis->saveOrFail($perfil);
    }

    private function naTransacao(callable $operacao): void
    {
        $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(function () use ($operacao): bool {
            $operacao();

            return true;
        });
    }
}
