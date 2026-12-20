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
 * Valida o formulário Lançar gasto (HU-09), no perfil aberto. Quem grava é a Action LancarGasto.
 *
 * - valor: texto no formato brasileiro ("32,50"), maior que zero;
 * - categoria_id: categoria de gasto ativa; se for principal com subcategorias, pede a subcategoria;
 * - conta_id: banco ou carteira ativos (MVP 1: sem cartão);
 * - data: até hoje e a partir de 01/01/2027;
 * - descricao: opcional, até 160 caracteres.
 */
class GastoForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const SEM_CATEGORIA = 'Escolha com o que foi para salvar.';

    public function __construct(private readonly Date $hoje)
    {
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        return $schema
            ->addField('valor', 'string')
            ->addField('categoria_id', 'integer')
            ->addField('conta_id', 'integer')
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
            ->requirePresence('conta_id', true, 'Escolha a conta.')
            ->notEmptyString('conta_id', 'Escolha a conta.')
            ->add('conta_id', 'comSaldo', [
                'rule' => fn($id): bool => $this->contaAtiva($id, TipoConta::comSaldo()),
                'message' => 'Escolha a conta.',
            ]);

        $this->regraDaData($validator);
        $this->regraDaDescricao($validator);

        return $validator;
    }

    /**
     * Os dados limpos para a Action LancarGasto. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array{valor_centavos: int, categoria_id: int, conta_id: int, data: \Cake\I18n\Date, descricao: string|null}
     */
    public static function limpar(array $dados): array
    {
        $descricao = trim((string)($dados['descricao'] ?? ''));

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)$dados['valor']),
            'categoria_id' => (int)$dados['categoria_id'],
            'conta_id' => (int)$dados['conta_id'],
            'data' => new Date((string)$dados['data']),
            'descricao' => $descricao === '' ? null : $descricao,
        ];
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
