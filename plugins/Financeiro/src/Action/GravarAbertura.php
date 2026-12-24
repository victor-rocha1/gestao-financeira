<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Utility\Text;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\CicloDoCartao;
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
 * - Passo 3, `cartoes` (HU-32): a fatura fechada que ainda não venceu e as compras à vista da
 *   fatura aberta em 31/12/2026, como dívida de abertura (patrimônio +, cartão − na fatura).
 *   Não é gasto: o gasto foi de 2026.
 * - Passo 4, `parcelada`: compra parcelada de antes de 2027, com só as parcelas que faltam,
 *   uma por fatura a partir da aberta, e gasto no mês de cada uma, de janeiro/2027 em diante.
 * - Passo 5, `investimentos`: o saldo de cada aplicação em 31/12/2026 (investimento +,
 *   patrimônio −; a parte de outra pessoa vai para a conta dela, guardada na aplicação). Se o
 *   dinheiro já estava no saldo digitado no passo 1, ele sai da conta, e não do patrimônio
 *   (investimento +, conta −): o passo 1 fica com o total e nada conta duas vezes. O aplicado e o rendimento de antes ficam no investimento só como informação.
 * - Passo 6, `contasFixas`: o cadastro é o das contas fixas (HU-31); aqui só avança.
 * - Passo 7, `tetos`: os tetos de gasto são os do Orçamento (DefinirLimite); aqui só avança.
 * - Passo 8, `travar` e `reabrir`: travada, a Abertura não muda. Os dois ficam no histórico.
 *
 * Um lançamento por conta (e por pessoa e conta, e por fatura). Salvar de novo edita o que
 * existe; zero exclui. Cada passo grava tudo ou nada e avança o passo do perfil.
 */
final class GravarAbertura
{
    use LocatorAwareTrait;

    /**
     * @param bool $avanca Falso guarda os valores sem dar o passo por terminado (o cadastro no meio dele).
     */
    public function __construct(private readonly GravarLancamento $gravar, private readonly bool $avanca = true)
    {
    }

