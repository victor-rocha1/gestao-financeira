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
 * Histórico de alterações de um perfil: antes e depois de cada mudança. Só inclusão, e a dos
 * lançamentos só pela Action GravarLancamento.
 *
 * @method \Financeiro\Model\Entity\HistoricoAlteracao get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\HistoricoAlteracao newEmptyEntity()
 */
class HistoricoAlteracoesTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('historico_alteracoes');
        $this->setEntityClass('Financeiro.HistoricoAlteracao');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->getSchema()->setColumnType('antes', 'json')->setColumnType('depois', 'json');
    }

    /**
     * Só registro novo: o histórico não se altera.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!$entity->isNew()) {
            throw new GravacaoForaDaPortaException('O histórico só recebe inclusão.');
        }
        // O histórico dos lançamentos é escrito pela própria Action, na mesma transação.
        if ($entity->get('entidade') === 'lancamentos' && !GravarLancamento::portaAberta()) {
            throw new GravacaoForaDaPortaException('O histórico de lançamento só vem da Action GravarLancamento.');
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        throw new GravacaoForaDaPortaException('O histórico não se apaga.');
    }
}
