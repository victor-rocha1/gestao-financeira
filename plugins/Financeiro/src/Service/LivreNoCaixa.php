<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;

/**
 * Livre no caixa (HU-33 F2 e F4; Arquitetura, "Livre no caixa da VR") do perfil aberto:
 *
 *   saldo das contas (bancos e carteira, sem a parte de outras pessoas)
 * − pagamentos pendentes até o fim do mês, inclusive os atrasados
 * − separado para impostos (as reservas ativas)
 * − o que se deve nos cartões
 * = livre. Pode ficar negativo.
 */
final class LivreNoCaixa
{
    /**
     * @param array<string, mixed>|null $contasAPagar O `ContasAPagarDoMes::ler()` já feito, para não ler de novo.
     * @return array{saldo: int, pagamentos: int, impostos: int, faturas: int, livre: int} Em centavos.
     */
    public function ler(Date $hoje, ?array $contasAPagar = null): array
    {
        $saldos = new SaldosDasContas();
        $resumo = $saldos->resumo();
        $saldo = $resumo['seu'];
        $impostos = array_sum(array_map(fn(array $item): int => (int)$item['reserva']->valor_centavos, $resumo['reservas']));

        // As contas fixas do mês ainda não pagas e as avulsas abertas, inclusive as atrasadas.
        $pagamentos = ($contasAPagar ?? (new ContasAPagarDoMes())->ler($hoje))['total_pendente'];

        $faturas = 0;
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $faturas += max(0, -$saldos->saldoDe($cartao->conta_id));
        }

        return [
            'saldo' => $saldo,
            'pagamentos' => $pagamentos,
            'impostos' => $impostos,
            'faturas' => $faturas,
            'livre' => $saldo - $pagamentos - $impostos - $faturas,
        ];
    }
}
