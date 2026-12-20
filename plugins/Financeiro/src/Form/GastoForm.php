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
 * - descricao: opcional, até 160 caracteres.
 */
class GastoForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const SEM_CATEGORIA = 'Escolha com o que foi para salvar.';

    public const CONTA = 'conta';

    public const CARTAO = 'cartao';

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
            ->addField('descricao', 'string');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');

        $validator
            ->requirePresence('categoria_id', true, self::SEM_CATEGORIA)
            ->notEmptyString('categoria_id', self::SEM_CATEGORIA)
            ->add('categoria_id', 'deGasto', [
                'rule' => fn($id): bool => $this->categoria($id) !== null,
                'message' => self::SEM_CATEGORIA,
                'last' => true,
            ])
            ->add('categoria_id', 'folha', [
                'rule' => fn($id): bool => !$this->temSubcategoria((int)$id),
                'message' => 'Escolha a subcategoria.',
            ]);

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

        return $validator;
    }

    /**
     * Os dados limpos para a Action LancarGasto. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array{valor_centavos: int, categoria_id: int, pagar_com: string, conta_id: int|null, cartao_id: int|null, parcelas: int, data: \Cake\I18n\Date, descricao: string|null}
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
        ];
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

    /**
     * Cartão do perfil aberto com a conta ativa.
     */
    private function cartaoAtivo(mixed $id): bool
    {
        if (!is_numeric($id)) {
            return false;
        }
        $tabela = $this->fetchTable('Financeiro.Cartoes');

        return $tabela->find()->contain(['Contas'])->where([
            $tabela->aliasField('id') => (int)$id,
            'Contas.arquivada_em IS' => null,
        ])->count() === 1;
    }

    /**
     * Categoria de gasto ativa do perfil aberto, com a principal também ativa.
     */
    private function categoria(mixed $id): ?object
    {
        if (!is_numeric($id)) {
            return null;
        }
        $tabela = $this->fetchTable('Financeiro.Categorias');
        $categoria = $tabela->find()->where([
            $tabela->aliasField('id') => (int)$id,
            $tabela->aliasField('grupo') => 'gasto',
            $tabela->aliasField('arquivada_em') . ' IS' => null,
        ])->first();
        if ($categoria === null || $categoria->get('categoria_pai_id') === null) {
            return $categoria;
        }

        return $this->categoria($categoria->get('categoria_pai_id'));
    }

    private function temSubcategoria(int $id): bool
    {
        $tabela = $this->fetchTable('Financeiro.Categorias');

        return $tabela->find()->where([
            $tabela->aliasField('categoria_pai_id') => $id,
            $tabela->aliasField('arquivada_em') . ' IS' => null,
        ])->count() > 0;
    }
}
