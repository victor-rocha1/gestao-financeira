<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Table;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\Exception\GravacaoForaDaPortaException;

/**
 * Lançamentos de um perfil. Gravar e apagar só pela Action GravarLancamento (HT-07).
 *
 * @method \Financeiro\Model\Entity\Lancamento get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\Lancamento newEmptyEntity()
 */
class LancamentosTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('lancamentos');
        $this->setEntityClass('Financeiro.Lancamento');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->hasMany('Linhas', [
            'className' => 'Financeiro.LinhasLancamento',
            'foreignKey' => 'lancamento_id',
            'sort' => ['Linhas.id' => 'ASC'],
        ]);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!GravarLancamento::portaAberta()) {
            throw new GravacaoForaDaPortaException('Lançamento só se grava pela Action GravarLancamento.');
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!GravarLancamento::portaAberta()) {
            throw new GravacaoForaDaPortaException('Lançamento só se apaga pela Action GravarLancamento.');
        }
    }
}
