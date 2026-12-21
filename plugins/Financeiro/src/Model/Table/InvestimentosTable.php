<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoInvestimento;

/**
 * Aplicações de um perfil (HU-21). Cada uma tem a sua conta do tipo investimento, com o nome e
 * o banco. Quem grava é a Action CadastrarInvestimento; a validação e as regras ficam aqui.
 *
 * @method \Financeiro\Model\Entity\Investimento get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\Investimento newEmptyEntity()
 */
class InvestimentosTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('investimentos');
        $this->setEntityClass('Financeiro.Investimento');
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
        $this->belongsTo('Objetivos', [
            'className' => 'Financeiro.Categorias',
            'foreignKey' => 'objetivo_id',
            'propertyName' => 'objetivo',
        ]);
    }

    /**
     * Campo vazio do formulário é vazio.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \ArrayObject<string, mixed> $data
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        foreach (['objetivo_id', 'vence_em'] as $campo) {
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
        return $validator
            ->requirePresence('tipo', 'create', 'Escolha o tipo da aplicação.')
            ->notEmptyString('tipo', 'Escolha o tipo da aplicação.')
            ->inList('tipo', array_column(TipoInvestimento::cases(), 'value'), 'Escolha o tipo da aplicação.')
            ->requirePresence('resgate', 'create', 'Escolha quando dá para resgatar.')
            ->notEmptyString('resgate', 'Escolha quando dá para resgatar.')
            ->inList('resgate', array_column(ResgateInvestimento::cases(), 'value'), 'Escolha quando dá para resgatar.')
            ->allowEmptyString('objetivo_id')
            ->naturalNumber('objetivo_id', 'Escolha o objetivo.')
            ->allowEmptyDate('vence_em')
            ->date('vence_em', ['ymd'], 'Data inválida.');
    }

    /**
     * O objetivo é uma categoria do grupo objetivo, ativa, do perfil aberto.
     *
     * @param \Cake\ORM\RulesChecker $rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            function (EntityInterface $investimento): bool {
                $objetivo = $investimento->get('objetivo_id');
                if ($objetivo === null || !$investimento->isDirty('objetivo_id')) {
                    return true;
                }

                return $this->Objetivos->find()->where([
                    'Objetivos.id' => (int)$objetivo,
                    'Objetivos.grupo' => 'objetivo',
                    'Objetivos.arquivada_em IS' => null,
                ])->count() === 1;
            },
            'objetivoDoPerfil',
            ['errorField' => 'objetivo_id', 'message' => 'Escolha o objetivo.'],
        );

        return $rules;
    }

    /**
     * Os que não foram excluídos: ativos e arquivados.
     *
     * @param \Cake\ORM\Query\SelectQuery $query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findNaoExcluidos(SelectQuery $query): SelectQuery
    {
        return $query->where([$this->aliasField('excluida_em') . ' IS' => null]);
    }
}
