<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Form\AberturaForm;
use Financeiro\Model\Entity\Conta;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * O cadastro dentro da Abertura (HU-32): conta e carteira no passo 1, pessoa no 2, cartão no 3,
 * investimento no 5 e conta fixa no 6. Usa as Actions de cada cadastro, então o item já nasce
 * nas telas dele. Grava o item e os valores do passo juntos, tudo ou nada.
 */
final class CadastrarNaAbertura
{
    use LocatorAwareTrait;

    /**
     * Os passos que têm cadastro.
     */
    public const PASSOS = [1, 2, 3, 5, 6];

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * Guarda o passo e, com `cadastrar`, cria o item (ou corrige o de `corrigindo`).
     *
     * @param array<string, mixed> $dados Os campos do cadastro.
     * @param array<int, mixed> $valores Os do passo, já em centavos (AberturaForm).
     * @param int $valorDoNovo O saldo da conta ou do investimento novo, ou o dinheiro da pessoa nova.
     * @param bool $terminou O passo terminou: a Abertura avança para o próximo.
     * @return \Cake\Datasource\EntityInterface|null O item; com erros, nada foi gravado.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function salvar(int $passo, array $dados, array $valores, int $valorDoNovo, bool $cadastrar, bool $terminou): ?EntityInterface
    {
        $item = null;
        $this->fetchTable('Financeiro.Contas')->getConnection()->transactional(
            function () use ($passo, $dados, $valores, $valorDoNovo, $cadastrar, $terminou, &$item): bool {
                $abertura = new GravarAbertura($this->gravar, $terminou);
                $abertura->conferirAberta();
                if ($cadastrar && in_array($passo, self::PASSOS, true)) {
                    $id = is_numeric($dados['corrigindo'] ?? null) ? (int)$dados['corrigindo'] : null;
                    $item = $this->gravarItem($passo, $id, $dados);
                    if ($item->hasErrors()) {
                        return false;
                    }
                    if ($id === null && $valorDoNovo > 0) {
                        $valores = match ($passo) {
                            1 => [$item->get('id') => $valorDoNovo] + $valores,
                            2 => [$item->get('id') => [(int)$item->get('guardado_em_conta_id') => $valorDoNovo]] + $valores,
                            5 => [$item->get('id') => ['saldo' => $valorDoNovo, 'conta' => AberturaForm::conta($dados['novo_conta'] ?? null)]] + $valores,
                            default => $valores,
                        };
                    }
                }
                match ($passo) {
                    1 => $abertura->saldos($valores),
                    2 => $abertura->terceiros($valores),
                    3 => $abertura->cartoes($valores),
                    4 => $abertura->parcelas(),
                    5 => $abertura->investimentos($valores),
                    default => $abertura->contasFixas(),
                };

                return true;
            },
        );

        return $item;
    }

    /**
     * Os tetos de gasto (passo 7), os mesmos do Orçamento. Com um erro, nada muda.
     *
     * @param array<int, mixed> $tetos Categoria => valor digitado.
     * @param array<int, mixed> $faturas Cartão => valor digitado.
     * @param array<int, mixed> $investimentos Recorrência do tipo aplicação => valor digitado.
     * @param bool $terminou O passo terminou: a Abertura avança para o próximo.
     * @return array{tetos: array<int, string>, faturas: array<int, string>, investimentos: array<int, string>} Como na DefinirLimite::todos().
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function tetos(array $tetos, array $faturas, array $investimentos, bool $terminou): array
    {
        $erros = [];
        $this->fetchTable('Financeiro.Contas')->getConnection()->transactional(function () use ($tetos, $faturas, $investimentos, $terminou, &$erros): bool {
            $abertura = new GravarAbertura($this->gravar, $terminou);
            $abertura->conferirAberta();
            $erros = (new DefinirLimite($this->hoje))->todos($tetos, $faturas, $investimentos);
            if (array_filter($erros) !== []) {
                return false;
            }
            $abertura->tetos();

            return true;
        });

        return $erros;
    }

    /**
     * O item de um passo, pronto para o formulário. Nulo se não existe, está arquivado ou é de
     * outro passo.
     */
    public function buscar(int $passo, int $id): ?EntityInterface
    {
        try {
            $item = match ($passo) {
                1, 2 => $this->fetchTable('Financeiro.Contas')->get($id),
                3 => (new CadastrarCartao())->buscar($id),
                5 => $this->investimento()->buscar($id),
                6 => (new CadastrarRecorrencia($this->hoje))->buscar($id),
                default => null,
            };
        } catch (RecordNotFoundException) {
            return null;
        }
        $conta = $passo <= 2 ? $item : $item?->get('conta');
        if ($passo <= 2 && !in_array($item?->get('tipo'), self::tiposDoPasso($passo), true)) {
            return null;
        }

        return $passo !== 6 && $conta?->get('arquivada_em') !== null ? null : $item;
    }

