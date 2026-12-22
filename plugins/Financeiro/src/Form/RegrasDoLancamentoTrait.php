<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Validation\Validator;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoConta;

/**
 * Regras que os formulários de lançamento repetem (HU-09, HU-10 e HU-32): valor no formato brasileiro,
 * data entre 01/01/2027 e hoje, descrição de até 160 caracteres e conta ativa de um tipo.
 * Quem usa declara `$this->hoje`.
 */
trait RegrasDoLancamentoTrait
{
    use LocatorAwareTrait;

    private function regraDoValor(Validator $validator, string $campo, string $mensagem): void
    {
        $validator
            ->requirePresence($campo, true, $mensagem)
            ->notEmptyString($campo, $mensagem)
            ->add($campo, 'maiorQueZero', [
                'rule' => fn($valor): bool => is_string($valor) && (Dinheiro::deTexto($valor) ?? 0) > 0,
                'message' => $mensagem,
                'last' => true,
            ]);
    }

    private function regraDaData(Validator $validator): void
    {
        $validator
            ->requirePresence('data', true, 'Informe a data.')
            ->notEmptyDate('data', 'Informe a data.')
            ->date('data', ['ymd'], 'Informe a data.')
            ->add('data', 'naoFutura', [
                'rule' => fn($data): bool => !(new Date($data))->greaterThan($this->hoje),
                'message' => 'A data não pode ser no futuro.',
                'last' => true,
            ])
            ->add('data', 'depoisDoInicio', [
                'rule' => fn($data): bool => !(new Date($data))->lessThan(new Date(GravarLancamento::INICIO)),
                'message' => 'Antes de 01/01/2027, só pela Abertura.',
            ]);
    }

    private function regraDaDescricao(Validator $validator): void
    {
        $validator
            ->allowEmptyString('descricao')
            ->maxLength('descricao', 160, 'A descrição tem até 160 caracteres.');
    }

    /**
     * Categoria de gasto ativa; se for principal com subcategorias, pede a subcategoria.
     */
    private function regraDaCategoriaDeGasto(Validator $validator, string $mensagem): void
    {
        $validator
            ->requirePresence('categoria_id', true, $mensagem)
            ->notEmptyString('categoria_id', $mensagem)
            ->add('categoria_id', 'deGasto', [
                'rule' => fn($id): bool => $this->categoria($id) !== null,
                'message' => $mensagem,
                'last' => true,
            ])
            ->add('categoria_id', 'folha', [
                'rule' => fn($id): bool => !$this->temSubcategoria((int)$id),
                'message' => 'Escolha a subcategoria.',
            ]);
    }

    /**
     * @param array<\Financeiro\Enum\TipoConta> $tipos
     */
    private function regraDaConta(Validator $validator, string $campo, string $mensagem, array $tipos): void
    {
        $validator
            ->requirePresence($campo, true, $mensagem)
            ->notEmptyString($campo, $mensagem)
            ->add($campo, 'ativa', [
                'rule' => fn($id): bool => $this->contaAtiva($id, $tipos),
                'message' => $mensagem,
                'last' => true,
            ]);
    }

    /**
     * Conta ativa do perfil aberto, de um dos tipos.
     *
     * @param array<\Financeiro\Enum\TipoConta> $tipos
     */
    private function contaAtiva(mixed $id, array $tipos): bool
    {
        if (!is_numeric($id)) {
            return false;
        }
        $tabela = $this->fetchTable('Financeiro.Contas');

        return $tabela->find()->where([
            $tabela->aliasField('id') => (int)$id,
            $tabela->aliasField('tipo') . ' IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, $tipos),
            $tabela->aliasField('arquivada_em') . ' IS' => null,
        ])->count() === 1;
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string)$valor) : '';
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
