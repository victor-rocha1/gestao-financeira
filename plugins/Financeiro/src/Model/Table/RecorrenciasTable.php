<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;

/**
 * As contas fixas, faturas, aplicações e assinaturas do checklist do mês (HU-31). Os campos
 * dependem do tipo: a conta e a assinatura têm categoria, a fatura tem o cartão e a aplicação,
 * o investimento. O valor e o dia da fatura vêm do cartão (CadastrarRecorrencia).
 */
class RecorrenciasTable extends Table
{
    private const CATEGORIA = 'Escolha a categoria do gasto.';

    /**
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('recorrencias');
        $this->setEntityClass('Financeiro.Recorrencia');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Categorias', ['className' => 'Financeiro.Categorias', 'foreignKey' => 'categoria_id', 'propertyName' => 'categoria']);
        $this->belongsTo('Contas', ['className' => 'Financeiro.Contas', 'foreignKey' => 'conta_id', 'propertyName' => 'conta']);
        $this->belongsTo('Investimentos', ['className' => 'Financeiro.Investimentos', 'foreignKey' => 'investimento_id', 'propertyName' => 'investimento']);
    }

    /**
     * Nome sem espaços nas pontas; select vazio vira nulo.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \ArrayObject<string, mixed> $data
     * @param \ArrayObject<string, mixed> $options
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        if (isset($data['nome']) && is_string($data['nome'])) {
            $data['nome'] = trim($data['nome']);
        }
        foreach (['categoria_id', 'conta_id', 'investimento_id'] as $campo) {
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
        $tipo = fn(array $contexto): ?TipoRecorrencia => TipoRecorrencia::tryFrom((string)($contexto['data']['tipo'] ?? ''));
        $comCategoria = fn(array $contexto): bool => in_array($tipo($contexto), [TipoRecorrencia::ContaFixa, TipoRecorrencia::Assinatura], true);

        return $validator
            ->requirePresence('tipo', 'create', 'Escolha o tipo.')
            ->inList('tipo', array_column(TipoRecorrencia::cases(), 'value'), 'Escolha o tipo.')
            ->requirePresence('nome', 'create', 'Dê um nome.')
            ->notEmptyString('nome', 'Dê um nome.')
            ->maxLength('nome', 80, 'O nome tem até 80 caracteres.')
            ->requirePresence('valor_centavos', 'create', 'Informe um valor maior que zero.')
            ->notEmptyString('valor_centavos', 'Informe um valor maior que zero.')
            ->add('valor_centavos', 'maiorQueZero', [
                // O Validator só passa o contexto para o parâmetro chamado $context.
                'rule' => fn($valor, array $context): bool => $tipo($context) === TipoRecorrencia::Fatura
                    || (is_int($valor) && $valor > 0),
                'message' => 'Informe um valor maior que zero.',
            ])
            ->requirePresence('dia_vencimento', 'create', 'Informe o dia de vencimento.')
            ->notEmptyString('dia_vencimento', 'Informe o dia de vencimento.')
            ->add('dia_vencimento', 'diaDoMes', [
                'rule' => fn($dia): bool => (is_int($dia) || (is_string($dia) && ctype_digit($dia))) && (int)$dia >= 1 && (int)$dia <= 31,
                'message' => 'Informe o dia de vencimento.',
            ])
            ->allowEmptyString('categoria_id', self::CATEGORIA, fn(array $contexto): bool => !$comCategoria($contexto))
            ->allowEmptyString('conta_id', 'Escolha o cartão.', fn(array $contexto): bool => $tipo($contexto) !== TipoRecorrencia::Fatura)
            ->allowEmptyString('investimento_id', 'Escolha o investimento.', fn(array $contexto): bool => $tipo($contexto) !== TipoRecorrencia::Aplicacao);
    }

    /**
     * A categoria é de gasto e ativa (principal ou subcategoria); a conta é do perfil e ativa,
     * e na fatura é um cartão; o investimento é do perfil e ativo.
     *
     * @param \Cake\ORM\RulesChecker $rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            fn(EntityInterface $item): bool => $item->get('categoria_id') === null
                || $this->Categorias->exists([
                    'Categorias.id' => (int)$item->get('categoria_id'),
                    'Categorias.grupo' => 'gasto',
                    'Categorias.arquivada_em IS' => null,
                ]),
            'categoriaDeGasto',
            ['errorField' => 'categoria_id', 'message' => self::CATEGORIA],
        );
        $rules->add(
            function (EntityInterface $item): bool {
                if ($item->get('conta_id') === null) {
                    return true;
                }
                $tipos = $item->get('tipo') === TipoRecorrencia::Fatura->value
                    ? [TipoConta::Cartao->value]
                    : [TipoConta::Banco->value, TipoConta::Carteira->value, TipoConta::Cartao->value];

                return $this->Contas->exists([
                    'Contas.id' => (int)$item->get('conta_id'),
                    'Contas.tipo IN' => $tipos,
                    'Contas.arquivada_em IS' => null,
                ]);
            },
            'contaAtiva',
            ['errorField' => 'conta_id', 'message' => 'Escolha uma conta ou cartão ativo.'],
        );
        $rules->add(
            fn(EntityInterface $item): bool => $item->get('investimento_id') === null
                || $this->Investimentos->find('naoExcluidos')
                    ->innerJoinWith('Contas', fn($contas) => $contas->where(['Contas.arquivada_em IS' => null]))
                    ->where(['Investimentos.id' => (int)$item->get('investimento_id')])
                    ->count() === 1,
            'investimentoAtivo',
            ['errorField' => 'investimento_id', 'message' => 'Escolha um investimento ativo.'],
        );

        return $rules;
    }
}
