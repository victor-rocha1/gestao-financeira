<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\I18n\Date;
use Cake\Validation\Validator;
use Financeiro\Enum\TipoConta;

/**
 * Pagar uma fatura (HU-18): o valor (até o que falta), a conta que paga, a data e, no
 * pagamento parcial, os juros e a categoria deles. Quem grava é a Action PagarFatura.
 */
class PagarFaturaForm extends Form
{
    use RegrasDoLancamentoTrait;

    public function __construct(private readonly Date $hoje, private readonly int $falta)
    {
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        foreach (['valor', 'juros'] as $campo) {
            $schema->addField($campo, 'string');
        }
        foreach (['conta_id', 'juros_categoria_id'] as $campo) {
            $schema->addField($campo, 'integer');
        }

        return $schema->addField('data', 'date');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');
        $validator->add('valor', 'ateOQueFalta', [
            'rule' => fn($valor): bool => (int)Dinheiro::deTexto((string)$valor) <= $this->falta,
            'message' => 'Maior que o que falta pagar: ' . Formatador::formatarMoeda($this->falta) . '.',
        ]);
        $validator
            ->requirePresence('conta_id', true, 'Escolha a conta que paga a fatura.')
            ->add('conta_id', 'ativa', [
                'rule' => fn($id): bool => $this->contaAtiva($id, TipoConta::comSaldo()),
                'message' => 'Escolha a conta que paga a fatura.',
            ])
            ->notEmptyString('conta_id', 'Escolha a conta que paga a fatura.');
        $this->regraDaData($validator);
        $validator
            ->allowEmptyString('juros')
            ->add('juros', 'formato', [
                'rule' => fn($valor): bool => Dinheiro::deTexto((string)$valor) !== null,
                'message' => 'Informe os juros como no aplicativo do banco, por exemplo 12,50.',
            ]);
        $validator
            ->allowEmptyString('juros_categoria_id', null, fn(array $context): bool => (Dinheiro::deTexto((string)($context['data']['juros'] ?? '')) ?? 0) === 0)
            ->add('juros_categoria_id', 'deGasto', [
                'rule' => fn($id): bool => is_numeric($id) && $this->fetchTable('Financeiro.Categorias')->find()->where([
                    'Categorias.id' => (int)$id,
                    'Categorias.grupo' => 'gasto',
                    'Categorias.arquivada_em IS' => null,
                ])->count() === 1,
                'message' => 'Escolha a categoria dos juros.',
            ]);

        return $validator;
    }

    /**
     * Os dados validados no formato da Action (sem a chave de envio).
     *
     * @param array<string, mixed> $dados
     * @return array{valor_centavos: int, conta_id: int, data: \Cake\I18n\Date, juros_centavos: int, juros_categoria_id: int|null}
     */
    public static function limpar(array $dados): array
    {
        $juros = Dinheiro::deTexto(trim((string)($dados['juros'] ?? ''))) ?? 0;

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)$dados['valor']),
            'conta_id' => (int)$dados['conta_id'],
            'data' => new Date((string)$dados['data']),
            'juros_centavos' => $juros,
            'juros_categoria_id' => $juros > 0 ? (int)$dados['juros_categoria_id'] : null,
        ];
    }
}
