<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\I18n\Date;
use Cake\Validation\Validator;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Enum\TipoConta;

/**
 * Valida o formulário Lançar gasto (HU-09), no perfil aberto. Quem grava é a Action LancarGasto.
 *
 * - valor: texto no formato brasileiro ("32,50"), maior que zero;
 * - categoria_id: categoria de gasto ativa; se for principal com subcategorias, pede a subcategoria;
 * - pagar_com: conta (padrão) ou cartão (HU-16);
 * - conta_id: banco ou carteira ativos, quando paga com conta;
 * - cartao_id e parcelas: cartão ativo e de 1 a 48 parcelas, quando paga com cartão;
 * - data: até hoje e a partir de 01/01/2027;
 * - descricao: opcional, até 160 caracteres;
 * - de_quem e parte (HU-36): "meu" (padrão) ou uma pessoa com quem o gasto foi dividido, e a
 *   parte dela, maior que zero e menor que o valor. A parte vira o que ela deve (Arquitetura,
 *   regra 8: compra de 300 em que 100 são da Ana).
 */
class GastoForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const SEM_CATEGORIA = 'Escolha com o que foi para salvar.';

    public const CONTA = 'conta';

    public const CARTAO = 'cartao';

    public const MEU = 'meu';

    private const PARTE = 'Informe a parte dela, menor que o valor.';

    public function __construct(private readonly Date $hoje)
    {
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        return $schema
            ->addField('valor', 'string')
            ->addField('categoria_id', 'integer')
            ->addField('pagar_com', 'string')
            ->addField('conta_id', 'integer')
            ->addField('cartao_id', 'integer')
            ->addField('parcelas', 'integer')
            ->addField('data', 'date')
            ->addField('descricao', 'string')
            ->addField('de_quem', 'string')
            ->addField('parte', 'string');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');

        $this->regraDaCategoriaDeGasto($validator, self::SEM_CATEGORIA);

        $validator
            ->allowEmptyString('pagar_com')
            ->inList('pagar_com', [self::CONTA, self::CARTAO], 'Escolha conta ou cartão.');
        $comConta = fn(array $contexto): bool => !self::noCartao($contexto['data']);
        $comCartao = fn(array $contexto): bool => self::noCartao($contexto['data']);

        $validator
            ->requirePresence('conta_id', $comConta, 'Escolha a conta.')
            ->notEmptyString('conta_id', 'Escolha a conta.', $comConta)
            ->add('conta_id', 'comSaldo', [
                'rule' => fn($id): bool => $this->contaAtiva($id, TipoConta::comSaldo()),
                'message' => 'Escolha a conta.',
                'on' => $comConta,
            ]);

        $validator
            ->requirePresence('cartao_id', $comCartao, 'Escolha o cartão.')
            ->notEmptyString('cartao_id', 'Escolha o cartão.', $comCartao)
            ->add('cartao_id', 'ativo', [
                'rule' => fn($id): bool => $this->cartaoAtivo($id),
                'message' => 'Escolha o cartão.',
                'on' => $comCartao,
            ]);
        $parcelas = 'Escolha de 1 a ' . LancarCompraNoCartao::MAXIMO_DE_PARCELAS . ' parcelas.';
        $validator
            ->requirePresence('parcelas', $comCartao, $parcelas)
            ->notEmptyString('parcelas', $parcelas, $comCartao)
            ->add('parcelas', 'faixa', [
                'rule' => fn($valor): bool => is_numeric($valor) && (string)(int)$valor === (string)$valor
                    && (int)$valor >= 1 && (int)$valor <= LancarCompraNoCartao::MAXIMO_DE_PARCELAS,
                'message' => $parcelas,
                'on' => $comCartao,
            ]);

        $this->regraDaData($validator);
        $this->regraDaDescricao($validator);

        $dividido = fn(array $contexto): bool => self::pessoa($contexto['data']) !== null;
        $validator
            ->allowEmptyString('de_quem')
            ->add('de_quem', 'valido', [
                'rule' => fn($valor): bool => $valor === self::MEU || $this->contaAtiva($valor, [TipoConta::Pessoa]),
                'message' => 'Escolha de quem é.',
            ]);
        $validator
            ->requirePresence('parte', $dividido, self::PARTE)
            ->notEmptyString('parte', self::PARTE, $dividido)
            ->add('parte', 'menorQueOValor', [
                // O CakePHP só passa o contexto a um parâmetro chamado $context.
                'rule' => function ($parte, array $context): bool {
                    $centavos = is_string($parte) ? Dinheiro::deTexto($parte) : null;
                    $valor = Dinheiro::deTexto((string)($context['data']['valor'] ?? '')) ?? 0;

                    return $centavos !== null && $centavos > 0 && $centavos < $valor;
                },
                'message' => self::PARTE,
                'on' => $dividido,
            ]);

        return $validator;
    }

    /**
     * Os dados limpos para a Action LancarGasto. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array{valor_centavos: int, categoria_id: int, pagar_com: string, conta_id: int|null, cartao_id: int|null, parcelas: int, data: \Cake\I18n\Date, descricao: string|null, pessoa_id: int|null, parte_centavos: int}
     */
    public static function limpar(array $dados): array
    {
        $descricao = trim((string)($dados['descricao'] ?? ''));
        $noCartao = self::noCartao($dados);

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)$dados['valor']),
            'categoria_id' => (int)$dados['categoria_id'],
            'pagar_com' => $noCartao ? self::CARTAO : self::CONTA,
            'conta_id' => $noCartao ? null : (int)$dados['conta_id'],
            'cartao_id' => $noCartao ? (int)$dados['cartao_id'] : null,
            'parcelas' => $noCartao ? (int)$dados['parcelas'] : 1,
            'data' => new Date((string)$dados['data']),
            'descricao' => $descricao === '' ? null : $descricao,
            'pessoa_id' => self::pessoa($dados),
            'parte_centavos' => self::pessoa($dados) === null ? 0 : (int)Dinheiro::deTexto((string)$dados['parte']),
        ];
    }

    /**
     * A pessoa com quem o gasto foi dividido. Vazio ou "meu": nenhuma.
     *
     * @param array<string, mixed> $dados
     */
    public static function pessoa(array $dados): ?int
    {
        $deQuem = $dados['de_quem'] ?? self::MEU;

        return is_numeric($deQuem) && (int)$deQuem > 0 ? (int)$deQuem : null;
    }

    /**
     * Se o gasto foi no cartão. Sem o campo, é com conta (Editar da HU-12).
     *
     * @param array<string, mixed> $dados
     */
    public static function noCartao(array $dados): bool
    {
        return ($dados['pagar_com'] ?? self::CONTA) === self::CARTAO;
    }
}
