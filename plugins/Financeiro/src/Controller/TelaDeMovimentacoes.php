<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarConta;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Action\PagarFatura;
use Financeiro\Action\ReceberDeVolta;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Form\AplicacaoForm;
use Financeiro\Form\DevolucaoForm;
use Financeiro\Form\GastoForm;
use Financeiro\Form\MovimentoForm;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\SaldosDasContas;
use Financeiro\Service\SugestoesDeGasto;

/**
 * Movimentações (HU-11; na empresa, HU-33 F5): a lista por dia com os filtros e o resumo do
 * topo. A lista longa aparece por partes ("Carregar mais"). Igual nos dois perfis: o controller
 * de cada um usa este trait, e a tela é o elemento Financeiro.movimentacoes.
 *
 * Ver, editar e excluir (HU-12) abrem numa gaveta sobre a lista. Editam-se o gasto simples e,
 * desde a HU-36, a transferência, a entrada, a retirada, o ajuste, a aplicação e o resgate, cada
 * um pela Action que o criou. O pagamento de fatura, o estorno, o reembolso e a retirada ou o
 * aporte do sócio corrigem só o valor. A retirada e o aporte do sócio se excluem pela MovimentarSocio,
 * que tira os dois lados; a compra no cartão e o saldo de investimento, pela tela deles.
 */
trait TelaDeMovimentacoes
{
    public const POR_PAGINA = 50;

    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * A Action da retirada e do aporte (no AppController de cada perfil; null no que não tem).
     */
    abstract protected function movimentarSocio(GravarLancamento $gravar): ?MovimentarSocio;

    /**
     * Onde se corrige o saldo de 31/12/2026 (no AppController de cada perfil).
     */
    abstract protected function telaDaAbertura(): string;

    /**
     * Onde se abre a compra no cartão para editar ou excluir.
     */
    protected function enderecoDaCompra(int $cartao, Date $mes, int $lancamento): string
    {
        return sprintf('%s/cartoes/%d/faturas/%s/compras/%d', $this->enderecoDoPerfil(), $cartao, $mes->format('Y-m'), $lancamento);
    }

    private function enderecoDaLista(): string
    {
        return $this->enderecoDoPerfil() . '/movimentacoes';
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $this->set($this->lista());
    }

    /**
     * O detalhe na gaveta, com Editar, Excluir e o histórico.
     */
    public function ver(string $id): void
    {
        $detalhe = (new ListaDeMovimentacoes(Date::today()))->detalhe((int)$id);
        $this->set(array_merge($this->lista(), [
            'detalhe' => $detalhe,
            'editavel' => $this->forma($detalhe['lancamento']),
            'outraTela' => $this->outraTela($detalhe['lancamento']),
        ]));
        $this->render('index');
    }

    /**
     * GET mostra o formulário na gaveta; POST grava a nova versão e volta para a lista com o
     * Desfazer.
     */
    public function editar(string $id): ?Response
    {
        $hoje = Date::today();
        $lancamento = (new ListaDeMovimentacoes($hoje))->detalhe((int)$id)['lancamento'];
        $forma = $this->forma($lancamento);
        if ($forma === null) {
            throw new NotFoundException();
        }

        return match ($forma) {
            'gasto' => $this->editarGasto($lancamento, $hoje),
            'valor' => $this->corrigirValor($lancamento, $hoje),
            default => $this->editarMovimento($lancamento, $forma, $hoje),
        };
    }

