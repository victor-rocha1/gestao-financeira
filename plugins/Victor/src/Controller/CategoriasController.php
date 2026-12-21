<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Hash;
use Financeiro\Action\CadastrarCategoria;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\Exception\CategoriaComLancamentoException;
use Financeiro\Model\Entity\Categoria;
use Financeiro\Model\Entity\Orcamento;
use Financeiro\Service\LimitesDoOrcamento;
use Financeiro\Service\ListaDeCategorias;

/**
 * Categorias do perfil Pessoal (HU-08): gastos com subcategorias e entradas separadas; renomear,
 * criar subcategoria, arquivar, reativar e apagar. O limite por mês das principais de gasto
 * (HU-27). Quem grava são as Actions CadastrarCategoria e DefinirLimite.
 */
class CategoriasController extends AppController
{
    private const LISTA = '/pessoal/categorias';

    /**
     * @return void
     */
    public function index(): void
    {
        $lista = new ListaDeCategorias();
        $this->set([
            'titulo' => 'Categorias',
            'subtitulo' => 'Cada gasto tem um lugar só',
            'secao' => 'orcamento',
            'voltar' => '/pessoal/orcamento',
            'limites' => (new LimitesDoOrcamento())->doMes(DefinirLimite::primeiroMes(Date::today())),
            'resumo' => $lista->resumo(),
            'lista' => $lista,
        ]);
    }

    /**
     * Página da categoria: renomear e, na principal de gasto, o limite por mês e as subcategorias.
     *
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        $categoria = $this->categoria($id);
        $nome = $categoria->nome;
        if ($this->request->is('post')) {
            $categoria = (new CadastrarCategoria())->renomear((int)$id, (array)$this->request->getData());
            if (!$categoria->hasErrors()) {
                $this->Flash->sucesso('Categoria salva.');

                return $this->redirect(self::LISTA);
            }
        }

        $this->pagina($categoria, $nome, null);

        return null;
    }

    /**
     * O limite por mês (HU-27, só POST). Com erro, volta à página da categoria com o digitado.
     *
     * @param string $id A principal de gasto. Outra: 404.
     * @return \Cake\Http\Response|null
     */
    public function definirLimite(string $id): ?Response
    {
        $dados = (array)$this->request->getData();
        $limite = (new DefinirLimite(Date::today()))->definir((int)$id, $dados);
        if (!$limite->hasErrors()) {
            $this->Flash->sucesso('Limite salvo.');

            return $this->redirect(self::LISTA . '/' . (int)$id);
        }
        $this->Flash->erro('Não foi salvo. Confira o limite.');
        // O digitado volta como valor recusado: com set(), o erro do campo sumiria.
        foreach (['valor', 'a_partir_de'] as $campo) {
            $limite->setInvalidField($campo, is_string($dados[$campo] ?? null) ? $dados[$campo] : '');
        }
        $categoria = $this->categoria($id);
        $this->pagina($categoria, $categoria->nome, $limite);

        return $this->render('editar');
    }

    /**
     * @throws \Cake\Http\Exception\NotFoundException Objetivo, rendimento ou ajuste: não têm página.
     */
    private function categoria(string $id): Categoria
    {
        /** @var \Financeiro\Model\Entity\Categoria $categoria */
        $categoria = $this->fetchTable('Financeiro.Categorias')->get((int)$id);
        if (!in_array($categoria->grupo, ['gasto', 'entrada'], true)) {
            throw new NotFoundException();
        }

        return $categoria;
    }

    /**
     * @param \Financeiro\Model\Entity\Orcamento|null $limite O que voltou com erro. Vazio: o que vale agora.
     */
    private function pagina(Categoria $categoria, string $nome, ?Orcamento $limite): void
    {
        $lista = new ListaDeCategorias();
        $limites = new LimitesDoOrcamento();
        $mes = DefinirLimite::primeiroMes(Date::today());
        if ($limite === null) {
            $atual = $limites->doMes($mes)[$categoria->id] ?? null;
            $limite = $this->fetchTable('Financeiro.Orcamentos')->newEmptyEntity()->patch([
                'valor' => $atual === null ? '' : Formatador::formatarCampo($atual),
                'a_partir_de' => $mes->format('Y-m'),
            ]);
        }
        $pai = $categoria->categoria_pai_id === null ? null : $this->fetchTable('Financeiro.Categorias')->get($categoria->categoria_pai_id);
        $this->set([
            'titulo' => $nome,
            'subtitulo' => $this->tipo($categoria, $pai),
            'secao' => 'orcamento',
            'categoria' => $categoria,
            'aparencia' => $lista->aparencia($categoria),
            'temSubcategorias' => $pai === null && $categoria->grupo === 'gasto' && $categoria->arquivada_em === null,
            'subcategorias' => $pai === null ? $lista->subcategorias($categoria) : [],
            'limite' => $limite,
            'meses' => DefinirLimite::meses(Date::today()),
            'mudancas' => $limites->mudancasDepoisDe($categoria->id, $mes),
        ]);
    }

    /**
     * @param string $id A principal.
     * @return \Cake\Http\Response
     */
    public function criarSubcategoria(string $id): Response
    {
        $sub = (new CadastrarCategoria())->criarSubcategoria((int)$id, (array)$this->request->getData());
        if ($sub->hasErrors()) {
            $this->Flash->erro((string)current(Hash::flatten($sub->getErrors())));
        } else {
            $this->Flash->sucesso('Subcategoria criada.');
        }

        return $this->redirect(self::LISTA . '/' . (int)$id);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        (new CadastrarCategoria())->arquivar((int)$id);
        $this->Flash->sucesso('Categoria arquivada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function reativar(string $id): Response
    {
        (new CadastrarCategoria())->reativar((int)$id);
        $this->Flash->sucesso('Categoria reativada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Apaga a categoria sem lançamento; com lançamento, volta para a página dela com o aviso.
     *
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function apagar(string $id): Response
    {
        try {
            (new CadastrarCategoria())->apagar((int)$id);
        } catch (CategoriaComLancamentoException $erro) {
            $this->Flash->erro($erro->getMessage());

            return $this->redirect(self::LISTA . '/' . (int)$id);
        }
        $this->Flash->sucesso('Categoria apagada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Texto embaixo do título: o que a categoria é.
     */
    private function tipo(Categoria $categoria, ?Categoria $pai): string
    {
        if ($pai !== null) {
            return 'Subcategoria de ' . $pai->nome;
        }

        return $categoria->grupo === 'entrada' ? 'Tipo de entrada' : 'Categoria de gasto';
    }
}
