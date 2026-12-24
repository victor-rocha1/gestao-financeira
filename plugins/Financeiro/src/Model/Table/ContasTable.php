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
use Financeiro\Enum\Banco;
use Financeiro\Enum\TipoConta;

/**
 * Contas de um perfil: bancos, carteira, cartões, pessoas, sócio e patrimônio inicial.
 * Quem grava é a Action CadastrarConta (HU-07); a validação e as regras ficam aqui.
 *
 * @method \Financeiro\Model\Entity\Conta get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Financeiro\Model\Entity\Conta newEmptyEntity()
 */
class ContasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('contas');
        $this->setEntityClass('Financeiro.Conta');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
        $this->belongsTo('Perfis', ['className' => 'Financeiro.Perfis', 'foreignKey' => 'perfil_id']);
        $this->belongsTo('GuardadoEm', ['className' => 'Financeiro.Contas', 'foreignKey' => 'guardado_em_conta_id']);
    }

    /**
     * Tira os espaços das pontas do nome e trata o campo vazio do formulário como vazio. Sem
     * banco escolhido, vale o que o nome diz ("Cartão do Inter").
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \ArrayObject<string, mixed> $data
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        if (isset($data['nome']) && is_string($data['nome'])) {
            $data['nome'] = trim($data['nome']);
        }
        foreach (['banco', 'guardado_em_conta_id'] as $campo) {
            if (array_key_exists($campo, (array)$data) && $data[$campo] === '') {
                $data[$campo] = null;
            }
        }
        if (array_key_exists('banco', (array)$data) && $data['banco'] === null && is_string($data['nome'] ?? null)) {
            $data['banco'] = Banco::doNome($data['nome'])?->value;
        }
    }

    /**
     * @param \Cake\Validation\Validator $validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $cadastraveis = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::cadastraveis());

        return $validator
            ->requirePresence('nome', 'create', 'Dê um nome para a conta.')
            ->notEmptyString('nome', 'Dê um nome para a conta.')
            ->maxLength('nome', 80, 'O nome tem até 80 caracteres.')
            ->requirePresence('tipo', 'create', 'Escolha banco, carteira ou pessoa.')
            ->inList('tipo', $cadastraveis, 'Escolha banco, carteira ou pessoa.')
            ->allowEmptyString('banco')
            ->inList('banco', array_column(Banco::cases(), 'value'), 'Banco desconhecido.')
            // O cartão do Inter não pode sair com a cara do Bradesco.
            ->add('banco', 'doNome', [
                'rule' => function (mixed $banco, array $context): bool|string {
                    $nome = $context['data']['nome'] ?? null;
                    $dito = is_string($nome) ? Banco::doNome($nome) : null;
                    $escolhido = Banco::tryFrom((string)$banco);

                    return $dito === null || $escolhido === null || $dito === $escolhido
                        ? true
                        : sprintf('O nome diz %s, mas o banco escolhido é %s. Acerte um dos dois.', $dito->rotulo(), $escolhido->rotulo());
                },
            ])
            ->allowEmptyString('guardado_em_conta_id')
            ->naturalNumber('guardado_em_conta_id', 'Escolha onde o dinheiro está guardado.');
    }

    /**
     * A conta do cartão de crédito (HU-15): as mesmas regras, mas o tipo é sempre cartão.
     *
     * @param \Cake\Validation\Validator $validator
     * @return \Cake\Validation\Validator
     */
    public function validationCartao(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator->remove('tipo');

        return $validator
            ->requirePresence('tipo', 'create')
            ->equals('tipo', TipoConta::Cartao->value, 'A conta do cartão é do tipo cartão.')
            ->notEmptyString('nome', 'Dê um nome para o cartão.');
    }

    /**
     * A conta da aplicação (HU-21): as mesmas regras, mas o tipo é sempre investimento.
     *
     * @param \Cake\Validation\Validator $validator
     * @return \Cake\Validation\Validator
     */
    public function validationInvestimento(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator->remove('tipo');

        return $validator
            ->requirePresence('tipo', 'create')
            ->equals('tipo', TipoConta::Investimento->value, 'A conta da aplicação é do tipo investimento.')
            ->notEmptyString('nome', 'Dê um nome para a aplicação.');
    }

    /**
     * A conta do sócio (HU-33): criada pela retirada ou pelo aporte, nunca pela tela de contas.
     *
     * @param \Cake\Validation\Validator $validator
     * @return \Cake\Validation\Validator
     */
    public function validationSocio(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator->remove('tipo');

        return $validator
            ->requirePresence('tipo', 'create')
            ->equals('tipo', TipoConta::Socio->value, 'A conta do sócio é do tipo sócio.');
    }

    /**
     * Nome único no perfil (a consulta passa pelo filtro do perfil aberto) e, na pessoa, onde o
     * dinheiro dela está: um banco ou a carteira ativos do mesmo perfil.
     *
     * @param \Cake\ORM\RulesChecker $rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['nome'], 'Já existe uma conta com esse nome.'));
        $rules->add(
            fn(EntityInterface $conta): bool => $conta->get('tipo') !== TipoConta::Pessoa->value
                || $this->guardaDinheiro($conta->get('guardado_em_conta_id')),
            'guardadoEmContaDoPerfil',
            ['errorField' => 'guardado_em_conta_id', 'message' => 'Escolha em qual banco ou carteira o dinheiro está guardado.'],
        );

        return $rules;
    }

    /**
     * Se a conta existe no perfil aberto, é banco ou carteira e não está arquivada.
     */
    public function guardaDinheiro(mixed $id): bool
    {
        if (!is_numeric($id)) {
            return false;
        }

        return $this->find('comSaldo')->where([$this->aliasField('id') => (int)$id])->count() === 1;
    }

    /**
     * Se a conta existe no perfil aberto, é de uma pessoa e não está arquivada (HU-36: com quem
     * se divide um gasto e quem devolve).
     */
    public function pessoaAtiva(mixed $id): bool
    {
        if (!is_numeric($id)) {
            return false;
        }

        return $this->exists([
            $this->aliasField('id') => (int)$id,
            $this->aliasField('tipo') => TipoConta::Pessoa->value,
            $this->aliasField('arquivada_em') . ' IS' => null,
        ]);
    }

    /**
     * As pessoas ativas, na ordem de cadastro: com quem se divide um gasto (HU-36).
     *
     * @param \Cake\ORM\Query\SelectQuery $query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findPessoas(SelectQuery $query): SelectQuery
    {
        return $query->where([
            $this->aliasField('tipo') => TipoConta::Pessoa->value,
            $this->aliasField('arquivada_em') . ' IS' => null,
        ])->orderBy([$this->aliasField('id') => 'ASC']);
    }

    /**
     * Bancos e carteira ativos: as contas que aparecem na lista e guardam o dinheiro da pessoa.
     *
     * @param \Cake\ORM\Query\SelectQuery $query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findComSaldo(SelectQuery $query): SelectQuery
    {
        return $query->where([
            $this->aliasField('tipo') . ' IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo()),
            $this->aliasField('arquivada_em') . ' IS' => null,
        ]);
    }
}
