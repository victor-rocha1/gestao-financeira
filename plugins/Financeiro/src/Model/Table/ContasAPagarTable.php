<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Table;

/**
 * Contas a pagar (HU-33 F6, e no Pessoal HU-34): uma por recorrência e mês, ou avulsa. Paga
 * quando tem `lancamento_id`; cancelada, não é cobrada.
 */
class ContasAPagarTable extends Table
{
    /**
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('contas_a_pagar');
        $this->setEntityClass('Financeiro.ContaAPagar');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Recorrencias', ['className' => 'Financeiro.Recorrencias', 'foreignKey' => 'recorrencia_id']);
        $this->belongsTo('Categorias', ['className' => 'Financeiro.Categorias', 'foreignKey' => 'categoria_id']);
        $this->belongsTo('Contas', ['className' => 'Financeiro.Contas', 'foreignKey' => 'conta_id']);
        $this->belongsTo('Lancamentos', ['className' => 'Financeiro.Lancamentos', 'foreignKey' => 'lancamento_id']);
    }
}