    /**
     * @param array<int, int> $saldos Conta (banco ou carteira) => centavos, zero ou mais.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function saldos(array $saldos): void
    {
        $this->naTransacao(function () use ($saldos): void {
            $this->conferirAberta();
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
                if ($valor < $guardado + ($posicao['investidoDaConta'][$contaId] ?? 0)) {
                    throw new LancamentoRecusadoException(sprintf(
                        'O saldo de %s fica menor que o investido que já estava nela. Ajuste o passo 5 antes.',
                        $conta->nome,
                    ));
                }
                $this->acertar($posicao['lancamentos']['saldos'][$contaId] ?? null, [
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
            $this->conferirAberta();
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
                    if ($guardado > ($posicao['saldos'][$contaId] ?? 0) - ($posicao['investidoDaConta'][$contaId] ?? 0)) {
                        throw new LancamentoRecusadoException(sprintf(
                            isset($posicao['investidoDaConta'][$contaId])
                                ? 'O que é de %s em %s passa do que fica na conta depois de tirar os investimentos do passo 5.'
                                : 'O que é de %s em %s passa do saldo dela em 31/12/2026.',
                            $contas[$pessoaId]->nome,
                            $contas[$contaId]->nome,
                        ));
                    }
                    $this->acertar($posicao['lancamentos']['terceiros'][$pessoaId][$contaId] ?? null, [
                        ['conta_id' => $patrimonio, 'valor_centavos' => $valor],
                        ['conta_id' => $pessoaId, 'valor_centavos' => -$valor, 'guardado_em_conta_id' => $contaId],
                    ]);
                }
            }
            $this->avancar(3);
        });
    }

    /**
     * @param array<int, array{fechada?: int, aberta?: int}> $valores Cartão => centavos.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function cartoes(array $valores): void
    {
        $this->naTransacao(function () use ($valores): void {
            $this->conferirAberta();
            $posicao = (new PosicaoDeAbertura())->ler();
            $patrimonio = $this->patrimonio($this->contas());
            /** @var \Financeiro\Model\Table\FaturasTable $faturas */
            $faturas = $this->fetchTable('Financeiro.Faturas');
            foreach ($valores as $cartaoId => $porFatura) {
                $cartao = $this->cartao($cartaoId);
                $meses = self::faturasDaAbertura($cartao);
                foreach (['fechada', 'aberta'] as $qual) {
                    if (!array_key_exists($qual, $porFatura)) {
                        continue;
                    }
                    $valor = $porFatura[$qual];
                    $this->conferirValor($valor);
                    if ($meses[$qual] === null) {
                        if ($valor === 0) {
                            continue;
                        }
                        throw new LancamentoRecusadoException(sprintf(
                            '%s não tem fatura fechada que vence depois de 31/12/2026.',
                            $cartao->conta->nome,
                        ));
                    }
                    $fatura = $faturas->garantir($cartao, $meses[$qual]);
                    $this->acertar($posicao['lancamentos']['cartoes'][$cartao->id][$qual] ?? null, [
                        ['conta_id' => $patrimonio, 'valor_centavos' => $valor],
                        ['conta_id' => $cartao->conta_id, 'valor_centavos' => -$valor, 'fatura_id' => $fatura->id],
                    ]);
                }
            }
            $this->avancar(4);
        });
    }

    /**
     * Os meses das duas faturas de um cartão em 31/12/2026: a aberta (onde entra uma compra
     * desse dia) e a anterior, se ela fechou mas ainda não venceu.
     *
     * @return array{fechada: \Cake\I18n\Date|null, aberta: \Cake\I18n\Date}
     */
    public static function faturasDaAbertura(Cartao $cartao): array
    {
        $dia = new Date(GravarLancamento::ABERTURA);
        $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);
        $aberta = $ciclo->faturaDaCompra($dia);
        $anterior = $aberta->subMonths(1);

        return ['fechada' => $ciclo->vencimento($anterior)->greaterThan($dia) ? $anterior : null, 'aberta' => $aberta];
    }

    /**
     * Compra parcelada de antes de 2027 (passo 4): grava só as parcelas que faltam. Com
     * `substitui`, é o Corrigir: tira a compra antiga e grava a nova, tudo ou nada.
     *
     * @param array{chave_envio: string, cartao_id: int, descricao: string|null, categoria_id: int, data: \Cake\I18n\Date, valor_parcela: int, total: int, faltam: int, substitui?: int|null} $compra
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function parcelada(array $compra): Lancamento
    {
        $valor = $compra['valor_parcela'];
        $total = $compra['total'];
        $faltam = $compra['faltam'];
        if (!is_int($total) || $total < 2 || $total > LancarCompraNoCartao::MAXIMO_DE_PARCELAS) {
            throw new LancamentoRecusadoException('Compra parcelada tem de 2 a ' . LancarCompraNoCartao::MAXIMO_DE_PARCELAS . ' parcelas.');
        }
        if (!is_int($faltam) || $faltam < 1) {
            throw new LancamentoRecusadoException('Informe quantas parcelas faltam.');
        }
        if ($faltam > $total) {
            throw new LancamentoRecusadoException('Faltam mais parcelas do que o total.');
        }
        if (!is_int($valor) || $valor <= 0) {
            throw new LancamentoRecusadoException('Informe o valor da parcela.');
        }
        if (!$compra['data'] instanceof Date || !$compra['data']->lessThan(new Date(GravarLancamento::INICIO))) {
            throw new LancamentoRecusadoException('A compra é de antes de 01/01/2027.');
        }

        /** @var \Financeiro\Model\Entity\Lancamento */
        return $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(function () use ($compra, $valor, $total, $faltam): Lancamento {
            $this->conferirAberta();
            if (($compra['substitui'] ?? null) !== null) {
                $this->excluirParcelada((int)$compra['substitui']);
            }
            $cartao = $this->cartao($compra['cartao_id'], 'Escolha o cartão.');
            /** @var \Financeiro\Model\Table\FaturasTable $faturas */
            $faturas = $this->fetchTable('Financeiro.Faturas');
            $aberta = self::faturasDaAbertura($cartao)['aberta'];
            $linhas = [];
            for ($indice = 0; $indice < $faltam; $indice++) {
                $parcela = $total - $faltam + 1 + $indice;
                $linhas[] = [
                    'categoria_id' => $compra['categoria_id'],
                    'valor_centavos' => $valor,
                    'competencia' => (new Date(GravarLancamento::INICIO))->addMonths($indice),
                    'parcela' => $parcela,
                ];
                $linhas[] = [
                    'conta_id' => $cartao->conta_id,
                    'valor_centavos' => -$valor,
                    'fatura_id' => $faturas->garantir($cartao, $aberta->addMonths($indice))->id,
                    'parcela' => $parcela,
                ];
            }
            $lancamento = $this->gravar->criar([
                'chave_envio' => $compra['chave_envio'],
                'da_abertura' => true,
                'tipo' => TipoLancamento::CompraCartao->value,
                'data' => $compra['data'],
                'descricao' => $compra['descricao'],
                'parcelas' => $total,
                'valor_total_centavos' => $valor * $total,
                'linhas' => $linhas,
            ]);
            $this->avancar(4);

            return $lancamento;
        });
    }

    /**
     * Exclui uma compra parcelada da Abertura (o Desfazer é o da exclusão de lançamento).
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function excluirParcelada(int $id): void
    {
        $this->naTransacao(function () use ($id): void {
            $this->conferirAberta();
            foreach ((new PosicaoDeAbertura())->ler()['parceladas'] as $compra) {
                if ($compra['id'] === $id) {
                    $this->gravar->excluir($id, $compra['versao']);

                    return;
                }
            }
            throw new LancamentoRecusadoException('Compra parcelada não encontrada na Abertura.');
        });
    }

    /**
     * O passo 4 terminou (as compras se gravam uma a uma).
     */
    public function parcelas(): void
    {
        $this->naTransacao(function (): void {
            $this->conferirAberta();
            $this->avancar(5);
        });
    }

    /**
     * @param array<int, array{saldo: int, aplicado?: int|null, conta?: int|null}> $valores Investimento
     *   => centavos. `conta` é a do passo 1 em cujo saldo este dinheiro já estava (nulo: estava fora
     *   dele); sem ela, fica a resposta de antes.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function investimentos(array $valores): void
    {
        $this->naTransacao(function () use ($valores): void {
            $this->conferirAberta();
            $posicao = (new PosicaoDeAbertura())->ler();
            $contas = $this->contas();
            $patrimonio = $this->patrimonio($contas);
            $tabela = $this->fetchTable('Financeiro.Investimentos');
            foreach ($valores as $id => $numeros) {
                /** @var \Financeiro\Model\Entity\Investimento|null $investimento */
                $investimento = is_int($id) ? $tabela->find()->contain(['Contas'])->where([
                    $tabela->aliasField('id') => $id,
                    'Contas.arquivada_em IS' => null,
                ])->first() : null;
                if ($investimento === null) {
                    throw new LancamentoRecusadoException('Investimento não encontrado neste perfil.');
                }
                $saldo = $numeros['saldo'];
                $aplicado = $numeros['aplicado'] ?? null;
                $this->conferirValor($saldo);
                if ($aplicado !== null) {
                    $this->conferirValor($aplicado);
                }
                $dela = $investimento->parteDaPessoa($saldo, 0, 0);
                $contaId = array_key_exists('conta', $numeros) ? $numeros['conta'] : ($posicao['separado'][$id] ?? null);
                $linhas = [['conta_id' => $investimento->conta_id, 'valor_centavos' => $saldo]];
                if ($contaId === null) {
                    $linhas[] = ['conta_id' => $patrimonio, 'valor_centavos' => -($saldo - $dela)];
                } else {
                    $this->conta($contas, $contaId, TipoConta::comSaldo());
                    $linhas[] = ['conta_id' => $contaId, 'valor_centavos' => -$saldo];
                    // O passo 1 contou a parte da pessoa como minha: volta do patrimônio.
                    $linhas[] = ['conta_id' => $patrimonio, 'valor_centavos' => $dela];
                }
                if ($dela > 0) {
                    $linhas[] = ['conta_id' => $investimento->pessoa_conta_id, 'valor_centavos' => -$dela, 'guardado_em_conta_id' => $investimento->conta_id];
                }
                $linhas = array_values(array_filter($linhas, fn(array $linha): bool => $linha['valor_centavos'] !== 0));
                $this->acertar($posicao['lancamentos']['investimentos'][$id] ?? null, $linhas);
                $investimento->set('aplicado_inicial_centavos', $aplicado ?? 0);
                $investimento->set('rendimento_anterior_centavos', $aplicado === null ? 0 : $saldo - $aplicado);
                $tabela->saveOrFail($investimento, ['associated' => false]);
            }
            $this->conferirInvestido($contas);
            $this->avancar(6);
        });
    }

    /**
     * O investido que já estava numa conta não passa do meu dinheiro nela (passos 1 e 2).
     *
     * @param array<int, \Financeiro\Model\Entity\Conta> $contas
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function conferirInvestido(array $contas): void
    {
        $posicao = (new PosicaoDeAbertura())->ler();
        foreach ($posicao['investidoDaConta'] as $contaId => $investido) {
            $meu = ($posicao['saldos'][$contaId] ?? 0)
                - array_sum(array_map(fn(array $daPessoa): int => $daPessoa[$contaId] ?? 0, $posicao['terceiros']));
            if ($investido > $meu) {
                throw new LancamentoRecusadoException(sprintf(
                    'Os investimentos que já estavam em %s somam %s, mas o seu dinheiro lá, no passo 1, é %s. Confira os valores ou marque que estava fora.',
                    $contas[$contaId]->nome ?? 'uma conta',
                    Formatador::formatarMoeda($investido),
                    Formatador::formatarMoeda($meu),
                ));
            }
        }
    }

    /**
     * O passo 6 terminou: as contas fixas se gravam uma a uma (HU-31).
     */
    public function contasFixas(): void
    {
        $this->naTransacao(function (): void {
            $this->conferirAberta();
            $this->avancar(7);
        });
    }

    /**
     * O passo 7 terminou: quem grava os tetos é a DefinirLimite.
     */
    public function tetos(): void
    {
        $this->naTransacao(function (): void {
            $this->conferirAberta();
            $this->avancar(8);
        });
    }

    /**
     * Começa: a Abertura fica travada.
     */
    public function travar(): void
    {
        $this->naTransacao(function (): void {
            $this->conferirAberta();
            $this->marcar(DateTime::now(), 'travou');
        });
    }

    /**
     * Reabre a Abertura travada (pede confirmação na tela).
     */
    public function reabrir(): void
    {
        $this->naTransacao(function (): void {
            if ($this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('abertura_concluida_em') === null) {
                throw new LancamentoRecusadoException('A Abertura não está travada.');
            }
            $this->marcar(null, 'reabriu');
        });
    }

    private function marcar(?DateTime $quando, string $acao): void
    {
        $perfis = $this->fetchTable('Financeiro.Perfis');
        $perfil = $perfis->get(PerfilAberto::id());
        $antes = $perfil->get('abertura_concluida_em')?->format('Y-m-d H:i:s');
        $perfil->set('abertura_concluida_em', $quando);
        $perfis->saveOrFail($perfil);
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $historico->saveOrFail($historico->newEntity([
            'user_id' => $this->gravar->usuarioId(),
            'entidade' => 'perfis',
            'entidade_id' => $perfil->id,
            'acao' => $acao,
            'antes' => ['abertura_concluida_em' => $antes],
            'depois' => ['abertura_concluida_em' => $quando?->format('Y-m-d H:i:s')],
        ], ['accessibleFields' => ['*' => true]]));
    }

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function conferirAberta(): void
    {
        if ($this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('abertura_concluida_em') !== null) {
            throw new LancamentoRecusadoException('A Abertura está travada. Reabra para mudar.');
        }
    }

    /**
     * Cartão ativo do perfil aberto, com a conta.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function cartao(mixed $id, string $mensagem = 'Cartão não encontrado neste perfil.'): Cartao
    {
        $tabela = $this->fetchTable('Financeiro.Cartoes');
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = is_int($id) ? $tabela->find()
            ->contain(['Contas'])
            ->where([$tabela->aliasField('id') => $id, 'Contas.arquivada_em IS' => null])
            ->first() : null;
        if ($cartao === null) {
            throw new LancamentoRecusadoException($mensagem);
        }

        return $cartao;
    }

    /**
     * Cria, edita ou exclui o lançamento da Abertura para chegar às linhas pedidas. O total é o
     * que entra nelas; sem nada entrando, o lançamento sai.
     *
     * @param array<int, array<string, int>> $linhas
     */
    private function acertar(?Lancamento $existente, array $linhas): void
    {
        $valor = array_sum(array_filter(array_column($linhas, 'valor_centavos'), fn(int $centavos): bool => $centavos > 0));
        // Conta, valor e onde está guardado: o que muda o saldo de alguém.
        $resumo = function (array $linhas): array {
            $resumo = array_map(fn($linha): string => implode(' ', [$linha['conta_id'], $linha['valor_centavos'], $linha['guardado_em_conta_id'] ?? '']), $linhas);
            sort($resumo);

            return $resumo;
        };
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
        } elseif ($resumo($linhas) !== $resumo($existente->linhas)) {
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
        if ($this->avanca) {
            $perfil->set('abertura_passo', max($passo, (int)$perfil->get('abertura_passo')));
        }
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
