<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Recorrencia;

/**
 * Os pagamentos do mês (HU-33 F6; Figma: Co-vr-pagamentos), no perfil aberto: cada conta fixa
 * do mês (recorrência) e cada conta avulsa de `contas_a_pagar`. A conta fixa só ganha a linha em
 * `contas_a_pagar` quando é paga (PagarConta); até lá, está "a pagar" pela recorrência. As
 * avulsas ainda abertas de meses anteriores entram como atrasadas.
 *
 * @phpstan-type Item array{recorrencia_id: int|null, id: int|null, nome: string, valor: int, vence_em: \Cake\I18n\Date, pago_em: \Cake\I18n\Date|null, categoria_id: int, conta_id: int|null}
 */
final class ContasAPagarDoMes
{
    use LocatorAwareTrait;

    /**
     * @return array{pendentes: list<Item>, pagas: list<Item>, total_pendente: int, total_pago: int}
     */
    public function ler(Date $hoje): array
    {
        $mes = $hoje->firstOfMonth();
        $itens = [];
        $registradas = [];
        $contas = $this->fetchTable('Financeiro.ContasAPagar');
        $linhas = $contas->find()
            // Lançamento excluído (Desfazer do aviso, Excluir nas Movimentações): a conta volta a pendente.
            ->contain(['Lancamentos' => fn($consulta) => $consulta->where(['Lancamentos.deleted_at IS' => null])])
            ->where([
                'ContasAPagar.cancelada_em IS' => null,
                'OR' => [
                    'ContasAPagar.competencia' => $mes,
                    ['ContasAPagar.lancamento_id IS' => null, 'ContasAPagar.vence_em <' => $mes],
                ],
            ])
            ->all();
        foreach ($linhas as $linha) {
            if ($linha->recorrencia_id !== null) {
                $registradas[(int)$linha->recorrencia_id] = true;
            }
            $itens[] = [
                'recorrencia_id' => $linha->recorrencia_id === null ? null : (int)$linha->recorrencia_id,
                'id' => (int)$linha->id,
                'nome' => (string)$linha->nome,
                'valor' => (int)$linha->valor_centavos,
                'vence_em' => $linha->vence_em,
                'pago_em' => $linha->lancamento?->data,
                'categoria_id' => (int)$linha->categoria_id,
                'conta_id' => $linha->conta_id === null ? null : (int)$linha->conta_id,
            ];
        }
        $gastos = $this->gastosSemConta($mes, array_values(array_filter(array_map(fn($linha) => $linha->lancamento_id, $linhas->toList()))));
        foreach ($this->recorrencias($mes) as $recorrencia) {
            if (isset($registradas[(int)$recorrencia->id])) {
                continue;
            }
            $itens[] = [
                'recorrencia_id' => (int)$recorrencia->id,
                'id' => null,
                'nome' => (string)$recorrencia->nome,
                'valor' => (int)$recorrencia->valor_centavos,
                'vence_em' => self::vencimento($recorrencia, $mes),
                // Lançada pelo Lançar, sem o "Já paguei": o gasto do mês na mesma categoria e com o
                // mesmo valor já a paga (senão o livre descontaria duas vezes).
                'pago_em' => $this->usarGasto($gastos, (int)$recorrencia->categoria_id, (int)$recorrencia->valor_centavos),
                'categoria_id' => (int)$recorrencia->categoria_id,
                'conta_id' => $recorrencia->conta_id === null ? null : (int)$recorrencia->conta_id,
            ];
        }
        usort($itens, fn(array $a, array $b): int => [$a['vence_em'], $a['nome']] <=> [$b['vence_em'], $b['nome']]);
        $pendentes = array_values(array_filter($itens, fn(array $item): bool => $item['pago_em'] === null));
        $pagas = array_values(array_filter($itens, fn(array $item): bool => $item['pago_em'] !== null));

        return [
            'pendentes' => $pendentes,
            'pagas' => $pagas,
            'total_pendente' => array_sum(array_column($pendentes, 'valor')),
            'total_pago' => array_sum(array_column($pagas, 'valor')),
        ];
    }

    /**
     * Os gastos do mês que nenhuma conta a pagar registrou: categoria, valor e data.
     *
     * @param list<int> $registrados Lançamentos já ligados a uma conta a pagar.
     * @return list<array{categoria_id: int, valor: int, data: \Cake\I18n\Date}>
     */
    private function gastosSemConta(Date $mes, array $registrados): array
    {
        $consulta = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::Gasto->value,
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $mes->lastOfMonth(),
            ]);
        if ($registrados !== []) {
            $consulta->where(['Lancamentos.id NOT IN' => $registrados]);
        }
        $gastos = [];
        foreach ($consulta->all() as $lancamento) {
            foreach ($lancamento->linhas as $linha) {
                if ($linha->categoria_id !== null) {
                    $gastos[] = ['categoria_id' => (int)$linha->categoria_id, 'valor' => (int)$lancamento->valor_total_centavos, 'data' => $lancamento->data];
                    break;
                }
            }
        }

        return $gastos;
    }

    /**
     * Tira da lista o primeiro gasto da categoria com o valor e devolve a data dele.
     *
     * @param list<array{categoria_id: int, valor: int, data: \Cake\I18n\Date}> $gastos
     */
    private function usarGasto(array &$gastos, int $categoria, int $valor): ?Date
    {
        foreach ($gastos as $indice => $gasto) {
            if ($gasto['categoria_id'] === $categoria && $gasto['valor'] === $valor) {
                unset($gastos[$indice]);

                return $gasto['data'];
            }
        }

        return null;
    }

    /**
     * A conta fixa do mês ainda pendente: o "Já paguei" parte daqui. Com `id`, a linha do mês
     * já existe (o pagamento anterior foi desfeito).
     */
    public function daRecorrencia(int $id, Date $hoje): ?array
    {
        foreach ($this->ler($hoje)['pendentes'] as $item) {
            if ($item['recorrencia_id'] === $id) {
                return $item;
            }
        }

        return null;
    }

    /**
     * O vencimento no mês: no último dia quando o mês é mais curto.
     */
    public static function vencimento(Recorrencia $recorrencia, Date $mes): Date
    {
        $dia = min((int)$recorrencia->dia_vencimento, (int)$mes->lastOfMonth()->day);

        return $mes->firstOfMonth()->day($dia);
    }

    /**
     * As contas fixas que valem no mês, respeitando o intervalo (a cada 1, 2, 3... meses).
     *
     * @return list<\Financeiro\Model\Entity\Recorrencia>
     */
    private function recorrencias(Date $mes): array
    {
        $recorrencias = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->where([
                'Recorrencias.tipo IN' => [TipoRecorrencia::ContaFixa->value, TipoRecorrencia::Assinatura->value],
                'Recorrencias.inicia_em <=' => $mes,
                'OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => $mes],
            ])
            ->all()
            ->toList();

        return array_values(array_filter($recorrencias, function (Recorrencia $recorrencia) use ($mes): bool {
            $inicio = $recorrencia->inicia_em;
            $meses = ($mes->year - $inicio->year) * 12 + $mes->month - $inicio->month;

            return $meses % max(1, (int)$recorrencia->intervalo_meses) === 0;
        }));
    }
}
