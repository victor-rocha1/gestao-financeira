<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\ContaComMovimentacaoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Model\Entity\Conta;
use Financeiro\Model\Table\ContasTable;

/**
 * Cadastro das contas do perfil aberto (HU-07): banco, carteira e pessoa. Cria, edita,
 * arquiva, reativa e apaga, cada operação numa transação.
 *
 * A validação é da ContasTable: com erro, a conta volta com os erros e nada é gravado.
 * O saldo nunca é digitado: vem das movimentações (SaldosDasContas).
 */
final class CadastrarConta
{
    use LocatorAwareTrait;

    /**
     * Campos que o formulário pode mandar. O tipo só na criação.
     */
    private const CAMPOS = ['nome', 'banco', 'guardado_em_conta_id'];

    private readonly DateTime $agora;

    /**
     * @param \Cake\I18n\DateTime|null $agora A hora do arquivamento. Vazio: a hora atual.
     */
    public function __construct(?DateTime $agora = null)
    {
        $this->agora = $agora ?? DateTime::now();
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): Conta
    {
        $conta = $this->contas()->newEntity($dados, ['fields' => [...self::CAMPOS, 'tipo']]);

        return $this->salvar($conta);
    }

    /**
     * Troca nome, banco e onde o dinheiro está guardado. O tipo fica como foi criado.
     *
     * @param array<string, mixed> $dados
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Conta que não é do perfil aberto.
     */
    public function editar(int $id, array $dados): Conta
    {
        $conta = $this->contas()->patchEntity($this->contas()->get($id), $dados, ['fields' => self::CAMPOS]);

        return $this->salvar($conta);
    }

    /**
     * Tira a conta das listas e dos totais, mantendo a história.
     */
    public function arquivar(int $id): Conta
    {
        $conta = $this->contas()->get($id);
        $conta->set('arquivada_em', $this->agora);

        return $this->salvar($conta);
    }

    /**
     * Devolve uma conta arquivada às listas.
     */
    public function reativar(int $id): Conta
    {
        $conta = $this->contas()->get($id);
        $conta->set('arquivada_em', null);

        return $this->salvar($conta);
    }

    /**
     * Apaga a conta que nunca foi usada. Com movimentação, só arquiva.
     *
     * @throws \Financeiro\Action\Exception\ContaComMovimentacaoException
     */
    public function apagar(int $id): void
    {
        $contas = $this->contas();
        $conta = $contas->get($id);
        $contas->getConnection()->transactional(function () use ($contas, $conta): void {
            if ($this->temMovimentacao($conta->id)) {
                throw new ContaComMovimentacaoException('Esta conta tem movimentações: arquive em vez de apagar.');
            }
            $contas->deleteOrFail($conta);
        });
    }

    private function salvar(Conta $conta): Conta
    {
        // O investimento também tem banco (HU-21) e arquiva por aqui.
        if (!in_array($conta->get('tipo'), [TipoConta::Banco->value, TipoConta::Investimento->value], true)) {
            $conta->set('banco', null);
        }
        if ($conta->get('tipo') !== TipoConta::Pessoa->value) {
            $conta->set('guardado_em_conta_id', null);
        }
        if ($conta->hasErrors()) {
            return $conta;
        }
        $this->contas()->getConnection()->transactional(fn() => $this->contas()->save($conta));

        return $conta;
    }

    /**
     * Linhas na conta ou guardadas nela, reservas nela, pessoa que guarda dinheiro nela ou parte
     * dela num investimento (HU-25).
     */
    private function temMovimentacao(int $id): bool
    {
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento');
        $reservas = $this->fetchTable('Financeiro.Reservas');
        $contas = $this->contas();

        return $linhas->exists(['OR' => [
            $linhas->aliasField('conta_id') => $id,
            $linhas->aliasField('guardado_em_conta_id') => $id,
        ]])
            || $reservas->exists([$reservas->aliasField('conta_id') => $id])
            || $contas->exists([$contas->aliasField('guardado_em_conta_id') => $id])
            || $this->fetchTable('Financeiro.Investimentos')->exists(['pessoa_conta_id' => $id]);
    }

    /**
     * @return \Financeiro\Model\Table\ContasTable
     */
    private function contas(): ContasTable
    {
        /** @var \Financeiro\Model\Table\ContasTable */
        return $this->fetchTable('Financeiro.Contas');
    }
}
