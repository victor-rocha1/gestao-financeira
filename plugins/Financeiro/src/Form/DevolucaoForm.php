<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\I18n\Date;
use Cake\Validation\Validator;
use Financeiro\Enum\TipoConta;

/**
 * Valida o "Recebi de volta" de um gasto (HU-36). Quem grava é a Action ReceberDeVolta.
 *
 * - quem: "loja" (estorno ou reembolso do gasto) ou a pessoa com quem ele foi dividido;
 * - valor, data e descrição, com as regras do Lançar;
 * - onde: a conta em que o dinheiro entrou ou, numa compra no cartão, "cartao".
 */
class DevolucaoForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const LOJA = 'loja';

    public const NO_CARTAO = 'cartao';

    /**
     * @param int|null $pessoa A pessoa com quem o gasto foi dividido.
     * @param bool $noCartao Se é uma compra no cartão (o estorno pode cair na fatura).
     */
    public function __construct(private readonly Date $hoje, private readonly ?int $pessoa, private readonly bool $noCartao)
    {
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        foreach (['quem', 'valor', 'onde', 'descricao', 'chave_envio'] as $campo) {
            $schema->addField($campo, 'string');
        }

        return $schema->addField('data', 'date');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');
        $this->regraDaData($validator);
        $this->regraDaDescricao($validator);
        $validator
            ->requirePresence('quem', true, 'Escolha quem devolveu.')
            ->add('quem', 'valido', [
                'rule' => fn($quem): bool => $quem === self::LOJA || ($this->pessoa !== null && (string)$quem === (string)$this->pessoa),
                'message' => 'Escolha quem devolveu.',
            ]);
        $validator
            ->requirePresence('onde', true, 'Escolha onde o dinheiro entrou.')
            ->notEmptyString('onde', 'Escolha onde o dinheiro entrou.')
            ->add('onde', 'valido', [
                'rule' => fn($onde, array $context): bool => $onde === self::NO_CARTAO
                    ? $this->noCartao && ($context['data']['quem'] ?? null) === self::LOJA
                    : $this->contaAtiva($onde, TipoConta::comSaldo()),
                'message' => 'Escolha onde o dinheiro entrou.',
            ]);

        return $validator;
    }

    /**
     * Os dados limpos para a Action ReceberDeVolta, sem a chave. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array{valor_centavos: int, data: \Cake\I18n\Date, descricao: string|null, pessoa_id: int|null, conta_id: int|null}
     */
    public static function limpar(array $dados): array
    {
        $descricao = trim((string)($dados['descricao'] ?? ''));

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)$dados['valor']),
            'data' => new Date((string)$dados['data']),
            'descricao' => $descricao === '' ? null : $descricao,
            'pessoa_id' => $dados['quem'] === self::LOJA ? null : (int)$dados['quem'],
            'conta_id' => $dados['onde'] === self::NO_CARTAO ? null : (int)$dados['onde'],
        ];
    }
}
