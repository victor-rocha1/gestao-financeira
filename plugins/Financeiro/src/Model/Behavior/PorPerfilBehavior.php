<?php
declare(strict_types=1);

namespace Financeiro\Model\Behavior;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Model\Exception\PerfilErradoException;
use Financeiro\Model\PerfilAberto;

/**
 * Prende a Table ao perfil aberto (Arquitetura: filtro global por perfil_id).
 *
 * - Toda consulta ganha `perfil_id = perfil aberto`. Sem perfil aberto, falha.
 * - Registro novo recebe o perfil aberto. Gravar ou apagar em outro perfil é recusado.
 *
 * `updateAll()` e `deleteAll()` não passam por Behavior: não use nas Tables com perfil.
 * Quem grava são as Actions, registro a registro.
 */
class PorPerfilBehavior extends Behavior
{
    /**
     * Acrescenta o perfil aberto a toda consulta.
     */
    public function beforeFind(EventInterface $event, SelectQuery $query, ArrayObject $options, bool $primary): void
    {
        $query->where([$this->_table->aliasField('perfil_id') => PerfilAberto::id()]);
    }

    /**
     * Dá o perfil aberto ao registro novo e recusa gravar em outro perfil.
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $aberto = PerfilAberto::id();
        if ($entity->isNew() && $entity->get('perfil_id') === null) {
            $entity->set('perfil_id', $aberto);

            return;
        }

        $original = $entity->isNew() ? $aberto : (int)$entity->getOriginal('perfil_id');
        if ((int)$entity->get('perfil_id') !== $aberto || $original !== $aberto) {
            throw new PerfilErradoException('O registro é de outro perfil.');
        }
    }

    /**
     * Recusa apagar registro de outro perfil.
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if ((int)$entity->get('perfil_id') !== PerfilAberto::id()) {
            throw new PerfilErradoException('O registro é de outro perfil.');
        }
    }
}
