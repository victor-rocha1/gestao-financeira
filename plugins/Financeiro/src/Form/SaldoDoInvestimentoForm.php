<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\Validation\Validator;

/**
 * Valida o Atualizar saldo de um investimento (HU-23). Quem grava é a Action
 * AtualizarSaldoDoInvestimento.
 *
 * - categoria: uma das categorias que se podem atualizar ("tipo.banco", com aplicações ativas
 *   com dinheiro), como o aplicativo do banco mostra o saldo;
 * - saldo: o do aplicativo do banco, diferente do saldo de agora da categoria escolhida;
 * - aporte_ou_resgate: a resposta a "teve aporte ou resgate que você não lançou?". Sim recusa:
 *   o dinheiro aplicado ou resgatado entraria como rendimento.
 */
class SaldoDoInvestimentoForm extends Form
{
    public const NAO = 'nao';

    public const SIM = 'sim';

    private const CATEGORIA = 'Escolha a categoria.';

    private const SALDO = 'Informe o saldo do aplicativo do banco.';

    private const RESPOSTA = 'Responda se teve aporte ou resgate que você não lançou.';

    /**
     * @param array<string, array{saldo: int, desde: string}> $categorias Por "tipo.banco": o saldo
     *   de agora, em centavos, e desde quando conta o rendimento, já escrito ("10 de maio").
     */
    public function __construct(private readonly array $categorias)
    {
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        return $schema
            ->addField('categoria', 'string')
            ->addField('saldo', 'string')
            ->addField('aporte_ou_resgate', 'string');
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('categoria', true, self::CATEGORIA)
            ->notEmptyString('categoria', self::CATEGORIA)
            ->add('categoria', 'atualizavel', [
                'rule' => fn($chave): bool => $this->categoria($chave) !== null,
                'message' => self::CATEGORIA,
            ])
            ->requirePresence('saldo', true, self::SALDO)
            ->notEmptyString('saldo', self::SALDO)
            ->add('saldo', 'formato', [
                'rule' => fn($valor): bool => is_string($valor) && Dinheiro::deTexto($valor) !== null,
                'message' => self::SALDO,
                'last' => true,
            ])
            ->add('saldo', 'diferente', [
                'rule' => function ($valor, array $context): bool|string {
                    $categoria = $this->categoria($context['data']['categoria'] ?? null);
                    if ($categoria === null || Dinheiro::deTexto((string)$valor) !== $categoria['saldo']) {
                        return true;
                    }

                    return sprintf('É o mesmo saldo de agora: não rendeu nada desde %s.', $categoria['desde']);
                },
            ])
            ->requirePresence('aporte_ou_resgate', true, self::RESPOSTA)
            ->notEmptyString('aporte_ou_resgate', self::RESPOSTA)
            ->inList('aporte_ou_resgate', [self::NAO, self::SIM], self::RESPOSTA)
            ->add('aporte_ou_resgate', 'naoLancado', [
                'rule' => fn($valor): bool => $valor !== self::SIM,
                'message' => 'Lance o aporte ou o resgate antes: senão ele entra como rendimento.',
            ]);
    }

    /**
     * A categoria escolhida, se for uma das que se podem atualizar.
     *
     * @return array{saldo: int, desde: string}|null
     */
    public function categoria(mixed $chave): ?array
    {
        return is_string($chave) ? $this->categorias[$chave] ?? null : null;
    }

    /**
     * O saldo digitado em centavos. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     */
    public static function centavos(array $dados): int
    {
        return (int)Dinheiro::deTexto((string)($dados['saldo'] ?? ''));
    }
}
