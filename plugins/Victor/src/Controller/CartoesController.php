<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\CadastrarCartao;
use Financeiro\Action\ConferirFatura;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\PagarFatura;
use Financeiro\Form\PagarFaturaForm;
use Financeiro\Enum\Banco;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\ListaDeParceladas;

/**
 * Cartões de crédito do perfil Pessoal: a lista, o cadastro, a edição e o arquivamento (HU-15);
 * o cartão, as faturas e a conferência com o banco (HU-17); o pagamento da fatura (HU-18); as
 * compras parceladas (HU-19).
 * Recebe e responde; quem grava são as Actions CadastrarCartao, ConferirFatura e PagarFatura,
 * e quem calcula é o FaturasDoCartao.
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
            'compras' => $faturas->porCategoria($cartao, $hoje->firstOfMonth()),
            'ano' => $faturas->doAno($cartao, $hoje),
        ]);
    }

    /**
     * Uma fatura: os meses em volta, as compras, o resumo e a conferência com o banco.
     *
     * @param string $id
     * @param string $mes AAAA-MM (a rota só aceita esse formato).
     * @return void
     */
    public function fatura(string $id, string $mes): void
    {
        $cartao = $this->cartao($id);
        $faturas = new FaturasDoCartao();
        $data = new Date($mes . '-01');
        $linha = $faturas->linhaDoTempo($cartao, $data, Date::today());
        $this->set([
            'titulo' => 'Fatura de ' . Formatador::nomeDoMes($data),
            'subtitulo' => 'Cartão ' . $cartao->conta?->nome,
            'secao' => 'cartoes',
            'voltar' => self::LISTA . '/' . $cartao->id,
            'cartao' => $cartao,
            'cartoes' => (new ListaDeCartoes())->ativos(),
            'linha' => $linha,
            'fatura' => $linha[2],
            'compras' => $faturas->compras($cartao, $data),
        ]);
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
        $bancos = [];
        foreach (Banco::cases() as $banco) {
            $bancos[$banco->value] = $banco->rotulo();
        }
        $dias = array_combine(range(1, 31), array_map('strval', range(1, 31)));

        $this->set([
            'titulo' => $titulo,
            'secao' => 'cartoes',
            'cartao' => $cartao,
            'bancos' => $bancos,
            'dias' => $dias,
            'contasPagamento' => $this->fetchTable('Financeiro.Contas')->find('comSaldo')
                ->find('list', valueField: 'nome')
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
        ]);
        $this->viewBuilder()->setTemplate('formulario');
    }
}