    /**
     * Tira o item da Abertura: zera os valores dele em 31/12/2026 e apaga o cadastro. O que o
     * histórico ainda usa fica arquivado, com o nome livre para cadastrar de novo.
     *
     * @return string O nome do item.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function tirar(int $passo, int $id): string
    {
        return (string)$this->fetchTable('Financeiro.Contas')->getConnection()->transactional(function () use ($passo, $id): string {
            $abertura = new GravarAbertura($this->gravar, false);
            $abertura->conferirAberta();
            $item = $this->buscar($passo, $id);
            if ($item === null) {
                throw new LancamentoRecusadoException('Este item não está mais na Abertura.');
            }
            if ($passo === 6) {
                $this->tirarContaFixa($id);

                return (string)$item->get('nome');
            }
            /** @var \Financeiro\Model\Entity\Conta $conta */
            $conta = $passo <= 2 ? $item : $item->get('conta');
            $nome = (string)$conta->nome;
            $this->conferirUso($passo, $conta, $id);
            // Só o que tem valor: zerar um cartão sem dívida criaria as faturas dele.
            $zeros = fn(string $grupo): array => array_map(fn(): int => 0, (new PosicaoDeAbertura())->ler()[$grupo][$id] ?? []);
            match ($passo) {
                1 => $abertura->saldos([$id => 0]),
                2 => $abertura->terceiros([$id => $zeros('terceiros')]),
                3 => $abertura->cartoes([$id => $zeros('cartoes')]),
                default => $this->investimento()->excluir($id),
            };
            if ($passo !== 5) {
                $this->apagarOuArquivar($conta, $passo === 3 ? $item : null);
            }

