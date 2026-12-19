<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Table;

/**
 * Faturas dos cartões de um perfil. As regras chegam com os cartões (MVP 2).
 *
 * @method \Financeiro\Model\Entity\Fatura get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class FaturasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('faturas');
        $this->setEntityClass('Financeiro.Fatura');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
    }
}
