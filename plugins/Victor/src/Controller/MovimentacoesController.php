<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Form\GastoForm;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\SaldosDasContas;
use Financeiro\Service\SugestoesDeGasto;

/**
 * Movimentações do perfil Pessoal (HU-11): a lista por dia com os filtros e o resumo do topo.
 * A lista longa aparece por partes ("Carregar mais").
 *
 * Ver, editar e excluir (HU-12) abrem numa gaveta sobre a lista. Só o gasto simples se edita;
 * o resto se corrige excluindo e lançando de novo.
 */
class MovimentacoesController extends AppController
{
    public const POR_PAGINA = 50;

    private const LISTA = '/pessoal/movimentacoes';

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
            'editavel' => $this->editavel($detalhe['lancamento']),
            'investimento' => $this->investimentoDoSaldo($detalhe['lancamento']),
        ]));
        $this->render('index');
    }

    /**
     * GET mostra o formulário do gasto na gaveta; POST grava a nova versão e volta para a lista
     * com o Desfazer.
     */
    public function editar(string $id): ?Response
    {
        $hoje = Date::today();
        $detalhe = (new ListaDeMovimentacoes($hoje))->detalhe((int)$id);
        $lancamento = $detalhe['lancamento'];
        if (!$this->editavel($lancamento)) {
            throw new NotFoundException();
        }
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
                        'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer-edicao'],
                    ]);

                    return $this->redirect(self::LISTA);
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
                'form' => $form,
                'hoje' => $hoje,
                'versao' => $versao,
                'atalhos' => $sugestoes->atalhos(),
                'descricoes' => $sugestoes->descricoes(),
                'categorias' => new ListaDeCategorias(),
                'contas' => (new SaldosDasContas())->resumo()['contas'],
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
        $investimento = $this->investimentoDoSaldo($lancamento);
        if ($investimento !== null) {
            $this->Flash->erro('Saldo de investimento se exclui na tela do investimento.');

            return $this->redirect("/pessoal/investimentos/$investimento");
        }
        try {
            (new GravarLancamento(Date::today(), $this->usuarioId()))
                ->excluir($lancamento->id, (int)$this->request->getData('versao'));
            $this->Flash->sucesso('Movimentação excluída.', [
                'params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/restaurar'],
            ]);
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $erro) {
            $this->Flash->erro($erro->getMessage());

            return $this->redirect(self::LISTA . '/' . $lancamento->id);
        }

        return $this->redirect(self::LISTA);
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
     * Só o gasto simples (uma conta, uma categoria) se edita aqui; o resto se exclui e lança de novo.
     */
    private function editavel(Lancamento $lancamento): bool
    {
        return $lancamento->tipo === TipoLancamento::Gasto->value
            && $lancamento->parcelas === 1
            && count($lancamento->linhas) === 2;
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
        foreach ($lancamento->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $dados['categoria_id'] = (string)$linha->categoria_id;
                $dados['valor'] = str_replace(['R$', "\u{a0}", ' '], '', Formatador::formatarMoeda(abs($linha->valor_centavos)));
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
