<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\Banco;
use Financeiro\Enum\CorCategoria;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;

/**
 * Compras parceladas no cartão (HU-19; Figma: Co-parceladas): o que ainda falta, cada compra
 * com o progresso e quanto as parcelas somam nos meses que vêm.
 *
 * Pela fatura de cada parcela e o mês de hoje: as de faturas anteriores estão pagas, e a do mês
 * também quando a fatura já foi quitada; as outras faltam. Em andamento: parcelada com alguma parcela que falta.
 */
final class ListaDeParceladas
{
    use LocatorAwareTrait;

    /**
     * @return array{
     *   falta: int,
     *   noMes: int,
     *   compras: list<array{id: int, titulo: string, cartao: string, cor_do_cartao: string, parcela: int, pagas: int, parcelas: int, falta: int, ate: \Cake\I18n\Date, icone: string, cor: string}>,
     *   meses: array<string, int>,
     *   livreEm: \Cake\I18n\Date|null
     * } Meses: "AAAA-MM-01" => soma das parcelas, depois do mês de hoje. Livre em: o primeiro
     *   mês sem nenhuma parcela.
     */
    public function resumo(Date $hoje): array
    {
        $mesDeHoje = $hoje->firstOfMonth();
        $cartoes = $this->fetchTable('Financeiro.Cartoes')->find()->contain(['Contas'])->all()->indexBy('conta_id')->toArray();
        $resultado = ['falta' => 0, 'noMes' => 0, 'compras' => [], 'meses' => [], 'livreEm' => null];
        if ($cartoes === []) {
            return $resultado;
        }
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->contain(['Faturas', 'Lancamentos' => ['Linhas']])
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::CompraCartao->value,
                'Lancamentos.parcelas >' => 1,
            ]))
            ->where([
                'LinhasLancamento.conta_id IN' => array_keys($cartoes),
                'LinhasLancamento.fatura_id IS NOT' => null,
            ])
            ->orderBy(['Lancamentos.data' => 'ASC', 'Lancamentos.id' => 'ASC', 'LinhasLancamento.parcela' => 'ASC'])
            ->all();

        $porCompra = [];
        foreach ($linhas as $linha) {
            $lancamento = $linha->get('lancamento');
            // A compra de antes de 2027 (HU-32) só tem as parcelas que faltavam em 31/12/2026: as
            // de número menor já estavam pagas.
            $porCompra[$lancamento->id] ??= ['lancamento' => $lancamento, 'conta' => $linha->conta_id, 'parcelas' => [], 'antes' => max(0, (int)$linha->parcela - 1)];
            $porCompra[$lancamento->id]['parcelas'][] = ['mes' => $linha->get('fatura')->get('mes'), 'valor' => -$linha->valor_centavos];
        }

        $faturas = new FaturasDoCartao();
        $doMesQuitada = array_map(fn(Cartao $cartao): bool => $faturas->quitada($cartao, $mesDeHoje), $cartoes);
        $categorias = $this->fetchTable('Financeiro.Categorias')->find()->all()->indexBy('id')->toArray();
        $lista = new ListaDeCategorias();
        foreach ($porCompra as $id => $compra) {
            $pagas = $compra['antes'];
            $falta = 0;
            $proxima = null;
            $ate = null;
            foreach ($compra['parcelas'] as $parcela) {
                if ($parcela['mes']->lessThan($mesDeHoje) || ($doMesQuitada[$compra['conta']] && $parcela['mes']->equals($mesDeHoje))) {
                    $pagas++;
                    continue;
                }
                $falta += $parcela['valor'];
                $proxima ??= $parcela['valor'];
                $ate = $parcela['mes'];
                if ($parcela['mes']->equals($mesDeHoje)) {
                    $resultado['noMes'] += $parcela['valor'];
                } else {
                    $chave = $parcela['mes']->format('Y-m-d');
                    $resultado['meses'][$chave] = ($resultado['meses'][$chave] ?? 0) + $parcela['valor'];
                }
            }
            if ($falta === 0) {
                continue;
            }
            $lancamento = $compra['lancamento'];
            $categoria = null;
            foreach ($lancamento->linhas as $outra) {
                if ($outra->categoria_id !== null) {
                    $categoria = $categorias[$outra->categoria_id] ?? null;
                    break;
                }
            }
            $aparencia = $categoria === null ? ['icone' => null, 'cor' => null] : $lista->aparencia($categoria);
            $conta = $cartoes[$compra['conta']]->conta;
            $resultado['falta'] += $falta;
            $resultado['compras'][] = [
                'id' => $id,
                'titulo' => $lancamento->descricao ?? ($categoria->nome ?? 'Compra parcelada'),
                'cartao' => (string)$conta?->nome,
                'cor_do_cartao' => Banco::cor($conta?->banco),
                'parcela' => (int)$proxima,
                'pagas' => $pagas,
                'parcelas' => $lancamento->parcelas,
                'falta' => $falta,
                'ate' => $ate,
                'icone' => $aparencia['icone'] ?? 'tag',
                'cor' => (CorCategoria::tryFrom((string)$aparencia['cor']) ?? CorCategoria::Cinza)->value,
            ];
        }
        ksort($resultado['meses']);
        if ($resultado['meses'] !== [] || $resultado['noMes'] > 0) {
            $ultimo = array_key_last($resultado['meses']);
            $resultado['livreEm'] = ($ultimo === null ? $mesDeHoje : new Date($ultimo))->addMonths(1);
        }

        return $resultado;
    }
}
