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
 * Fora do alcance do Behavior, e por isso proibidos no código (EscopoDoPerfilTest):
 * cache de consulta (`->cache()`, `get(cache:)`), que devolve o resultado guardado sem
 * passar pelo filtro, e `updateAll()`, `deleteAll()`, `updateQuery()` e `deleteQuery()`.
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
     * Registro que já existe é conferido no banco, e não só pelo perfil_id da memória.
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $aberto = PerfilAberto::id();
        if ($entity->isNew() && $entity->get('perfil_id') === null) {
            $entity->set('perfil_id', $aberto);

            return;
        }
        if ($entity->has('perfil_id') && (int)$entity->get('perfil_id') !== $aberto) {
            throw new PerfilErradoException('O registro é de outro perfil.');
        }
        if (!$entity->isNew() && !$this->estaNoPerfilAberto($entity)) {
            throw new PerfilErradoException('O registro é de outro perfil.');
        }
    }

    /**
     * Recusa apagar registro de outro perfil, conferindo no banco.
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (!$this->estaNoPerfilAberto($entity)) {
            throw new PerfilErradoException('O registro é de outro perfil.');
        }
    }

    /**
     * Se a linha com a chave do registro existe no perfil aberto (a consulta passa pelo filtro).
     */
    private function estaNoPerfilAberto(EntityInterface $entity): bool
    {
        $chave = [];
        foreach ((array)$this->_table->getPrimaryKey() as $coluna) {
            $chave[$this->_table->aliasField($coluna)] = $entity->get($coluna);
        }

        return $this->_table->exists($chave);
    }
}
