<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\CadastrarCartao;
use Financeiro\Action\ConferirFatura;
use Financeiro\Action\EditarCompraNoCartao;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\PagarFatura;
use Financeiro\Form\GastoForm;
use Financeiro\Form\PagarFaturaForm;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeParceladas;
use Financeiro\Service\OpcoesDoCartao;
use Financeiro\Service\SugestoesDeGasto;

/**
 * Cartões de crédito do perfil Pessoal: a lista, o cadastro, a edição e o arquivamento (HU-15);
 * o cartão, as faturas e a conferência com o banco (HU-17); o pagamento da fatura (HU-18); as
 * compras parceladas (HU-19); a compra na gaveta da fatura, a edição e a exclusão (HU-20).
 * Recebe e responde; quem grava são as Actions CadastrarCartao, ConferirFatura, PagarFatura e
 * EditarCompraNoCartao, e quem calcula é o FaturasDoCartao.
 */
class CartoesController extends AppController
{
    private const LISTA = '/pessoal/cartoes';

    /**
     * @return void
     */
    public function index(): void
    {
        $lista = new ListaDeCartoes();
        $faturas = new FaturasDoCartao();
        $hoje = Date::today();
        $cartoes = $lista->ativos();
        $paineis = [];
        foreach ($cartoes as $cartao) {
            $paineis[] = [
                'cartao' => $cartao,
                'compras' => $faturas->porCategoria($cartao, $hoje->firstOfMonth()),
                'faturas' => $faturas->linhaDoTempo($cartao, $faturas->faturaAberta($cartao, $hoje), $hoje, 1, 0),
            ];
        }
        $this->set([
            'titulo' => 'Cartões',
            'subtitulo' => Formatador::formatarMes($hoje->year, $hoje->month),
            'secao' => 'cartoes',
            'cartoes' => $cartoes,
            'paineis' => $paineis,
            'mes' => $hoje->firstOfMonth(),
            'arquivados' => $lista->arquivados(),
        ]);
    }

    /**
     * O cartão: dias, limite, compras do mês por categoria e as faturas do ano.
     *
     * @param string $id
     * @return void
     */
    public function ver(string $id): void
    {
        $cartao = $this->cartao($id);
        $faturas = new FaturasDoCartao();
        $hoje = Date::today();
        $this->set([
            'titulo' => (string)$cartao->conta?->nome,
            'subtitulo' => 'Cartão de crédito',
            'secao' => 'cartoes',
            'voltar' => self::LISTA,
            'cartao' => $cartao,
            'mes' => $hoje->firstOfMonth(),
            'limite' => $faturas->limite($cartao, $hoje),
            'aberta' => $faturas->faturaAberta($cartao, $hoje),
            'paga' => $faturas->quitada($cartao, $hoje),
            'compras' => $faturas->porCategoria($cartao, $hoje->firstOfMonth()),
            'ano' => $faturas->doAno($cartao, $hoje),
        ]);
    }

    /**
     * Uma fatura: os meses em volta, as compras, o resumo e a conferência com o banco.
     *
     * @param string $id
     * @param string $mes AAAA-MM (a rota só aceita esse formato).
     * @return \Cake\Http\Response|null
     */
    public function fatura(string $id, string $mes): ?Response
    {
        $cartao = $this->cartao($id);
        $limites = (new FaturasDoCartao())->limites($cartao, Date::today());
        $data = new Date($mes . '-01');
        // Fora da navegação (HU-36), vai para a fatura mais próxima dentro dela.
        $perto = match (true) {
            $data->lessThan($limites['primeira']) => $limites['primeira'],
            $data->greaterThan($limites['ultima']) => $limites['ultima'],
            default => null,
        };
        if ($perto !== null) {
            return $this->redirect(self::LISTA . "/{$cartao->id}/faturas/" . $perto->format('Y-m'));
        }
        $this->set($this->dadosDaFatura($cartao, $mes));

        return null;
    }

