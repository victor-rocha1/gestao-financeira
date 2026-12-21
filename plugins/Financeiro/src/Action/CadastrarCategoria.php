<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\CategoriaComLancamentoException;
use Financeiro\Model\Entity\Categoria;
use Financeiro\Model\Table\CategoriasTable;

/**
 * Cadastro das categorias do perfil aberto (HU-08): cria subcategoria, renomeia, arquiva,
 * reativa e apaga, cada operação numa transação.
 *
 * A validação é da CategoriasTable: com erro, a categoria volta com os erros e nada é gravado.
 * Grupo, pai, ícone e cor não vêm do formulário: a subcategoria herda o grupo e usa o ícone e
 * a cor da principal.
 */
final class CadastrarCategoria
{
    use LocatorAwareTrait;

    private readonly DateTime $agora;

    /**
     * @param \Cake\I18n\DateTime|null $agora A hora do arquivamento. Vazio: a hora atual.
     */
    public function __construct(?DateTime $agora = null)
    {
        $this->agora = $agora ?? DateTime::now();
    }

    /**
     * Nova subcategoria no fim da lista da principal.
     *
     * @param array<string, mixed> $dados Só o nome é lido.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Principal que não é do perfil aberto.
     */
    public function criarSubcategoria(int $paiId, array $dados): Categoria
    {
        $categorias = $this->categorias();
        $pai = $categorias->get($paiId);
        $sub = $categorias->newEntity($dados, ['fields' => ['nome']]);
        $ultima = $categorias->find()
            ->where(['Categorias.categoria_pai_id' => $pai->id])
            ->select(['maior' => $categorias->find()->func()->max('Categorias.ordem')])
            ->disableHydration()
            ->first();
        $sub->patch([
            'categoria_pai_id' => $pai->id,
            'grupo' => $pai->grupo,
            'ordem' => $ultima === null || $ultima['maior'] === null ? 0 : (int)$ultima['maior'] + 1,
        ]);

        return $this->salvar($sub);
    }

    /**
     * Troca só o nome.
     *
     * @param array<string, mixed> $dados
     */
    public function renomear(int $id, array $dados): Categoria
    {
        $categoria = $this->categorias()->patchEntity($this->categorias()->get($id), $dados, ['fields' => ['nome']]);

        return $this->salvar($categoria);
    }

    /**
     * Tira a categoria dos formulários, mantendo o histórico.
     */
    public function arquivar(int $id): Categoria
    {
        $categoria = $this->categorias()->get($id);
        $categoria->set('arquivada_em', $this->agora);

        return $this->salvar($categoria);
    }

    /**
     * Devolve a categoria arquivada aos formulários.
     */
    public function reativar(int $id): Categoria
    {
        $categoria = $this->categorias()->get($id);
        $categoria->set('arquivada_em', null);

        return $this->salvar($categoria);
    }

    /**
     * Apaga a categoria que nunca foi usada e não tem subcategoria. Senão, só arquiva.
     *
     * @throws \Financeiro\Action\Exception\CategoriaComLancamentoException
     */
    public function apagar(int $id): void
    {
        $categorias = $this->categorias();
        $categoria = $categorias->get($id);
        $categorias->getConnection()->transactional(function () use ($categorias, $categoria): void {
            $linhas = $this->fetchTable('Financeiro.LinhasLancamento');
            // Conta também o lançamento excluído: ele pode voltar.
            if (
                $linhas->exists([$linhas->aliasField('categoria_id') => $categoria->id])
                || $categorias->exists([$categorias->aliasField('categoria_pai_id') => $categoria->id])
            ) {
                throw new CategoriaComLancamentoException(
                    'Esta categoria tem lançamentos ou subcategorias: arquive em vez de apagar.',
                );
            }
            // Os limites do orçamento (HU-27) só existem para ela.
            $orcamentos = $this->fetchTable('Financeiro.Orcamentos');
            foreach ($orcamentos->find()->where([$orcamentos->aliasField('categoria_id') => $categoria->id])->all() as $limite) {
                $orcamentos->deleteOrFail($limite);
            }
            $categorias->deleteOrFail($categoria);
        });
    }

    private function salvar(Categoria $categoria): Categoria
    {
        if ($categoria->hasErrors()) {
            return $categoria;
        }
        $this->categorias()->getConnection()->transactional(fn() => $this->categorias()->save($categoria));

        return $categoria;
    }

    /**
     * @return \Financeiro\Model\Table\CategoriasTable
     */
    private function categorias(): CategoriasTable
    {
        /** @var \Financeiro\Model\Table\CategoriasTable */
        return $this->fetchTable('Financeiro.Categorias');
    }
}
