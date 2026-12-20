<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Table;

/**
 * Reservas de um perfil: dinheiro separado dentro de uma conta. Aparecem na tela Contas
 * bancárias (HU-07); criar chega com a Abertura (HU-14).
 *
 * @method \Financeiro\Model\Entity\Reserva get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class ReservasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('reservas');
        $this->setEntityClass('Financeiro.Reserva');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Contas', ['className' => 'Financeiro.Contas', 'foreignKey' => 'conta_id']);
    }
}
