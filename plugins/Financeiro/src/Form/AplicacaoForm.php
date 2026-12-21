<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\I18n\Date;
use Cake\Validation\Validator;
use Financeiro\Enum\TipoConta;
use InvalidArgumentException;

/**
 * Valida Aplicar e Resgatar (HU-24), uma aba por vez: valor, conta (banco ou carteira),
 * aplicação ativa, data, descrição e, no resgate, o imposto retido (opcional). O saldo da
 * aplicação e a data do último saldo informado quem confere é a Action AplicarOuResgatar.
 */
class AplicacaoForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const APLICAR = 'aplicar';

    public const RESGATAR = 'resgatar';

    public const ABAS = [self::APLICAR, self::RESGATAR];

    private const APLICACAO = 'Escolha a aplicação.';

    public function __construct(private readonly Date $hoje, private readonly string $aba)
    {
        if (!in_array($aba, self::ABAS, true)) {
            throw new InvalidArgumentException("Aba desconhecida: $aba");
        }
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        foreach (['valor', 'imposto', 'descricao'] as $campo) {
            $schema->addField($campo, 'string');
        }
        foreach (['conta_id', 'investimento_id'] as $campo) {
            $schema->addField($campo, 'integer');
        }

        return $schema->addField('data', 'date');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');
        $this->regraDaConta($validator, 'conta_id', 'Escolha a conta.', TipoConta::comSaldo());
        $this->regraDaData($validator);
        $this->regraDaDescricao($validator);
        $validator
            ->requirePresence('investimento_id', true, self::APLICACAO)
            ->notEmptyString('investimento_id', self::APLICACAO)
            ->add('investimento_id', 'ativa', [
                'rule' => fn($id): bool => $this->aplicacaoAtiva($id),
                'message' => self::APLICACAO,
            ]);

        if ($this->aba === self::RESGATAR) {
            $validator
                ->allowEmptyString('imposto')
                ->add('imposto', 'formato', [
                    'rule' => fn($valor): bool => is_string($valor) && Dinheiro::deTexto($valor) !== null,
                    'message' => 'Informe o imposto só com números, como 12,34.',
                    'last' => true,
                ])
                ->add('imposto', 'menorQueOValor', [
                    'rule' => function ($valor, array $context): bool {
                        $resgate = Dinheiro::deTexto($this->texto($context['data']['valor'] ?? ''));

                        // Sem valor válido, o erro é do valor.
                        return $resgate === null || $resgate === 0 || Dinheiro::deTexto($valor) < $resgate;
                    },
                    'message' => 'O imposto precisa ser menor que o valor do resgate.',
                ]);
        }

        return $validator;
    }

    /**
     * Os dados limpos para a Action AplicarOuResgatar. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array{valor_centavos: int, imposto_centavos: int, data: \Cake\I18n\Date, descricao: string|null, conta_id: int, investimento_id: int}
     */
    public static function limpar(array $dados): array
    {
        $descricao = trim((string)($dados['descricao'] ?? ''));

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)$dados['valor']),
            'imposto_centavos' => (int)Dinheiro::deTexto((string)($dados['imposto'] ?? '')),
            'data' => new Date($dados['data']),
            'descricao' => $descricao === '' ? null : $descricao,
            'conta_id' => (int)$dados['conta_id'],
            'investimento_id' => (int)$dados['investimento_id'],
        ];
    }

    private function aplicacaoAtiva(mixed $id): bool
    {
        if (!is_numeric($id)) {
            return false;
        }

        return $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->innerJoinWith('Contas')
            ->where(['Investimentos.id' => (int)$id, 'Contas.arquivada_em IS' => null])
            ->count() === 1;
    }
}
