<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Datas;
use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Model\Entity\ContaAPagar;

/**
 * Conta avulsa (HU-34 C5): uma conta que não se repete, como o IPVA ou uma consulta. Entra em
 * Contas a pagar no mês do vencimento; o "Já paguei" é o da PagarConta. Cancelar a tira da
 * lista e a mantém no banco (`cancelada_em`), e a conta já paga não se cancela.
 */
final class CadastrarContaAvulsa
{
    use LocatorAwareTrait;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @param array<string, mixed> $dados nome, valor (texto, "900,00"), vence_em (AAAA-MM-DD), categoria_id, conta_id, descricao
     * @return \Financeiro\Model\Entity\ContaAPagar Com os erros, se não gravou.
     */
    public function criar(array $dados): ContaAPagar
    {
        $numero = fn(string $campo): ?int => isset($dados[$campo]) && is_numeric($dados[$campo]) ? (int)$dados[$campo] : null;
        $vence = Datas::deTexto($dados['vence_em'] ?? null);
        $contas = $this->fetchTable('Financeiro.ContasAPagar');
        /** @var \Financeiro\Model\Entity\ContaAPagar $conta */
        $conta = $contas->newEntity([
            'nome' => is_string($dados['nome'] ?? null) ? trim($dados['nome']) : '',
            'valor_centavos' => is_string($dados['valor'] ?? null) ? Dinheiro::deTexto($dados['valor']) : null,
            // Data que não existe chega vazia: a validação pede o vencimento.
            'vence_em' => $vence,
            'competencia' => $vence?->firstOfMonth(),
            'categoria_id' => $numero('categoria_id'),
            'conta_id' => $numero('conta_id'),
            'descricao' => is_string($dados['descricao'] ?? null) && trim($dados['descricao']) !== '' ? trim($dados['descricao']) : null,
        ]);
        if (!$conta->hasErrors()) {
            $contas->getConnection()->transactional(fn(): bool => (bool)$contas->save($conta));
        }
        if ($conta->getError('valor_centavos') !== []) {
            $conta->setInvalidField('valor', $dados['valor'] ?? '');
            $conta->setError('valor', $conta->getError('valor_centavos'));
        }

        return $conta;
    }

    /**
     * @throws \Cake\Datasource\Exception\RecordNotFoundException De outro perfil ou inexistente.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException Já paga.
     */
    public function cancelar(int $id): ContaAPagar
    {
        $contas = $this->fetchTable('Financeiro.ContasAPagar');
        /** @var \Financeiro\Model\Entity\ContaAPagar $conta */
        $conta = $contas->find()
            ->contain(['Lancamentos' => fn($consulta) => $consulta->where(['Lancamentos.deleted_at IS' => null])])
            ->where(['ContasAPagar.id' => $id, 'ContasAPagar.recorrencia_id IS' => null])
            ->firstOrFail();
        if ($conta->get('lancamento') !== null) {
            throw new LancamentoRecusadoException('Conta paga não se cancela.');
        }
        if ($conta->get('cancelada_em') === null) {
            $conta->set('cancelada_em', DateTime::now());
            $contas->getConnection()->transactional(fn(): bool => (bool)$contas->saveOrFail($conta, ['checkRules' => false]));
        }

        return $conta;
    }
}
