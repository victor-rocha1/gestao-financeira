<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\I18n\Date;
use Cake\Validation\Validator;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;

/**
 * Compra parcelada de antes de 2027, no passo 4 da Abertura (HU-32). Quem grava é a
 * GravarAbertura::parcelada().
 *
 * - cartao_id: cartão ativo do perfil;
 * - descricao: obrigatória (é o nome da compra na lista), até 160 caracteres;
 * - categoria_id: categoria de gasto ativa, como no Lançar;
 * - data: a da compra, até 31/12/2026;
 * - valor_parcela: maior que zero;
 * - total: de 2 a 48 parcelas; faltam: de 1 ao total;
 * - substitui: no Corrigir, a compra que esta troca.
 */
class CompraDaAberturaForm extends Form
{
    use RegrasDoLancamentoTrait;

    protected function _buildSchema(Schema $schema): Schema
    {
        return $schema
            ->addField('cartao_id', 'integer')
            ->addField('descricao', 'string')
            ->addField('categoria_id', 'integer')
            ->addField('data', 'date')
            ->addField('valor_parcela', 'string')
            ->addField('total', 'integer')
            ->addField('faltam', 'integer')
            ->addField('substitui', 'integer');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('cartao_id', true, 'Escolha o cartão.')
            ->notEmptyString('cartao_id', 'Escolha o cartão.')
            ->add('cartao_id', 'ativo', [
                'rule' => fn($id): bool => $this->cartaoAtivo($id),
                'message' => 'Escolha o cartão.',
            ]);
        $validator
            ->requirePresence('descricao', true, 'Informe o que foi comprado.')
            ->notEmptyString('descricao', 'Informe o que foi comprado.')
            ->maxLength('descricao', 160, 'A descrição tem até 160 caracteres.');
        $this->regraDaCategoriaDeGasto($validator, 'Escolha a categoria.');
        $validator
            ->requirePresence('data', true, 'Informe a data da compra.')
            ->notEmptyDate('data', 'Informe a data da compra.')
            ->add('data', 'date', ['rule' => ['date', ['ymd']], 'message' => 'Informe a data da compra.', 'last' => true])
            ->add('data', 'antesDoInicio', [
                'rule' => fn($data): bool => (new Date($data))->lessThan(new Date(GravarLancamento::INICIO)),
                'message' => 'A compra é de antes de 01/01/2027.',
            ]);
        $this->regraDoValor($validator, 'valor_parcela', 'Informe o valor da parcela.');
        $total = 'De 2 a ' . LancarCompraNoCartao::MAXIMO_DE_PARCELAS . ' parcelas.';
        $validator
            ->requirePresence('total', true, $total)
            ->notEmptyString('total', $total)
            ->add('total', 'faixa', [
                'rule' => fn($valor): bool => self::inteiro($valor) !== null
                    && self::inteiro($valor) >= 2 && self::inteiro($valor) <= LancarCompraNoCartao::MAXIMO_DE_PARCELAS,
                'message' => $total,
            ]);
        $validator
            ->requirePresence('faltam', true, 'Informe quantas parcelas faltam.')
            ->notEmptyString('faltam', 'Informe quantas parcelas faltam.')
            ->add('faltam', 'faixa', [
                'rule' => fn($valor): bool => self::inteiro($valor) !== null && self::inteiro($valor) >= 1,
                'message' => 'Informe quantas parcelas faltam.',
                'last' => true,
            ])
            ->add('faltam', 'ateOTotal', [
                'rule' => fn($valor, array $context): bool => self::inteiro($context['data']['total'] ?? null) === null
                    || self::inteiro($valor) <= self::inteiro($context['data']['total']),
                'message' => 'Faltam mais parcelas do que o total.',
            ]);

        return $validator;
    }

    /**
     * Os dados limpos para a GravarAbertura::parcelada(). Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array{chave_envio: mixed, cartao_id: int, descricao: string, categoria_id: int, data: \Cake\I18n\Date, valor_parcela: int, total: int, faltam: int, substitui: int|null}
     */
    public static function limpar(array $dados): array
    {
        return [
            'chave_envio' => $dados['chave_envio'] ?? null,
            'cartao_id' => (int)$dados['cartao_id'],
            'descricao' => trim((string)$dados['descricao']),
            'categoria_id' => (int)$dados['categoria_id'],
            'data' => new Date((string)$dados['data']),
            'valor_parcela' => (int)Dinheiro::deTexto((string)$dados['valor_parcela']),
            'total' => (int)$dados['total'],
            'faltam' => (int)$dados['faltam'],
            'substitui' => self::inteiro($dados['substitui'] ?? null),
        ];
    }

    private static function inteiro(mixed $valor): ?int
    {
        return is_numeric($valor) && (string)(int)$valor === trim((string)$valor) ? (int)$valor : null;
    }
}
