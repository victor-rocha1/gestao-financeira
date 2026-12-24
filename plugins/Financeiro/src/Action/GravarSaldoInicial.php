<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Saldo inicial de um perfil de uma conta só (HU-33 F1): a Abertura num passo.
 *
 * - O saldo de 31/12/2026 entra na conta do banco contra o patrimônio inicial, pela
 *   GravarAbertura (não é receita). Sem conta no banco, cria uma com o nome dado.
 * - O separado para impostos vira a reserva "Impostos" nessa conta: pode ser zero e não
 *   passa do saldo.
 * - No fim, o perfil fica começado (Abertura travada). Tudo ou nada.
 */
final class GravarSaldoInicial
{
    use LocatorAwareTrait;

    public const RESERVA = 'Impostos';

    public function __construct(private readonly GravarAbertura $abertura)
    {
    }

    /**
     * @param int $saldo Centavos na conta em 31/12/2026, zero ou mais.
     * @param int $impostos Centavos desse saldo separados para impostos.
     * @param string $nomeDaConta Nome da conta do banco, se o perfil ainda não tiver uma.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function gravar(int $saldo, int $impostos, string $nomeDaConta): void
    {
        if ($saldo < 0 || $impostos < 0) {
            throw new LancamentoRecusadoException('O valor precisa ser zero ou mais.');
        }
        if ($impostos > $saldo) {
            throw new LancamentoRecusadoException('O separado para impostos não pode passar do saldo.');
        }
        $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(
            function () use ($saldo, $impostos, $nomeDaConta): bool {
                $conta = $this->contaDoBanco($nomeDaConta);
                $this->abertura->saldos([$conta => $saldo]);
                if ($impostos > 0) {
                    // A reserva ativa com esse nome é reaproveitada: nunca duas "Impostos".
                    $reservas = $this->fetchTable('Financeiro.Reservas');
                    $reserva = $reservas->find()
                        ->where(['Reservas.nome' => self::RESERVA, 'Reservas.encerrada_em IS' => null])
                        ->first() ?? $reservas->newEntity(['conta_id' => $conta, 'nome' => self::RESERVA]);
                    $reserva->set('valor_centavos', $impostos);
                    $reservas->saveOrFail($reserva);
                }
                $this->abertura->travar();

                return true;
            },
        );
    }

    /**
     * Corrige o saldo de 31/12/2026 de um perfil já começado: destrava, acerta e trava de novo. O
     * separado para impostos se corrige em Pagamentos.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function corrigir(int $saldo, string $nomeDaConta): void
    {
        $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(function () use ($saldo, $nomeDaConta): bool {
            $this->abertura->reabrir();
            $this->abertura->saldos([$this->contaDoBanco($nomeDaConta) => $saldo]);
            $this->abertura->travar();

            return true;
        });
    }

    /**
     * O saldo de 31/12/2026 gravado, em centavos.
     */
    public function saldo(string $nomeDaConta): int
    {
        return (new PosicaoDeAbertura())->ler()['saldos'][$this->contaDoBanco($nomeDaConta)] ?? 0;
    }

    /**
     * A primeira conta de banco ativa do perfil aberto, ou uma nova.
     */
    private function contaDoBanco(string $nome): int
    {
        $contas = $this->fetchTable('Financeiro.Contas');
        $conta = $contas->find()
            ->where([$contas->aliasField('tipo') => TipoConta::Banco->value, $contas->aliasField('arquivada_em IS') => null])
            ->orderBy([$contas->aliasField('id') => 'ASC'])
            ->first();
        if ($conta !== null) {
            return (int)$conta->get('id');
        }
        $nova = (new CadastrarConta())->criar(['tipo' => TipoConta::Banco->value, 'nome' => $nome]);
        if ($nova->hasErrors()) {
            throw new LancamentoRecusadoException('Não foi possível criar a conta da empresa.');
        }

        return (int)$nova->get('id');
    }
}