            return $nome;
        });
    }

    /**
     * @return list<string>
     */
    public static function tiposDoPasso(int $passo): array
    {
        return array_map(fn(TipoConta $tipo): string => $tipo->value, $passo === 1 ? TipoConta::comSaldo() : [TipoConta::Pessoa]);
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function gravarItem(int $passo, ?int $id, array $dados): EntityInterface
    {
        if ($id !== null && $this->buscar($passo, $id) === null) {
            throw new LancamentoRecusadoException('Este item não está mais na Abertura.');
        }
        if ($passo === 1 && $id === null && !in_array($dados['tipo'] ?? null, self::tiposDoPasso(1), true)) {
            $dados['tipo'] = '';
        } elseif ($passo === 2) {
            $dados['tipo'] = TipoConta::Pessoa->value;
        }
        $cadastrar = match ($passo) {
            1, 2 => new CadastrarConta(),
            3 => new CadastrarCartao(),
            5 => $this->investimento(),
            default => new CadastrarRecorrencia($this->hoje),
        };
        if ($passo === 5) {
            // Aqui só entra o que já existia em 2026: o saldo vai pela Abertura, não por uma aplicação.
            unset($dados['valor'], $dados['conta_origem_id'], $dados['data']);
        }

        return $id === null ? $cadastrar->criar($dados) : $cadastrar->editar($id, $dados);
    }

    /**
     * Recusa tirar o que tem lançamento fora da Abertura ou é usado por outro cadastro.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function conferirUso(int $passo, Conta $conta, int $id): void
    {
        $fora = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoin(['Lancamento' => 'lancamentos'], ['Lancamento.id = LinhasLancamento.lancamento_id'])
            ->where([
                'OR' => ['LinhasLancamento.conta_id' => $conta->id, 'LinhasLancamento.guardado_em_conta_id' => $conta->id],
                'Lancamento.deleted_at IS' => null,
                'Lancamento.tipo !=' => TipoLancamento::Abertura->value,
            ])
            ->count();
        if ($fora > 0) {
            throw new LancamentoRecusadoException($conta->nome . match ($passo) {
                1, 2 => ' já tem lançamentos fora da Abertura. Arquive em Contas bancárias.',
                3 => ' já tem lançamentos fora da Abertura ou compras no passo 4. Tire as compras antes.',
                default => ' já tem lançamentos fora da Abertura. Exclua em Investimentos.',
            });
        }

        $quemUsa = [];
        foreach ($this->fetchTable('Financeiro.Cartoes')->find()->contain(['Contas'])->where(['Cartoes.conta_pagamento_id' => $conta->id, 'Contas.arquivada_em IS' => null]) as $cartao) {
            $quemUsa[] = $cartao->conta->nome . ' (passo 3)';
        }
        foreach ($this->fetchTable('Financeiro.Contas')->find()->where(['Contas.guardado_em_conta_id' => $conta->id, 'Contas.arquivada_em IS' => null]) as $pessoa) {
            $quemUsa[] = $pessoa->nome . ' (passo 2)';
        }
        foreach ($this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')->contain(['Contas'])->where(['Investimentos.pessoa_conta_id' => $conta->id]) as $investimento) {
            $quemUsa[] = $investimento->conta->nome . ' (passo 5)';
        }
        $daConta = $passo === 5 ? ['Recorrencias.investimento_id' => $id] : ['Recorrencias.conta_id' => $conta->id];
        foreach ($this->fetchTable('Financeiro.Recorrencias')->find()->where($daConta + ['Recorrencias.termina_em IS' => null]) as $recorrencia) {
            $quemUsa[] = $recorrencia->get('nome') . ' (passo 6)';
        }
        if ($quemUsa !== []) {
            throw new LancamentoRecusadoException(sprintf('%s está em uso por %s. Corrija ou tire antes.', $conta->nome, implode(', ', $quemUsa)));
        }
    }

    /**
     * Nunca usada: apaga. Com linhas no histórico (ou faturas e contas antigas), arquiva e
     * libera o nome, como a exclusão do investimento faz.
     */
    private function apagarOuArquivar(Conta $conta, ?EntityInterface $cartao): void
    {
        $contas = $this->fetchTable('Financeiro.Contas');
        $usada = $this->fetchTable('Financeiro.LinhasLancamento')->exists(['OR' => ['conta_id' => $conta->id, 'guardado_em_conta_id' => $conta->id]])
            || $this->fetchTable('Financeiro.Reservas')->exists(['conta_id' => $conta->id])
            || $this->fetchTable('Financeiro.Recorrencias')->exists(['conta_id' => $conta->id])
            || $this->fetchTable('Financeiro.ContasAPagar')->exists(['conta_id' => $conta->id])
            || $this->fetchTable('Financeiro.Cartoes')->exists(['conta_pagamento_id' => $conta->id])
            || $this->fetchTable('Financeiro.Investimentos')->exists(['pessoa_conta_id' => $conta->id])
            || $contas->exists(['guardado_em_conta_id' => $conta->id])
            || ($cartao !== null && $this->fetchTable('Financeiro.Faturas')->exists(['cartao_id' => $cartao->get('id')]));
        if ($usada) {
            $conta->set('nome', sprintf('%s (tirada %d)', mb_substr((string)$conta->nome, 0, 60), $conta->id));
            $conta->set('arquivada_em', DateTime::now());
            $contas->saveOrFail($conta, ['checkRules' => false]);

            return;
        }
        if ($cartao !== null) {
            $this->fetchTable('Financeiro.Cartoes')->deleteOrFail($cartao);
        }
        $contas->deleteOrFail($conta);
    }

    /**
     * Sem conta gerada nem marcada, apaga; senão, arquiva.
     */
    private function tirarContaFixa(int $id): void
    {
        $recorrencias = $this->fetchTable('Financeiro.Recorrencias');
        $usada = $this->fetchTable('Financeiro.ContasAPagar')->exists(['recorrencia_id' => $id])
            || $this->fetchTable('Financeiro.RecorrenciasMarcadas')->exists(['recorrencia_id' => $id]);
        if ($usada) {
            (new CadastrarRecorrencia($this->hoje))->arquivar($id);

            return;
        }
        $recorrencias->deleteOrFail($recorrencias->get($id));
    }

    /**
     * A Action de investimento, com o usuário que grava.
     */
    private function investimento(): CadastrarInvestimento
    {
        return new CadastrarInvestimento($this->gravar, $this->hoje, $this->gravar->usuarioId());
    }
}
