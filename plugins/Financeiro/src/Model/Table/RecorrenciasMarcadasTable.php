<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Table;

/**
 * A marca feita à mão no checklist do mês (HU-31): uma por recorrência e mês.
 */
class RecorrenciasMarcadasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('recorrencias_marcadas');
        $this->setEntityClass('Financeiro.RecorrenciaMarcada');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created_at' => 'new']]]);
        $this->belongsTo('Recorrencias', ['className' => 'Financeiro.Recorrencias', 'foreignKey' => 'recorrencia_id']);
    }
}