    /**
     * Uma compra da fatura na gaveta (HU-20; Figma: Co-fatura-inter-item): a parcela desta
     * fatura, os dados da compra, Editar e Excluir, que pede confirmação.
     *
     * @param string $id
     * @param string $mes AAAA-MM
     * @param string $compra O lançamento da compra.
     * @return void
     */
    public function compra(string $id, string $mes, string $compra): void
    {
        $cartao = $this->cartao($id);
        $hoje = Date::today();
        $detalhe = $this->compraDaFatura($cartao, $mes, $compra);
        $this->set(array_merge($this->dadosDaFatura($cartao, $mes), [
            'detalhe' => $detalhe + [
                'destinos' => (new EditarCompraNoCartao(new GravarLancamento($hoje, $this->usuarioId()), $hoje))->destinos($detalhe['lancamento']->id),
            ],
        ]));
        $this->render('fatura');
    }

    /**
     * Move a compra para outra fatura aberta (HU-36: o banco atrasou o lançamento), com as
     * parcelas que não estão travadas. Volta para a fatura de destino com o Desfazer.
     *
     * @param string $id
     * @param string $mes AAAA-MM
     * @param string $compra
     * @return \Cake\Http\Response
     */
    public function moverCompra(string $id, string $mes, string $compra): Response
    {
        $this->request->allowMethod('post');
        $cartao = $this->cartao($id);
        $detalhe = $this->compraDaFatura($cartao, $mes, $compra);
        $lancamento = $detalhe['lancamento'];
        $hoje = Date::today();
        $para = (string)$this->request->getData('para');
        try {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $para) !== 1) {
                throw new LancamentoRecusadoException(EditarCompraNoCartao::OUTRA_FATURA);
            }
            (new EditarCompraNoCartao(new GravarLancamento($hoje, $this->usuarioId()), $hoje))
                ->mover($lancamento->id, (int)$this->request->getData('versao'), new Date($para . '-01'));
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());

            return $this->redirect($detalhe['endereco']);
        }
        $destino = new Date($para . '-01');
        $this->Flash->sucesso('Compra movida para a fatura de ' . Formatador::nomeDoMes($destino) . '.', [
            'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer-edicao'],
        ]);

        return $this->redirect(self::LISTA . "/{$cartao->id}/faturas/$para");
    }

    /**
     * Editar a compra (Figma: Co-compra-parcelada-editar). Valor e parcelas valem só para as
     * parcelas em faturas abertas; categoria e descrição, para todas. Cartão e data não mudam.
     * Valida com o GastoForm do Lançar, sem as regras do cartão e da data, que não mudam.
     *
     * @param string $id
     * @param string $mes AAAA-MM
     * @param string $compra
     * @return \Cake\Http\Response|null
     */
    public function editarCompra(string $id, string $mes, string $compra): ?Response
    {
        $cartao = $this->cartao($id);
        $hoje = Date::today();
        $detalhe = $this->compraDaFatura($cartao, $mes, $compra);
        $lancamento = $detalhe['lancamento'];
        $total = count($detalhe['parcelas']);
        $travadas = $detalhe['travadas'];
        $fatura = self::LISTA . "/{$cartao->id}/faturas/$mes";
        $endereco = "$fatura/compras/{$lancamento->id}";
        // O que não muda vai fixo (sem tudo travado, valor e parcelas vêm do formulário).
        $fixos = [
            'pagar_com' => GastoForm::CARTAO,
            'cartao_id' => (string)$cartao->id,
            'data' => $lancamento->data->format('Y-m-d'),
        ];
        if ($travadas === $total) {
            $fixos += ['valor' => Formatador::formatarCampo($lancamento->valor_total_centavos), 'parcelas' => (string)$lancamento->parcelas];
        }
        $form = new GastoForm($hoje);
        // Cartão e data não mudam aqui: as regras do Lançar para eles (cartão ativo, data até
        // hoje) não valem. A compra de um cartão arquivado também se corrige.
        $form->getValidator()->remove('cartao_id')->remove('data');
        $versao = $lancamento->versao;

        if ($this->request->is('post')) {
            $enviados = array_intersect_key((array)$this->request->getData(), array_flip(['valor', 'categoria_id', 'descricao', 'parcelas']));
            $dados = $fixos + $enviados;
            $versao = (int)$this->request->getData('versao');
            $form->setData($dados);
            if ($form->validate($dados)) {
                $limpo = GastoForm::limpar($dados);
                try {
                    (new EditarCompraNoCartao(new GravarLancamento($hoje, $this->usuarioId()), $hoje))
                        ->editar($lancamento->id, $versao, array_intersect_key($limpo, array_flip(['valor_centavos', 'parcelas', 'categoria_id', 'descricao'])));
                    $this->Flash->sucesso('Alterações salvas', [
                        'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer-edicao'],
                    ]);

                    return $this->redirect($fatura);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $form->setData($fixos + [
                'valor' => Formatador::formatarCampo($lancamento->valor_total_centavos),
                'categoria_id' => (string)$detalhe['categoria_id'],
                'descricao' => (string)$lancamento->descricao,
                'parcelas' => (string)$lancamento->parcelas,
            ]);
        }

        $sugestoes = new SugestoesDeGasto();
        $this->set(array_merge($this->dadosDaFatura($cartao, $mes), [
            'edicao' => [
                'endereco' => $endereco,
                'form' => $form,
                'hoje' => $hoje,
                'versao' => $versao,
                'atalhos' => $sugestoes->atalhos(),
                'descricoes' => $sugestoes->descricoes(),
                'categorias' => new ListaDeCategorias(),
                'compra' => [
                    'cartao' => (string)$cartao->conta?->nome,
                    'data' => $lancamento->data->format('d/m/Y'),
                    'parcelas' => $travadas === $total ? null : $this->opcoesDeParcelas($travadas, (int)$form->getData('parcelas')),
                    'travadas' => $travadas,
                    'valor_travado' => $detalhe['valor_travado'],
                    'aviso' => $this->avisoDasTravadas($travadas, $total),
                ],
            ],
        ]));
        $this->render('fatura');

        return null;
    }

    /**
     * Exclui a compra (POST, depois da confirmação). Com parcelas em faturas fechadas, tira só
     * as outras. Volta para a fatura com o Desfazer.
     *
     * @param string $id
     * @param string $mes AAAA-MM
     * @param string $compra
     * @return \Cake\Http\Response
     */
    public function excluirCompra(string $id, string $mes, string $compra): Response
    {
        $this->request->allowMethod('post');
        $cartao = $this->cartao($id);
        $detalhe = $this->compraDaFatura($cartao, $mes, $compra);
        $lancamento = $detalhe['lancamento'];
        $fatura = self::LISTA . "/{$cartao->id}/faturas/$mes";
        $hoje = Date::today();
        try {
            (new EditarCompraNoCartao(new GravarLancamento($hoje, $this->usuarioId()), $hoje))
                ->excluir($lancamento->id, (int)$this->request->getData('versao'));
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());

            return $this->redirect("$fatura/compras/{$lancamento->id}");
        }
        $saem = count($detalhe['parcelas']) - $detalhe['travadas'];
        if ($detalhe['travadas'] === 0) {
            $this->Flash->sucesso('Compra excluída.', [
                'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/restaurar'],
            ]);
        } else {
            $this->Flash->sucesso(
                ($saem === 1 ? '1 parcela excluída.' : "$saem parcelas excluídas.") . ' As de faturas fechadas continuam.',
                ['params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer-edicao']],
            );
        }

        return $this->redirect($fatura);
    }

    /**
     * Conferir com o banco: guarda o total do aplicativo do banco e volta para a fatura.
     *
     * @param string $id
     * @param string $mes AAAA-MM
     * @return \Cake\Http\Response
     */
    public function conferir(string $id, string $mes): Response
    {
        $cartao = $this->cartao($id);
        $limites = (new FaturasDoCartao())->limites($cartao, Date::today());
        $data = new Date($mes . '-01');
        if ($data->lessThan($limites['primeira']) || $data->greaterThan($limites['ultima'])) {
            throw new NotFoundException();
        }
        try {
            (new ConferirFatura())->executar($cartao->id, new Date($mes . '-01'), (string)$this->request->getData('total'));
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect(self::LISTA . "/{$cartao->id}/faturas/$mes");
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function novo(): ?Response
    {
        /** @var \Financeiro\Model\Entity\Cartao $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->newEmptyEntity();
        if ($this->request->is('post')) {
            $cartao = (new CadastrarCartao())->criar((array)$this->request->getData());
            if (!$cartao->hasErrors()) {
                $this->Flash->sucesso('Cartão cadastrado.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($cartao, 'Novo cartão');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        $cadastrar = new CadastrarCartao();
        $cartao = $cadastrar->buscar((int)$id);
        $cartao->patch([
            'nome' => $cartao->conta?->nome,
            'banco' => $cartao->conta?->banco,
            'limite' => Formatador::formatarCampo($cartao->limite_centavos),
            'meta' => $cartao->meta_fatura_centavos === null ? '' : Formatador::formatarCampo($cartao->meta_fatura_centavos),
        ]);
        if ($this->request->is('post')) {
            $cartao = $cadastrar->editar((int)$id, (array)$this->request->getData());
            if (!$cartao->hasErrors()) {
                $this->Flash->sucesso('Cartão salvo.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($cartao, 'Editar cartão');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        (new CadastrarCartao())->arquivar((int)$id);
        $this->Flash->sucesso('Cartão arquivado.');

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function reativar(string $id): Response
    {
        (new CadastrarCartao())->reativar((int)$id);
        $this->Flash->sucesso('Cartão reativado.');

        return $this->redirect(self::LISTA);
    }

    /**
     * As compras parceladas de todos os cartões: o que falta, cada compra e os meses que vêm.
     *
     * @return void
     */
    public function parceladas(): void
    {
        $hoje = Date::today();
        $parceladas = (new ListaDeParceladas())->resumo($hoje);
        $quantas = count($parceladas['compras']);
        $this->set([
            'titulo' => 'Compras parceladas',
            'subtitulo' => $quantas === 1 ? '1 compra em andamento' : "$quantas compras em andamento",
            'secao' => 'cartoes',
            'voltar' => self::LISTA,
            'parceladas' => $parceladas,
            'cartoes' => (new ListaDeCartoes())->ativos(),
            'mes' => $hoje->firstOfMonth(),
        ]);
    }

    /**
     * Pagar a fatura: o valor (o que falta, de início), a conta que paga, a data e, no parcial,
     * os juros. Fatura sem nada a pagar volta para a fatura.
     *
     * @param string $id
     * @param string $mes AAAA-MM
     * @return \Cake\Http\Response|null
     */
    public function pagar(string $id, string $mes): ?Response
    {
        $cartao = $this->cartao($id);
        $hoje = Date::today();
        $data = new Date($mes . '-01');
        $fatura = (new FaturasDoCartao())->fatura($cartao, $data, $hoje);
        $endereco = self::LISTA . "/{$cartao->id}/faturas/$mes";
        if ($fatura['situacao'] === 'futura' || $fatura['falta'] === 0) {
            $this->Flash->erro('Esta fatura não tem nada a pagar.');

            return $this->redirect($endereco);
        }
        $nomeDoMes = Formatador::nomeDoMes($data);
        $form = new PagarFaturaForm($hoje, $fatura['falta']);
        $chave = Text::uuid();

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $form->setData($dados);
            if ($form->validate($dados)) {
                $limpo = PagarFaturaForm::limpar($dados);
                try {
                    $pago = (new PagarFatura(new GravarLancamento($hoje, $this->usuarioId())))
                        ->executar($cartao->id, $data, $limpo + ['chave_envio' => $chave]);
                    $mensagem = "Fatura de $nomeDoMes paga com " . Formatador::formatarMoeda($limpo['valor_centavos']) . '.';
                    if ($pago['restante'] > 0) {
                        $mensagem .= sprintf(
                            ' %s passaram para a fatura de %s%s.',
                            Formatador::formatarMoeda($pago['restante']),
                            Formatador::nomeDoMes($data->addMonths(1)),
                            $limpo['juros_centavos'] > 0 ? ', com ' . Formatador::formatarMoeda($limpo['juros_centavos']) . ' de juros' : '',
                        );
                    }
                    $this->Flash->sucesso($mensagem, ['params' => ['desfazer' => '/pessoal/lancamentos/' . $pago['pagamento']->id . '/desfazer']]);

                    return $this->redirect($endereco);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect($endereco);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $juros = $this->fetchTable('Financeiro.Categorias')->find()
                ->where(['Categorias.grupo' => 'gasto', 'Categorias.nome' => 'Juros e taxas', 'Categorias.arquivada_em IS' => null])
                ->first();
            $form->setData([
                'valor' => Formatador::formatarCampo($fatura['falta']),
                'conta_id' => $cartao->conta_pagamento_id,
                'data' => $hoje->format('Y-m-d'),
                'juros_categoria_id' => $juros?->id,
            ]);
        }

        $this->set([
            'titulo' => "Pagar fatura de $nomeDoMes",
            'subtitulo' => 'Cartão ' . $cartao->conta?->nome,
            'secao' => 'cartoes',
            'voltar' => $endereco,
            'form' => $form,
            'fatura' => $fatura,
            'endereco' => $endereco,
            'chave' => $chave,
            'hoje' => $hoje,
            'contas' => $this->fetchTable('Financeiro.Contas')->find('comSaldo')
                ->find('list', valueField: 'nome')
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
            'categorias' => $this->categoriasDeGasto(),
        ]);

        return null;
    }

    /**
     * Os dados da tela da fatura, também o fundo da gaveta da compra (HU-20).
     *
     * @param string $mes AAAA-MM
     * @return array<string, mixed>
     */
    private function dadosDaFatura(Cartao $cartao, string $mes): array
    {
        $faturas = new FaturasDoCartao();
        $data = new Date($mes . '-01');
        $hoje = Date::today();
        // Só os meses dentro da navegação (HU-36).
        $limites = $faturas->limites($cartao, $hoje);
        $linha = array_values(array_filter(
            $faturas->linhaDoTempo($cartao, $data, $hoje),
            fn(array $item): bool => !$item['mes']->lessThan($limites['primeira']) && !$item['mes']->greaterThan($limites['ultima']),
        ));
        $fatura = $faturas->fatura($cartao, $data, $hoje);

        return [
            'titulo' => 'Fatura de ' . Formatador::nomeDoMes($data),
            'subtitulo' => 'Cartão ' . $cartao->conta?->nome,
            'secao' => 'cartoes',
            'voltar' => self::LISTA . '/' . $cartao->id,
            'cartao' => $cartao,
            'cartoes' => (new ListaDeCartoes())->ativos(),
            'linha' => $linha,
            'fatura' => $fatura,
            'compras' => $faturas->compras($cartao, $data),
            'detalhe' => null,
            'edicao' => null,
        ];
    }

    /**
     * A compra com uma parcela nesta fatura do cartão, com a categoria e a parcela da fatura.
     * Outra coisa (outro cartão, outro mês, um gasto que não é compra no cartão): 404.
     *
     * @param string $mes AAAA-MM
     * @return array<string, mixed>
     */
    private function compraDaFatura(Cartao $cartao, string $mes, string $compra): array
    {
        $detalhe = (new FaturasDoCartao())->parcelasDaCompra((int)$compra, Date::today());
        if ($detalhe === null || $detalhe['cartao']->id !== $cartao->id) {
            throw new NotFoundException();
        }
        $data = new Date($mes . '-01');
        $daFatura = array_values(array_filter($detalhe['parcelas'], fn(array $parcela): bool => $parcela['mes']->equals($data)));
        if ($daFatura === []) {
            throw new NotFoundException();
        }

        return $detalhe + [
            'parcela' => $daFatura[0],
            'categoria' => $this->fetchTable('Financeiro.Categorias')->get($detalhe['categoria_id'], contain: ['Pai']),
            'endereco' => self::LISTA . "/{$cartao->id}/faturas/$mes/compras/{$detalhe['lancamento']->id}",
        ];
    }

    /**
     * As parcelas que a edição aceita: mais que as travadas, até o máximo. Uma escolha abaixo
     * (recusada) continua na lista para a tela mostrar o que foi enviado.
     *
     * @return array<int, string>
     */
    private function opcoesDeParcelas(int $travadas, int $escolhida): array
    {
        $primeira = $escolhida >= 1 ? min($travadas + 1, $escolhida) : $travadas + 1;
        $opcoes = [];
        foreach (range($primeira, LancarCompraNoCartao::MAXIMO_DE_PARCELAS) as $numero) {
            $opcoes[$numero] = $numero === 1 ? 'À vista' : $numero . 'x';
        }

        return $opcoes;
    }

    /**
     * O aviso do formulário quando há parcelas em faturas fechadas.
     *
     * @return array{titulo: string, texto: string}|null
     */
    private function avisoDasTravadas(int $travadas, int $total): ?array
    {
        if ($travadas === 0) {
            return null;
        }
        if ($travadas === $total) {
            return ['titulo' => 'Todas as parcelas estão em faturas fechadas', 'texto' => 'Só a categoria e a descrição mudam.'];
        }
        $faltam = $total - $travadas;

        return [
            'titulo' => $travadas === 1 ? '1 parcela está em fatura fechada e não muda' : "$travadas parcelas estão em faturas fechadas e não mudam",
            'texto' => 'Valor e parcelas novos valem só ' . ($faltam === 1 ? 'para a que falta' : "para as $faltam que faltam") . '. Categoria e descrição mudam em todas.',
        ];
    }

    /**
     * As categorias de gasto ativas para o select, agrupadas pela principal.
     *
     * @return array<string, array<int, string>>
     */
    private function categoriasDeGasto(): array
    {
        $todas = $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.grupo' => 'gasto', 'Categorias.arquivada_em IS' => null])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->all()
            ->toList();
        $principais = array_filter($todas, fn($categoria): bool => $categoria->categoria_pai_id === null);
        $grupos = [];
        foreach ($principais as $principal) {
            $filhas = array_filter($todas, fn($categoria): bool => $categoria->categoria_pai_id === $principal->id);
            $grupos[$principal->nome] = [$principal->id => $principal->nome];
            foreach ($filhas as $filha) {
                $grupos[$principal->nome][$filha->id] = $filha->nome;
            }
        }

        return $grupos;
    }

    /**
     * O cartão do perfil aberto, com a conta e a conta que paga. De outro perfil: 404.
     */
    private function cartao(string $id): Cartao
    {
        /** @var \Financeiro\Model\Entity\Cartao */
        return $this->fetchTable('Financeiro.Cartoes')->get((int)$id, contain: ['Contas', 'ContaPagamento']);
    }

    /**
     * Formulário de novo cartão e de edição: bancos para a arte, os 31 dias e as contas que
     * podem pagar a fatura (bancos e carteira ativos do perfil).
     */
    private function formulario(Cartao $cartao, string $titulo): void
    {
        $this->set([
            'titulo' => $titulo,
            'secao' => 'cartoes',
            'cartao' => $cartao,
        ] + (new OpcoesDoCartao())->ler());
        $this->viewBuilder()->setTemplate('formulario');
    }
}