    /**
     * Corrige só o valor do que tem as contas presas a outra coisa: o pagamento de uma fatura, o
     * recebido de volta de um gasto e a retirada ou o aporte do sócio (nos dois perfis). Cada um
     * pela Action que o criou, com as regras dela.
     */
    private function corrigirValor(Lancamento $lancamento, Date $hoje): ?Response
    {
        $pagamento = $lancamento->tipo === TipoLancamento::PagamentoFatura->value;
        // No pagamento, o total do lançamento tem o restante e os juros: vale o que saiu da conta.
        $atual = $lancamento->valor_total_centavos;
        foreach ($pagamento ? $lancamento->linhas : [] as $linha) {
            if ($linha->conta_id !== null && $linha->fatura_id === null) {
                $atual = abs($linha->valor_centavos);
            }
        }
        $texto = Formatador::formatarCampo($atual);
        $versao = $lancamento->versao;
        $erro = null;
        if ($this->request->is('post')) {
            $texto = (string)$this->request->getData('valor');
            $versao = (int)$this->request->getData('versao');
            $valor = Dinheiro::deTexto($texto);
            if ($valor === null || $valor <= 0) {
                $erro = 'Informe um valor como 1.234,56.';
                $this->Flash->erro('Não foi salvo. Confira 1 campo.');
            } else {
                $gravar = new GravarLancamento($hoje, $this->usuarioId());
                $socio = MovimentarSocio::doSocio($lancamento->tipo);
                try {
                    match (true) {
                        $pagamento => (new PagarFatura($gravar))->editarValor($lancamento->id, $versao, $valor),
                        $socio => $this->movimentarSocio($gravar)?->editarValor($lancamento->id, $versao, $valor),
                        default => (new ReceberDeVolta($gravar))->editarValor($lancamento->id, $versao, $valor),
                    };
                    // Os dois lados do sócio mudam juntos: o Desfazer de um lado só não vale.
                    $this->Flash->sucesso('Valor corrigido: ' . Formatador::formatarMoeda($valor), $socio ? [] : [
                        'params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $lancamento->id . '/desfazer-edicao'],
                    ]);

                    return $this->redirect($this->enderecoDaLista());
                } catch (LancamentoRecusadoException $recusado) {
                    $erro = $recusado->getMessage();
                    $this->Flash->erro($erro);
                }
            }
        }
        $this->set(array_merge($this->lista(), [
            'edicao' => [
                'id' => $lancamento->id,
                'forma' => 'valor',
                'valor' => $texto,
                'erro' => $erro,
                'versao' => $versao,
                'ajuda' => match (true) {
                    $pagamento => 'A conta e a data ficam. O que faltar da fatura fechada passa para a próxima, e o que já tinha passado se acerta.',
                    MovimentarSocio::doSocio($lancamento->tipo) => 'O valor muda nos dois perfis. As contas e a data ficam.',
                    default => 'A conta, a categoria e a data ficam.',
                },
            ],
        ]));
        $this->render('index');

        return null;
    }

