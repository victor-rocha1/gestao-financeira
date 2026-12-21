<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\ORM\Table;

/**
 * Limites do orçamento de um perfil (HU-27): um por categoria e mês em que passa a valer.
 * Quem grava é a Action DefinirLimite; quem lê é o Service LimitesDoOrcamento.
 *
 * @method \Financeiro\Model\Entity\Orcamento newEmptyEntity()
 */
class OrcamentosTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('orcamentos');
        $this->setEntityClass('Financeiro.Orcamento');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Categorias', ['className' => 'Financeiro.Categorias', 'foreignKey' => 'categoria_id']);
    }
}
