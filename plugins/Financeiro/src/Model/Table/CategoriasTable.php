<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Categorias e subcategorias de um perfil: gastos, entradas, rendimentos, ajuste e objetivos.
 * Quem grava é a Action CadastrarCategoria (HU-08); a validação e as regras ficam aqui.
 *
 * @method \Financeiro\Model\Entity\Categoria get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\Categoria newEmptyEntity()
 */
class CategoriasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('categorias');
        $this->setEntityClass('Financeiro.Categoria');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Pai', ['className' => 'Financeiro.Categorias', 'foreignKey' => 'categoria_pai_id']);
        $this->hasMany('Subcategorias', ['className' => 'Financeiro.Categorias', 'foreignKey' => 'categoria_pai_id']);
    }

    /**
     * Tira os espaços das pontas do nome.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \ArrayObject<string, mixed> $data
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        if (isset($data['nome']) && is_string($data['nome'])) {
            $data['nome'] = trim($data['nome']);
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('nome', 'create', 'Dê um nome para a categoria.')
            ->notEmptyString('nome', 'Dê um nome para a categoria.')
            ->maxLength('nome', 60, 'O nome tem até 60 caracteres.');
    }

    /**
     * Nome único no mesmo grupo e debaixo do mesmo pai (como o índice do banco, que não barra
     * a repetição com o pai vazio). Subcategoria só debaixo de uma principal de gasto ativa.
     *
     * @param \Cake\ORM\RulesChecker $rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['nome', 'grupo', 'categoria_pai_id'], [
            'allowMultipleNulls' => false,
            'message' => 'Já existe uma categoria com esse nome aqui.',
        ]));
        $rules->addCreate(
            fn(EntityInterface $categoria): bool => $categoria->get('categoria_pai_id') === null
                || $this->aceitaSubcategoria($categoria->get('categoria_pai_id')),
            'paiDeGastoAtivo',
            ['errorField' => 'categoria_pai_id', 'message' => 'Subcategoria só dentro de uma categoria de gasto ativa.'],
        );

        return $rules;
    }

    /**
     * Se a categoria é uma principal de gasto, ativa, do perfil aberto.
     */
    public function aceitaSubcategoria(mixed $id): bool
    {
        if (!is_numeric($id)) {
            return false;
        }

        return $this->find()->where([
            $this->aliasField('id') => (int)$id,
            $this->aliasField('categoria_pai_id') . ' IS' => null,
            $this->aliasField('grupo') => 'gasto',
            $this->aliasField('arquivada_em') . ' IS' => null,
        ])->count() === 1;
    }

    /**
     * A categoria principal de um grupo do sistema (ajuste, rendimento) no perfil aberto, criada
     * com o nome dado se o perfil ainda não tiver uma. Chamada só de dentro de uma Action.
     */
    public function principalDoGrupo(string $grupo, string $nome): int
    {
        $existente = $this->find()
            ->where([
                $this->aliasField('grupo') => $grupo,
                $this->aliasField('categoria_pai_id') . ' IS' => null,
            ])
            ->orderBy([$this->aliasField('id') => 'ASC'])
            ->first();

        return $existente === null ? $this->criarPrincipal($grupo, $nome) : (int)$existente->get('id');
    }

    /**
     * A categoria principal com este nome no grupo, criada se o perfil não tiver. A arquivada
     * também serve: o nome é único, então não dá para criar outra. Chamada só de dentro de uma Action.
     */
    public function principalComNome(string $grupo, string $nome): int
    {
        $existente = $this->find()
            ->where([
                $this->aliasField('grupo') => $grupo,
                $this->aliasField('nome') => $nome,
                $this->aliasField('categoria_pai_id') . ' IS' => null,
            ])
            ->first();

        return $existente === null ? $this->criarPrincipal($grupo, $nome) : (int)$existente->get('id');
    }

    private function criarPrincipal(string $grupo, string $nome): int
    {
        $nova = $this->newEntity(['grupo' => $grupo, 'nome' => $nome], ['accessibleFields' => ['*' => true]]);

        return (int)$this->saveOrFail($nova)->get('id');
    }
}
