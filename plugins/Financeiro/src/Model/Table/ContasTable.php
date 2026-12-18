<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Table;

/**
 * Contas de um perfil: bancos, carteira, cartões, pessoas, sócio e patrimônio inicial.
 * As regras e o cadastro chegam na HU-07.
 *
 * @method \Financeiro\Model\Entity\Conta get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class ContasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('contas');
        $this->setEntityClass('Financeiro.Conta');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Perfis', ['className' => 'Financeiro.Perfis', 'foreignKey' => 'perfil_id']);
    }
}
