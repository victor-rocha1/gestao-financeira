<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Utility\Hash;
use Financeiro\Action\CadastrarCategoria;
use Financeiro\Action\Exception\CategoriaComLancamentoException;
use Financeiro\Model\Entity\Categoria;
use Financeiro\Service\ListaDeCategorias;

/**
 * Categorias do perfil Pessoal (HU-08): gastos com subcategorias e entradas separadas; renomear,
 * criar subcategoria, arquivar, reativar e apagar. Quem grava é a Action CadastrarCategoria.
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
            'resumo' => $lista->resumo(),
            'lista' => $lista,
        ]);
    }

    /**
     * Página da categoria: renomear e, na principal de gasto, as subcategorias.
     *
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        /** @var \Financeiro\Model\Entity\Categoria $categoria */
        $categoria = $this->fetchTable('Financeiro.Categorias')->get((int)$id);
        // Objetivos, rendimentos e ajuste não aparecem no MVP 1.
        if (!in_array($categoria->grupo, ['gasto', 'entrada'], true)) {
            throw new NotFoundException();
        }
        $nome = $categoria->nome;
        if ($this->request->is('post')) {
            $categoria = (new CadastrarCategoria())->renomear((int)$id, (array)$this->request->getData());
            if (!$categoria->hasErrors()) {
                $this->Flash->sucesso('Categoria salva.');

                return $this->redirect(self::LISTA);
            }
        }

        $lista = new ListaDeCategorias();
        $pai = $categoria->categoria_pai_id === null ? null : $this->fetchTable('Financeiro.Categorias')->get($categoria->categoria_pai_id);
        $this->set([
            'titulo' => $nome,
            'subtitulo' => $this->tipo($categoria, $pai),
            'secao' => 'orcamento',
            'categoria' => $categoria,
            'aparencia' => $lista->aparencia($categoria),
            'temSubcategorias' => $pai === null && $categoria->grupo === 'gasto' && $categoria->arquivada_em === null,
            'subcategorias' => $pai === null ? $lista->subcategorias($categoria) : [],
        ]);

        return null;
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
