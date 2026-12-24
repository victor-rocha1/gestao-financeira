<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;

/**
 * O aviso dentro do sistema antes de cada vencimento (HU-37): as contas e as faturas que vencem
 * de hoje até `dias` depois, no perfil aberto. Perto do fim do mês, entram também as do mês
 * seguinte. As atrasadas ficam de fora: já aparecem como atrasadas.
 */
final class AvisosDeVencimento
{
    /**
     * @param int|null $dias Dias de antecedência (`users.dias_aviso_vencimento`). Nulo desliga.
     * @param array<string, mixed>|null $leitura O `ContasAPagarDoMes::ler()` já feito.
     * @return list<array<string, mixed>> Os itens do `ContasAPagarDoMes`, por vencimento.
     */
    public function ler(Date $hoje, ?int $dias, ?array $leitura = null): array
    {
        if ($dias === null) {
            return [];
        }
        $limite = $hoje->addDays($dias);
        $contas = new ContasAPagarDoMes();
        $avisos = $this->entre($contas->grupos($hoje, $leitura), $hoje, $limite);
        $proximoMes = $hoje->firstOfMonth()->addMonths(1);
        if (!$limite->lessThan($proximoMes)) {
            array_push($avisos, ...$this->entre($contas->grupos($proximoMes), $proximoMes, $limite));
        }

        return $avisos;
    }

    /**
     * @param array<string, mixed> $grupos
     * @return list<array<string, mixed>>
     */
    private function entre(array $grupos, Date $de, Date $ate): array
    {
        return array_values(array_filter(
            [...$grupos['atrasadas'], ...$grupos['proximas'], ...$grupos['depois']],
            // A cobrada no cartão entra sozinha na fatura: não há o que lembrar de pagar.
            fn(array $item): bool => ($item['no_cartao'] ?? null) === null
                && !$item['vence_em']->lessThan($de) && !$item['vence_em']->greaterThan($ate),
        ));
    }
}
