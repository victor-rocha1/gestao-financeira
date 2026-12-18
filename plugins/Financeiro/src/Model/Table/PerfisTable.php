<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;

/**
 * Perfis de cada usuário (pessoal e vr). Não usa o PorPerfil: é por ela que o
 * middleware descobre qual perfil abrir.
 *
 * @method \Financeiro\Model\Entity\Perfil get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class PerfisTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('perfis');
        $this->setEntityClass('Financeiro.Perfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->hasMany('Contas', ['className' => 'Financeiro.Contas', 'foreignKey' => 'perfil_id']);
    }

    /**
     * O perfil de um usuário pelo código do endereço.
     */
    public function findDoUsuario(SelectQuery $query, int $usuario, string $codigo): SelectQuery
    {
        return $query->where([$this->aliasField('user_id') => $usuario, $this->aliasField('codigo') => $codigo]);
    }
}
