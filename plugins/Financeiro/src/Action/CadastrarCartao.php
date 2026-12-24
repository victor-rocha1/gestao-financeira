<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoConta;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Model\Table\CartoesTable;

/**
 * Cadastro dos cartões de crédito do perfil aberto (HU-15). A conta do tipo cartão (nome e
 * banco) e a linha de cartoes (limite, dias e conta que paga) são gravadas juntas, numa
 * transação. Arquivar e reativar mexem na conta, como em Contas bancárias.
 *
 * A validação é da CartoesTable e da ContasTable (conjunto "cartao"): com erro, o cartão volta
 * com os erros e nada é gravado. O limite chega como texto ("1.500,00") e vira centavos aqui.
 * Os campos digitados voltam no cartão (nome, banco e limite), com os erros, para o formulário.
 */
final class CadastrarCartao
{
    use LocatorAwareTrait;

    private const CAMPOS = ['limite_centavos', 'meta_fatura_centavos', 'dia_fechamento', 'dia_vencimento', 'conta_pagamento_id', 'conta'];

    /**
     * @param array<string, mixed> $dados Os campos do formulário.
     */
    public function criar(array $dados): Cartao
    {
        $cartao = $this->cartoes()->newEntity($this->preparar($dados, true), $this->opcoes(true));

        return $this->salvar($cartao, $dados);
    }

    /**
     * Troca nome, banco, limite, dias e conta que paga. O tipo da conta não muda.
     *
     * @param array<string, mixed> $dados
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Cartão que não é do perfil aberto.
     */
    public function editar(int $id, array $dados): Cartao
    {
        $cartao = $this->cartoes()->patchEntity($this->buscar($id), $this->preparar($dados, false), $this->opcoes(false));

        return $this->salvar($cartao, $dados);
    }

    /**
     * Só a meta da fatura (nas telas, o teto dela), pelo Definir tetos do Orçamento. A conta que
     * paga não muda, então as regras dela não se conferem.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Cartão que não é do perfil aberto.
     */
    public function definirMeta(int $id, mixed $valor): Cartao
    {
        $cartao = $this->cartoes()->patchEntity($this->buscar($id), $this->meta(['meta' => $valor]), ['fields' => ['meta_fatura_centavos']]);
        if ($cartao->hasErrors()) {
            return $cartao->setError('meta', $cartao->getError('meta_fatura_centavos'));
        }
        $this->cartoes()->saveOrFail($cartao, ['checkRules' => false]);

        return $cartao;
    }

    /**
     * Tira o cartão das listas, mantendo a história.
     */
    public function arquivar(int $id): void
    {
        (new CadastrarConta())->arquivar($this->buscar($id)->conta_id);
    }

    /**
     * Devolve um cartão arquivado às listas.
     */
    public function reativar(int $id): void
    {
        (new CadastrarConta())->reativar($this->buscar($id)->conta_id);
    }

    /**
     * O cartão do perfil aberto, com a conta.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function buscar(int $id): Cartao
    {
        return $this->cartoes()->get($id, contain: ['Contas']);
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function preparar(array $dados, bool $novo): array
    {
        $conta = ['nome' => $dados['nome'] ?? '', 'banco' => $dados['banco'] ?? null];
        if ($novo) {
            $conta['tipo'] = TipoConta::Cartao->value;
        }
        $limite = $dados['limite'] ?? '';

        return [
            'conta' => $conta,
            'limite_centavos' => is_string($limite) ? Dinheiro::deTexto($limite) : null,
        ] + $this->meta($dados) + [
            'dia_fechamento' => $dados['dia_fechamento'] ?? null,
            'dia_vencimento' => $dados['dia_vencimento'] ?? null,
            'conta_pagamento_id' => $dados['conta_pagamento_id'] ?? null,
        ];
    }

    /**
     * A meta da fatura (HU-27): vazio fica sem meta; sem o campo (Abertura), não muda. Texto que
     * não é valor vira zero, que a validação recusa.
     *
     * @param array<string, mixed> $dados
     * @return array{meta_fatura_centavos?: int|null}
     */
    private function meta(array $dados): array
    {
        if (!array_key_exists('meta', $dados)) {
            return [];
        }
        $meta = is_string($dados['meta']) ? trim($dados['meta']) : '-';

        return ['meta_fatura_centavos' => $meta === '' ? null : (Dinheiro::deTexto($meta) ?? 0)];
    }

    /**
     * @return array<string, mixed>
     */
    private function opcoes(bool $novo): array
    {
        return [
            'fields' => self::CAMPOS,
            'associated' => ['Contas' => [
                'validate' => 'cartao',
                'fields' => $novo ? ['nome', 'banco', 'tipo'] : ['nome', 'banco'],
            ]],
        ];
    }

    /**
     * Grava a conta e o cartão juntos. O limite digitado volta ao formulário, e o erro dele
     * aparece no campo "limite".
     *
     * @param array<string, mixed> $dados
     */
    private function salvar(Cartao $cartao, array $dados): Cartao
    {
        foreach (['nome', 'banco', 'limite', 'meta'] as $campo) {
            $cartao->set($campo, is_string($dados[$campo] ?? null) ? $dados[$campo] : '');
        }
        if (!$cartao->hasErrors()) {
            $this->cartoes()->getConnection()->transactional(fn() => $this->cartoes()->save($cartao));
        }
        $erros = ['limite' => $cartao->getError('limite_centavos'), 'meta' => $cartao->getError('meta_fatura_centavos')];
        foreach (['nome', 'banco'] as $campo) {
            $erros[$campo] = $cartao->conta?->getError($campo) ?? [];
        }
        foreach (array_filter($erros) as $campo => $mensagens) {
            $cartao->setError($campo, $mensagens);
        }

        return $cartao;
    }

    private function cartoes(): CartoesTable
    {
        /** @var \Financeiro\Model\Table\CartoesTable */
        return $this->fetchTable('Financeiro.Cartoes');
    }
}
