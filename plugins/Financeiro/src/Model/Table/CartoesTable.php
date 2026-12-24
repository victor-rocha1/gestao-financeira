<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Cartões de crédito de um perfil (HU-15). Cada um tem a sua conta do tipo cartão, com o nome
 * e o banco. Quem grava é a Action CadastrarCartao; a validação e as regras ficam aqui.
 *
 * @method \Financeiro\Model\Entity\Cartao get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\Cartao newEmptyEntity()
 */
class CartoesTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('cartoes');
        $this->setEntityClass('Financeiro.Cartao');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Contas', [
            'className' => 'Financeiro.Contas',
            'foreignKey' => 'conta_id',
            'propertyName' => 'conta',
        ]);
        $this->belongsTo('ContaPagamento', [
            'className' => 'Financeiro.Contas',
            'foreignKey' => 'conta_pagamento_id',
            'propertyName' => 'conta_pagamento',
        ]);
        $this->hasMany('Faturas', ['className' => 'Financeiro.Faturas', 'foreignKey' => 'cartao_id']);
    }

    /**
     * Campo vazio do formulário é vazio.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \ArrayObject<string, mixed> $data
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        foreach (['conta_pagamento_id', 'dia_fechamento', 'dia_vencimento'] as $campo) {
            if (array_key_exists($campo, (array)$data) && $data[$campo] === '') {
                $data[$campo] = null;
            }
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('limite_centavos', 'create', 'Informe o limite.')
            ->notEmptyString('limite_centavos', 'Informe o limite.')
            ->greaterThan('limite_centavos', 0, 'Informe o limite.')
            ->allowEmptyString('meta_fatura_centavos')
            ->greaterThan('meta_fatura_centavos', 0, 'Informe um valor maior que zero ou deixe vazio para ficar sem teto.');
        foreach (['dia_fechamento' => 'fecha', 'dia_vencimento' => 'vence'] as $campo => $verbo) {
            $mensagem = "Escolha o dia em que $verbo, de 1 a 31.";
            $validator
                ->requirePresence($campo, 'create', $mensagem)
                ->notEmptyString($campo, $mensagem)
                ->range($campo, [1, 31], $mensagem);
        }

        return $validator
            ->requirePresence('conta_pagamento_id', 'create', 'Escolha a conta que paga a fatura.')
            ->notEmptyString('conta_pagamento_id', 'Escolha a conta que paga a fatura.');
    }

    /**
     * A fatura é paga por um banco ou pela carteira ativos do perfil aberto.
     *
     * @param \Cake\ORM\RulesChecker $rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            fn(EntityInterface $cartao): bool => $this->Contas->guardaDinheiro($cartao->get('conta_pagamento_id')),
            'contaPagamentoDoPerfil',
            ['errorField' => 'conta_pagamento_id', 'message' => 'Escolha a conta que paga a fatura.'],
        );

        return $rules;
    }
}