    private function editarGasto(Lancamento $lancamento, Date $hoje): ?Response
    {
        $form = new GastoForm($hoje);
        $versao = $lancamento->versao;

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $versao = (int)($dados['versao'] ?? 0);
            $form->setData($dados);
            if ($form->validate($dados)) {
                try {
                    (new LancarGasto(new GravarLancamento($hoje, $this->usuarioId())))
                        ->editar($lancamento->id, $versao, GastoForm::limpar($dados));
                    $this->Flash->sucesso('Alterações salvas', [
                        'params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $lancamento->id . '/desfazer-edicao'],
                    ]);

                    return $this->redirect($this->enderecoDaLista());
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $form->setData($this->dadosDoGasto($lancamento));
        }

        $sugestoes = new SugestoesDeGasto();
        $this->set(array_merge($this->lista(), [
            'edicao' => [
                'id' => $lancamento->id,
                'forma' => 'gasto',
                'form' => $form,
                'hoje' => $hoje,
                'versao' => $versao,
                'atalhos' => $sugestoes->atalhos(),
                'descricoes' => $sugestoes->descricoes(),
                'categorias' => new ListaDeCategorias(),
                'contas' => (new SaldosDasContas())->resumo()['contas'],
                'pessoas' => $this->fetchTable('Financeiro.Contas')->find('pessoas')->all()->toList(),
            ],
        ]));
        $this->render('index');

        return null;
    }

    /**
     * Editar transferência, entrada, retirada, ajuste, aplicação e resgate (HU-36), com o
     * formulário de quando foram lançados. As regras que contam com o saldo de hoje (o
     * disponível da retirada, o saldo do ajuste) ficam para a Action, que conta sem esta
     * movimentação. A aplicação de um aporte ou resgate e a conta do ajuste não mudam.
     */
    private function editarMovimento(Lancamento $lancamento, string $forma, Date $hoje): ?Response
    {
        $aplicacao = in_array($forma, AplicacaoForm::ABAS, true);
        $form = $aplicacao ? new AplicacaoForm($hoje, $forma) : new MovimentoForm($hoje, $forma);
        $form->getValidator()->remove('valor', 'disponivel')->remove('saldo', 'diferente')->remove('motivo');
        $atuais = $this->dadosDoMovimento($lancamento, $forma);
        $fixos = array_intersect_key($atuais, array_flip($forma === 'ajustar' ? ['conta_id'] : ['investimento_id']));
        $versao = $lancamento->versao;

        if ($this->request->is('post')) {
            $dados = $fixos + (array)$this->request->getData();
            $versao = (int)($dados['versao'] ?? 0);
            $form->setData($dados);
            if ($form->validate($dados)) {
                $gravar = new GravarLancamento($hoje, $this->usuarioId());
                try {
                    if ($aplicacao) {
                        $limpo = AplicacaoForm::limpar($dados);
                        unset($limpo['investimento_id']);
                        (new AplicarOuResgatar($gravar, $hoje))->editar($lancamento->id, $versao, $limpo);
                    } else {
                        $limpo = MovimentoForm::limpar($dados);
                        if ($forma === 'ajustar') {
                            // O ajuste guarda o motivo na descrição: ela vai inteira, e a data fica.
                            $limpo = ['data' => $lancamento->data, 'motivo' => (string)$limpo['descricao'], 'descricao' => null] + $limpo;
                        }
                        (new MovimentarConta($gravar))->editar($lancamento->id, $versao, $forma, $limpo);
                    }
                    $this->Flash->sucesso('Alterações salvas', [
                        'params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $lancamento->id . '/desfazer-edicao'],
                    ]);

                    return $this->redirect($this->enderecoDaLista());
                } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $form->setData($atuais);
        }

        $resumo = (new SaldosDasContas())->resumo();
        $this->set(array_merge($this->lista(), [
            'edicao' => [
                'id' => $lancamento->id,
                'forma' => $forma,
                'form' => $form,
                'hoje' => $hoje,
                'versao' => $versao,
                'contas' => $resumo['contas'],
                'pessoas' => array_map(fn(array $pessoa) => $pessoa['conta'], $resumo['pessoas']),
                'entradas' => (new ListaDeCategorias())->resumo()['entradas'],
                'aplicacao' => $aplicacao ? $this->fetchTable('Financeiro.Investimentos')->get((int)$atuais['investimento_id'], contain: ['Contas'])->conta?->nome : null,
            ],
        ]));
        $this->render('index');

        return null;
    }

    /**
     * Recebi de volta (HU-36): o estorno ou o reembolso de um gasto, ou a pessoa com quem ele foi
     * dividido devolvendo a parte dela. GET mostra o formulário na gaveta; POST grava e volta
     * para a lista com o Desfazer.
     */
    public function devolver(string $id): ?Response
    {
        $hoje = Date::today();
        $gravar = new GravarLancamento($hoje, $this->usuarioId());
        $receber = new ReceberDeVolta($gravar);
        $original = $receber->original((int)$id);
        if ($original === null) {
            throw new NotFoundException();
        }
        $pessoa = $receber->pessoaDoGasto($original);
        $noCartao = $original->tipo === TipoLancamento::CompraCartao->value;
        $form = new DevolucaoForm($hoje, $pessoa, $noCartao);
        $chave = Text::uuid();

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $form->setData($dados);
            if ($form->validate($dados)) {
                try {
                    $devolucao = $receber->executar($original->id, DevolucaoForm::limpar($dados) + ['chave_envio' => $chave]);
                    $this->Flash->sucesso(sprintf('Recebido de volta, %s', Formatador::formatarMoeda($devolucao->valor_total_centavos)), [
                        'params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $devolucao->id . '/desfazer'],
                    ]);

                    return $this->redirect($this->enderecoDaLista());
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect($this->enderecoDaLista());
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $daConta = null;
            foreach ($original->linhas as $linha) {
                $daConta ??= $linha->conta_id !== null && $linha->valor_centavos < 0 ? $linha->conta_id : null;
            }
            $form->setData([
                'quem' => DevolucaoForm::LOJA,
                'valor' => Formatador::formatarCampo(ReceberDeVolta::suaParte($original)),
                'onde' => $noCartao ? DevolucaoForm::NO_CARTAO : (string)$daConta,
                'data' => $hoje->format('Y-m-d'),
            ]);
        }

        $this->set(array_merge($this->lista(), [
            'devolucao' => [
                'id' => $original->id,
                'form' => $form,
                'hoje' => $hoje,
                'chave' => $chave,
                'contas' => (new SaldosDasContas())->resumo()['contas'],
                'pessoa' => $pessoa === null ? null : $this->fetchTable('Financeiro.Contas')->get($pessoa),
                'deve' => $pessoa === null ? 0 : (new SaldosDasContas())->aReceber($pessoa),
                'suaParte' => ReceberDeVolta::suaParte($original),
                'noCartao' => $noCartao,
            ],
        ]));
        $this->render('index');

        return null;
    }

    /**
     * Exclui (POST, depois da confirmação): sai dos cálculos e fica no histórico, com o Desfazer.
     */
    public function excluir(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $lancamento = (new ListaDeMovimentacoes(Date::today()))->detalhe((int)$id)['lancamento'];
        $outraTela = $this->outraTela($lancamento);
        if ($outraTela !== null) {
            $this->Flash->erro($outraTela['recusa']);

            return $this->redirect($outraTela['url']);
        }
        try {
            $gravar = new GravarLancamento(Date::today(), $this->usuarioId());
            $socio = MovimentarSocio::doSocio($lancamento->tipo) ? $this->movimentarSocio($gravar) : null;
            if ($socio !== null) {
                $socio->excluir($lancamento->id);
            } else {
                // A Action confere as aplicações e os resgates (HU-24); os outros passam direto.
                (new AplicarOuResgatar($gravar, Date::today()))->excluir($lancamento->id, (int)$this->request->getData('versao'));
            }
            $this->Flash->sucesso('Movimentação excluída.', [
                'params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $lancamento->id . '/restaurar'],
            ]);
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $erro) {
            $this->Flash->erro($erro->getMessage());

            return $this->redirect($this->enderecoDaLista() . '/' . $lancamento->id);
        }

        return $this->redirect($this->enderecoDaLista());
    }

    /**
     * Onde se corrige o que tem regra própria: o saldo de investimento (só o último sai, HU-23)
     * e a compra no cartão (as parcelas de faturas fechadas ficam, HU-20). Vazio: exclui aqui.
     *
     * @return array{url: string, botao: string, icone: string, ajuda: string, recusa: string}|null
     */
    private function outraTela(Lancamento $lancamento): ?array
    {
        if ($lancamento->tipo === TipoLancamento::Abertura->value) {
            return [
                'url' => $this->telaDaAbertura(),
                'botao' => 'Corrigir saldo inicial',
                'icone' => 'pencil-simple',
                'ajuda' => 'É o saldo de 31/12/2026, de onde o sistema começa a contar. Ele se corrige na tela do saldo inicial.',
                'recusa' => 'O saldo inicial se corrige na tela dele.',
            ];
        }
        $investimento = $this->investimentoDoSaldo($lancamento);
        if ($investimento !== null) {
            return [
                'url' => $this->enderecoDoPerfil() . '/investimentos/' . $investimento,
                'botao' => 'Ver investimento',
                'icone' => 'trend-up',
                'ajuda' => 'É um saldo de investimento: para corrigir, exclua o último saldo na tela do investimento.',
                'recusa' => 'Saldo de investimento se exclui na tela do investimento.',
            ];
        }
        $compra = (new FaturasDoCartao())->parcelasDaCompra($lancamento->id, Date::today());
        if ($compra === null) {
            return null;
        }
        // A fatura da primeira parcela que ainda muda; com todas travadas, a da última.
        $parcela = $compra['parcelas'][min($compra['travadas'], count($compra['parcelas']) - 1)];

        return [
            'url' => $this->enderecoDaCompra($compra['cartao']->id, $parcela['mes'], $lancamento->id),
            'botao' => 'Ver compra na fatura',
            'icone' => 'credit-card',
            'ajuda' => 'É uma compra no cartão: para editar ou excluir, abra a compra na fatura.',
            'recusa' => 'Compra no cartão se exclui na fatura.',
        ];
    }

    /**
     * O investimento de um saldo atualizado (HU-23): ele se exclui só na tela do investimento,
     * onde só o último sai. Vazio se não for rendimento de uma aplicação.
     */
    private function investimentoDoSaldo(Lancamento $lancamento): ?int
    {
        if ($lancamento->tipo !== TipoLancamento::Rendimento->value) {
            return null;
        }
        $contas = array_values(array_filter(array_map(fn($linha): ?int => $linha->conta_id, $lancamento->linhas)));
        if ($contas === []) {
            return null;
        }
        $investimento = $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->where(['Investimentos.conta_id IN' => $contas])
            ->first();

        return $investimento === null ? null : (int)$investimento->get('id');
    }

    /**
     * Como a movimentação se edita aqui (HU-36): `gasto` (o simples, uma conta e uma categoria),
     * `transferir`, `entrada`, `retirada`, `ajustar`, `aplicar` ou `resgatar`, pelas linhas que a
     * Action de cada uma grava; `valor` corrige só o valor (o pagamento da fatura, o recebido de
     * volta e, na empresa, o sócio). Nulo: não se edita aqui (a compra no cartão, o saldo de
     * investimento, a abertura e o lado pessoal do sócio).
     */
    private function forma(Lancamento $lancamento): ?string
    {
        $linhas = $lancamento->linhas;
        $daPessoa = array_values(array_filter($linhas, fn($linha): bool => $linha->guardado_em_conta_id !== null));
        $daConta = array_values(array_filter($linhas, fn($linha): bool => $linha->conta_id !== null && $linha->guardado_em_conta_id === null));
        $deCategoria = array_values(array_filter($linhas, fn($linha): bool => $linha->categoria_id !== null));
        $duas = count($linhas) === 2;

        return match (true) {
            // O gasto simples ou dividido com uma pessoa (a parte dela, positiva, sem "guardado em").
            $lancamento->tipo === TipoLancamento::Gasto->value => $lancamento->parcelas === 1 && count($deCategoria) === 1
                && ($duas ? count($daConta) === 1 : count($linhas) === 3 && count($daConta) === 2 && $daPessoa === [] && $this->dividido($daConta))
                ? 'gasto' : null,
            $lancamento->tipo === TipoLancamento::Transferencia->value => $duas && count($daConta) === 2 ? 'transferir' : null,
            $lancamento->tipo === TipoLancamento::Receita->value => $duas && count($daConta) === 1 && count($deCategoria) === 1 ? 'entrada' : null,
            $lancamento->tipo === TipoLancamento::Ajuste->value => $duas && count($daConta) === 1 ? 'ajustar' : null,
            $lancamento->tipo === TipoLancamento::MovimentoTerceiro->value => match (true) {
                $duas && count($daConta) === 1 && count($daPessoa) === 1 => $daConta[0]->valor_centavos > 0 ? 'entrada' : 'retirada',
                count($linhas) === 4 && count($daConta) === 2 && count($daPessoa) === 2 => 'retirada',
                default => null,
            },
            in_array($lancamento->tipo, [TipoLancamento::Aporte->value, TipoLancamento::Resgate->value], true)
                => $this->investimentoDaAplicacao($lancamento) === null ? null : ($lancamento->tipo === TipoLancamento::Aporte->value ? 'aplicar' : 'resgatar'),
            in_array($lancamento->tipo, [TipoLancamento::PagamentoFatura->value, TipoLancamento::Estorno->value, TipoLancamento::Reembolso->value], true) => 'valor',
            MovimentarSocio::doSocio($lancamento->tipo) => $this->movimentarSocio(new GravarLancamento(Date::today(), $this->usuarioId())) === null ? null : 'valor',
            default => null,
        };
    }

    /**
     * Se as duas linhas de conta de um gasto são a que pagou e a da pessoa que deve a parte dela.
     *
     * @param list<\Financeiro\Model\Entity\LinhaLancamento> $daConta
     */
    private function dividido(array $daConta): bool
    {
        $deve = array_values(array_filter($daConta, fn($linha): bool => $linha->valor_centavos > 0));

        return count($deve) === 1 && $this->fetchTable('Financeiro.Contas')->pessoaAtiva($deve[0]->conta_id);
    }

    /**
     * A aplicação de um aporte ou resgate (não excluída). Vazio se não houver.
     */
    private function investimentoDaAplicacao(Lancamento $lancamento): ?int
    {
        $contas = array_values(array_filter(array_map(fn($linha): ?int => $linha->guardado_em_conta_id === null ? $linha->conta_id : null, $lancamento->linhas)));
        if ($contas === []) {
            return null;
        }
        $investimento = $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->where(['Investimentos.conta_id IN' => $contas])
            ->first();

        return $investimento === null ? null : (int)$investimento->get('id');
    }

    /**
     * Os campos do formulário a partir da movimentação gravada, como a aba de Movimentar conta
     * (ou de Aplicar e resgatar) que a lançou.
     *
     * @return array<string, string>
     */
    private function dadosDoMovimento(Lancamento $lancamento, string $forma): array
    {
        $daConta = array_values(array_filter($lancamento->linhas, fn($linha): bool => $linha->conta_id !== null && $linha->guardado_em_conta_id === null));
        $daPessoa = current(array_filter($lancamento->linhas, fn($linha): bool => $linha->guardado_em_conta_id !== null));
        $categoria = current(array_filter($lancamento->linhas, fn($linha): bool => $linha->categoria_id !== null));
        $saiu = current(array_filter($daConta, fn($linha): bool => $linha->valor_centavos < 0));
        $entrou = current(array_filter($daConta, fn($linha): bool => $linha->valor_centavos > 0));
        $dados = [
            'valor' => Formatador::formatarCampo($lancamento->valor_total_centavos),
            'data' => $lancamento->data->format('Y-m-d'),
            'descricao' => (string)$lancamento->descricao,
            'de_quem' => $daPessoa === false ? MovimentoForm::MEU : (string)$daPessoa->conta_id,
        ];

        return $dados + match ($forma) {
            'transferir' => ['origem_id' => (string)$saiu->conta_id, 'destino_id' => (string)$entrou->conta_id],
            'entrada' => ['conta_id' => (string)$daConta[0]->conta_id, 'categoria_id' => $categoria === false ? '' : (string)$categoria->categoria_id],
            // Para a pessoa, o destino é ela; para a carteira, a conta em que entrou.
            'retirada' => ['conta_id' => (string)$saiu->conta_id, 'destino_id' => (string)($entrou === false ? $daPessoa->conta_id : $entrou->conta_id)],
            'ajustar' => [
                'conta_id' => (string)$daConta[0]->conta_id,
                'saldo' => Formatador::formatarCampo((new SaldosDasContas())->saldoDe($daConta[0]->conta_id)),
            ],
            'aplicar', 'resgatar' => [
                'conta_id' => (string)current(array_filter($daConta, fn($linha): bool => $linha->valor_centavos * ($forma === 'aplicar' ? -1 : 1) > 0))->conta_id,
                'investimento_id' => (string)$this->investimentoDaAplicacao($lancamento),
            ],
        };
    }

    /**
     * Os campos do formulário a partir do gasto gravado.
     *
     * @return array<string, string>
     */
    private function dadosDoGasto(Lancamento $lancamento): array
    {
        $dados = [
            'data' => $lancamento->data->format('Y-m-d'),
            'descricao' => (string)$lancamento->descricao,
        ];
        $dados['valor'] = Formatador::formatarCampo($lancamento->valor_total_centavos);
        $dados['de_quem'] = GastoForm::MEU;
        foreach ($lancamento->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $dados['categoria_id'] = (string)$linha->categoria_id;
            } elseif ($linha->valor_centavos > 0) {
                // A parte de outra pessoa num gasto dividido (HU-36).
                $dados['de_quem'] = (string)$linha->conta_id;
                $dados['parte'] = Formatador::formatarCampo($linha->valor_centavos);
            } else {
                $dados['conta_id'] = (string)$linha->conta_id;
            }
        }

        return $dados;
    }

    /**
     * A lista com os filtros pedidos, para o index e para o fundo da gaveta.
     *
     * @return array<string, mixed>
     */
    private function lista(): array
    {
        $hoje = Date::today();
        $consulta = $this->request->getQueryParams();
        $numero = fn(string $campo): ?int => is_string($consulta[$campo] ?? null) && ctype_digit($consulta[$campo]) ? (int)$consulta[$campo] : null;
        $filtros = [
            'periodo' => is_string($consulta['periodo'] ?? null) ? $consulta['periodo'] : '',
            'categoria' => $numero('categoria'),
            'conta' => $numero('conta'),
            'busca' => is_string($consulta['busca'] ?? null) ? mb_substr(trim($consulta['busca']), 0, 100) : '',
        ];
        $resultado = (new ListaDeMovimentacoes($hoje))->listar($filtros);
        $pagina = max(1, min($numero('pagina') ?? 1, 1000));
        $mostrar = $pagina * self::POR_PAGINA;

        $subtitulo = $resultado['periodo']['rotulo'];
        if ($resultado['categoria'] !== null) {
            $subtitulo = 'Só ' . $resultado['categoria']['nome'] . ', ' . mb_strtolower($subtitulo);
        }

        return [
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => 'Movimentações',
            'subtitulo' => $subtitulo,
            'secao' => 'movimentacoes',
            'resultado' => $resultado,
            'itens' => array_slice($resultado['itens'], 0, $mostrar),
            'proxima' => count($resultado['itens']) > $mostrar
                ? ['?' => array_filter(['pagina' => $pagina + 1, 'periodo' => $resultado['periodo']['valor']] + $filtros, fn($valor): bool => $valor !== null && $valor !== '')]
                : null,
            'filtros' => ['periodo' => $resultado['periodo']['valor']] + $filtros,
            'filtrando' => $filtros['categoria'] !== null || $filtros['conta'] !== null || $filtros['busca'] !== '',
            'periodos' => ListaDeMovimentacoes::periodos($hoje),
            'categorias' => $this->opcoesDeCategoria(),
            'contas' => $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
                ->where(['Contas.tipo IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo())])
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
            'detalhe' => null,
            'edicao' => null,
            'devolucao' => null,
        ];
    }

    /**
     * Gastos (principais e, embaixo, as subcategorias) e entradas, para o filtro.
     *
     * @return array<string, array<int, string>>
     */
    private function opcoesDeCategoria(): array
    {
        $resumo = (new ListaDeCategorias())->resumo();
        $gastos = [];
        foreach ($resumo['gastos'] as $item) {
            $gastos[$item['categoria']->id] = $item['categoria']->nome;
            foreach ($item['subcategorias'] as $subcategoria) {
                $gastos[$subcategoria->id] = '— ' . $subcategoria->nome;
            }
        }
        $entradas = [];
        foreach ($resumo['entradas'] as $categoria) {
            $entradas[$categoria->id] = $categoria->nome;
        }

        return array_filter(['Gastos' => $gastos, 'Entradas' => $entradas]);
    }
}
