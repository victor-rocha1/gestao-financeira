<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Financeiro\Enum\TipoConta;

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

    /**
     * Nome, valor maior que zero, vencimento e categoria (HU-34 C5).
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('nome', 'create', 'Dê um nome.')
            ->notEmptyString('nome', 'Dê um nome.')
            ->maxLength('nome', 80, 'O nome tem até 80 caracteres.')
            ->requirePresence('valor_centavos', 'create', 'Informe um valor maior que zero.')
            ->notEmptyString('valor_centavos', 'Informe um valor maior que zero.')
            ->greaterThan('valor_centavos', 0, 'Informe um valor maior que zero.')
            ->requirePresence('vence_em', 'create', 'Informe o vencimento.')
            ->notEmptyDate('vence_em', 'Informe o vencimento.')
            ->date('vence_em', ['ymd'], 'Informe o vencimento.')
            ->requirePresence('categoria_id', 'create', 'Escolha a categoria do gasto.')
            ->notEmptyString('categoria_id', 'Escolha a categoria do gasto.')
            ->allowEmptyString('conta_id')
            ->maxLength('descricao', 160, 'A descrição tem até 160 caracteres.')
            ->allowEmptyString('descricao');
    }

    /**
     * A categoria é de gasto e ativa; a conta, quando há, é um banco ou a carteira ativos, ou o
     * cartão, na conta fixa que ele cobra. As duas do perfil aberto (as Tables delas também filtram pelo perfil).
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            fn(EntityInterface $item): bool => $this->Categorias->exists([
                'Categorias.id' => (int)$item->get('categoria_id'),
                'Categorias.grupo' => 'gasto',
                'Categorias.arquivada_em IS' => null,
            ]),
            'categoriaDeGasto',
            ['errorField' => 'categoria_id', 'message' => 'Escolha a categoria do gasto.'],
        );
        $rules->add(
            fn(EntityInterface $item): bool => $item->get('conta_id') === null || $this->Contas->exists([
                'Contas.id' => (int)$item->get('conta_id'),
                'Contas.tipo IN' => [
                    TipoConta::Banco->value,
                    TipoConta::Carteira->value,
                    ...($item->get('recorrencia_id') === null ? [] : [TipoConta::Cartao->value]),
                ],
                'Contas.arquivada_em IS' => null,
            ]),
            'contaAtiva',
            ['errorField' => 'conta_id', 'message' => 'Escolha uma conta ativa.'],
        );

        return $rules;
    }
}
