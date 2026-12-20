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
 * Linhas dos lançamentos. Gravar e apagar só pela Action GravarLancamento (HT-07).
 *
 * @method \Financeiro\Model\Entity\LinhaLancamento get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\LinhaLancamento newEmptyEntity()
 */
class LinhasLancamentoTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('linhas_lancamento');
        $this->setEntityClass('Financeiro.LinhaLancamento');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Lancamentos', ['className' => 'Financeiro.Lancamentos', 'foreignKey' => 'lancamento_id']);
        $this->belongsTo('Contas', ['className' => 'Financeiro.Contas', 'foreignKey' => 'conta_id']);
        $this->belongsTo('Faturas', ['className' => 'Financeiro.Faturas', 'foreignKey' => 'fatura_id']);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!GravarLancamento::portaAberta()) {
            throw new GravacaoForaDaPortaException('Linha de lançamento só se grava pela Action GravarLancamento.');
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!GravarLancamento::portaAberta()) {
            throw new GravacaoForaDaPortaException('Linha de lançamento só se apaga pela Action GravarLancamento.');
        }
    }
}
