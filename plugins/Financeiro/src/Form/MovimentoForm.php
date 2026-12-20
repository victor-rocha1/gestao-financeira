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
use Financeiro\Service\SaldosDasContas;
use InvalidArgumentException;

/**
 * Valida o Movimentar conta (HU-10), uma aba por vez. Quem grava é a Action MovimentarConta.
 *
 * - transferir: valor, origem_id e destino_id (banco ou carteira, diferentes), data, descrição;
 * - entrada: valor, conta_id, de_quem ("meu" ou uma pessoa) e, se for seu, categoria_id de entrada;
 * - retirada: valor, conta_id, destino_id (carteira ou pessoa), de_quem; até o disponível;
 * - ajustar: conta_id, saldo (o do aplicativo do banco, diferente do sistema), motivo, descrição.
 */
class MovimentoForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const ABAS = ['transferir', 'entrada', 'retirada', 'ajustar'];

    public const MOTIVOS = ['Rendimento da conta', 'Tarifa do banco', 'Lançamento esquecido', 'Outro motivo'];

    public const MEU = 'meu';

    private const DE_QUEM = 'Escolha de quem é o dinheiro.';

    public function __construct(private readonly Date $hoje, private readonly string $aba)
    {
        if (!in_array($aba, self::ABAS, true)) {
            throw new InvalidArgumentException("Aba desconhecida: $aba");
        }
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        foreach (['valor', 'saldo', 'de_quem', 'motivo', 'descricao'] as $campo) {
            $schema->addField($campo, 'string');
        }
        foreach (['origem_id', 'destino_id', 'conta_id', 'categoria_id'] as $campo) {
            $schema->addField($campo, 'integer');
        }

        return $schema->addField('data', 'date');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDaDescricao($validator);
        $comSaldo = TipoConta::comSaldo();

        if ($this->aba === 'ajustar') {
            $this->regraDaConta($validator, 'conta_id', 'Escolha a conta.', $comSaldo);
            $validator
                ->requirePresence('saldo', true, 'Informe o saldo do aplicativo do banco.')
                ->notEmptyString('saldo', 'Informe o saldo do aplicativo do banco.')
                ->add('saldo', 'formato', [
                    'rule' => fn($valor): bool => is_string($valor) && Dinheiro::deTexto($valor) !== null,
                    'message' => 'Informe o saldo do aplicativo do banco.',
                    'last' => true,
                ])
                ->add('saldo', 'diferente', [
                    'rule' => fn($valor, array $context): bool => !$this->contaAtiva($context['data']['conta_id'] ?? null, $comSaldo)
                        || Dinheiro::deTexto($valor) !== (new SaldosDasContas())->saldoDe((int)$context['data']['conta_id']),
                    'message' => 'O saldo já está igual ao do banco.',
                ]);
            $validator
                ->requirePresence('motivo', true, 'Escolha o motivo da diferença.')
                ->add('motivo', 'daLista', [
                    'rule' => fn($motivo): bool => in_array($motivo, self::MOTIVOS, true),
                    'message' => 'Escolha o motivo da diferença.',
                ]);

            return $validator;
        }

        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');
        $this->regraDaData($validator);

        if ($this->aba === 'transferir') {
            $this->regraDaConta($validator, 'origem_id', 'Escolha a conta.', $comSaldo);
            $this->regraDaConta($validator, 'destino_id', 'Escolha a conta de destino.', $comSaldo);
            $validator->add('destino_id', 'outra', [
                'rule' => fn($destino, array $context): bool => (string)$destino !== (string)($context['data']['origem_id'] ?? ''),
                'message' => 'Escolha uma conta diferente da de origem.',
            ]);

            return $validator;
        }

        $this->regraDaConta($validator, 'conta_id', 'Escolha a conta.', $comSaldo);
        $validator
            ->requirePresence('de_quem', true, self::DE_QUEM)
            ->notEmptyString('de_quem', self::DE_QUEM)
            ->add('de_quem', 'valido', [
                'rule' => fn($valor): bool => $valor === self::MEU || $this->contaAtiva($valor, [TipoConta::Pessoa]),
                'message' => self::DE_QUEM,
                'last' => true,
            ]);

        if ($this->aba === 'entrada') {
            $validator->add('categoria_id', 'deEntrada', [
                'rule' => fn($id, array $context): bool => $this->categoriaDeEntrada($id),
                'message' => 'Escolha o que entrou.',
                'on' => fn(array $context): bool => ($context['data']['de_quem'] ?? null) === self::MEU,
            ]);
            $validator
                ->allowEmptyString('categoria_id', 'Escolha o que entrou.', fn(array $context): bool => ($context['data']['de_quem'] ?? null) !== self::MEU);

            return $validator;
        }

        // Retirada.
        $this->regraDaConta($validator, 'destino_id', 'Escolha para onde foi.', [TipoConta::Carteira, TipoConta::Pessoa]);
        $validator->add('de_quem', 'daPessoaDestino', [
            'rule' => function ($deQuem, array $context): bool|string {
                $destino = $context['data']['destino_id'] ?? null;
                if (!$this->contaAtiva($destino, [TipoConta::Pessoa]) || (string)$deQuem === (string)$destino) {
                    return true;
                }

                return sprintf(
                    'O que vai para %s sai da parte dela. Dinheiro seu dado a ela é um gasto: lance pelo botão Lançar.',
                    $this->fetchTable('Financeiro.Contas')->get((int)$destino)->nome,
                );
            },
        ]);
        $validator->add('valor', 'disponivel', [
            'rule' => function ($valor, array $context): bool|string {
                $dados = $context['data'];
                $deQuem = $dados['de_quem'] ?? null;
                if (!$this->contaAtiva($dados['conta_id'] ?? null, TipoConta::comSaldo()) || ($deQuem !== self::MEU && !is_numeric($deQuem))) {
                    return true;
                }
                $pessoa = $deQuem === self::MEU ? null : (int)$deQuem;
                $disponivel = (new SaldosDasContas())->disponivel((int)$dados['conta_id'], $pessoa);
                if ((int)Dinheiro::deTexto((string)$valor) <= $disponivel) {
                    return true;
                }

                return sprintf(
                    'Maior que o disponível: %s %s nesta conta.',
                    Formatador::formatarMoeda(max(0, $disponivel)),
                    $pessoa === null ? 'seu' : 'dela',
                );
            },
        ]);

        return $validator;
    }

    /**
     * Os dados limpos para a Action MovimentarConta. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    public static function limpar(array $dados): array
    {
        $inteiro = fn(string $campo): ?int => is_numeric($dados[$campo] ?? null) ? (int)$dados[$campo] : null;
        $descricao = trim((string)($dados['descricao'] ?? ''));
        $deQuem = $dados['de_quem'] ?? self::MEU;

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)($dados['valor'] ?? '')),
            'saldo_centavos' => (int)Dinheiro::deTexto((string)($dados['saldo'] ?? '')),
            'data' => is_string($dados['data'] ?? null) && $dados['data'] !== '' ? new Date($dados['data']) : null,
            'descricao' => $descricao === '' ? null : $descricao,
            'origem_id' => $inteiro('origem_id'),
            'destino_id' => $inteiro('destino_id'),
            'conta_id' => $inteiro('conta_id'),
            'categoria_id' => $inteiro('categoria_id'),
            'pessoa_id' => $deQuem === self::MEU || !is_numeric($deQuem) ? null : (int)$deQuem,
            'motivo' => (string)($dados['motivo'] ?? ''),
        ];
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

    private function categoriaDeEntrada(mixed $id): bool
    {
        if (!is_numeric($id)) {
            return false;
        }
        $tabela = $this->fetchTable('Financeiro.Categorias');

        return $tabela->find()->where([
            $tabela->aliasField('id') => (int)$id,
            $tabela->aliasField('grupo') => 'entrada',
            $tabela->aliasField('arquivada_em') . ' IS' => null,
        ])->count() === 1;
    }
}
