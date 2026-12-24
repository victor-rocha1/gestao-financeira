<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Datas;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Model\PerfilAberto;

/**
 * Dinheiro livre do perfil aberto (HU-35 D1; Arquitetura, "Dinheiro livre"):
 *
 *   saldo das contas (bancos e carteira), sem o dinheiro das pessoas guardado nelas
 * − as faturas de cada cartão até a em curso, no que falta pagar
 * − as contas pendentes até o fim do mês, inclusive as atrasadas
 * − o que falta guardar no mês (as contas fixas de "Guardar dinheiro" ainda abertas)
 * − as reservas
 * = livre. Pode ficar negativo: aí são os "Faltam".
 *
 * O que está investido nunca entra, mesmo o que dá para resgatar no dia: só volta a contar
 * depois do resgate, quando está na conta (pedido de 24/12/2026).
 *
 * O livre precisa durar até o 5º dia útil do mês seguinte (ou o fim do mês, pelo `livre_ate` do
 * perfil), mas as contas do mês seguinte não entram (decisão de 15/12/2026). As faturas depois
 * da em curso e as contas fixas dos próximos meses ficam no "Já comprometido nos próximos meses". Pagar algo
 * já previsto não muda o livre: o saldo cai e o compromisso some.
 */
final class CalculadoraDinheiroLivre
{
    use LocatorAwareTrait;

    /**
     * Quantos meses o "Já comprometido" mostra.
     */
    public const MESES_ADIANTE = 5;

    /**
     * @param array<string, mixed>|null $contasAPagar O `ContasAPagarDoMes::ler()` já feito.
     * @param array<string, mixed>|null $saldos O `SaldosDasContas::resumo()` já feito.
     * @param array<string, mixed>|null $checklist O `ChecklistDoMes::ler()` do mês de hoje já feito.
     * @return array{
     *     ate: \Cake\I18n\Date,
     *     quinto_dia_util: bool,
     *     recursos: int,
     *     faturas: list<array{cartao_id: int, nome: string, banco: string|null, total: int, faturas: list<array{mes: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, situacao: string, falta: int}>}>,
     *     pendentes: int,
     *     guardar: int,
     *     reservas: array{total: int, nomes: list<string>},
     *     livre: int,
     *     adiante: list<array{mes: \Cake\I18n\Date, contas: int, cartoes: list<array{nome: string, valor: int}>, total: int}>,
     *     descontadas: list<array{nome: string, mes: \Cake\I18n\Date}>
     * }
     *   `recursos`: o seu dinheiro nas contas. `descontadas`: as faturas em curso que vencem
     *   depois deste mês e já saíram do livre.
     */
    public function ler(Date $hoje, ?array $contasAPagar = null, ?array $saldos = null, ?array $checklist = null): array
    {
        $saldos ??= (new SaldosDasContas())->resumo();
        $recursos = (int)$saldos['seu'];

        $faturas = [];
        $adianteNoCartao = [];
        $descontadas = [];
        $mesDeHoje = $hoje->firstOfMonth();
        $faturasDoCartao = new FaturasDoCartao();
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $nome = preg_replace('/^Cartão\s+/u', '', (string)$cartao->conta?->nome);
            $doCartao = $faturasDoCartao->doLivre($cartao, $hoje);
            $lista = array_map(fn(array $fatura): array => [
                'mes' => $fatura['mes'],
                'vence_em' => $fatura['vence_em'],
                'situacao' => $fatura['situacao'],
                'falta' => $fatura['falta'],
            ], $doCartao['descontar']);
            if ($lista !== []) {
                $faturas[] = [
                    'cartao_id' => (int)$cartao->id,
                    'nome' => $nome,
                    'banco' => $cartao->conta?->banco,
                    'total' => array_sum(array_column($lista, 'falta')),
                    'faturas' => $lista,
                ];
                $emCurso = end($lista);
                if ($emCurso['mes']->equals($doCartao['aberta']) && $emCurso['vence_em']->firstOfMonth()->greaterThan($mesDeHoje)) {
                    $descontadas[] = ['nome' => $nome, 'mes' => $emCurso['mes']];
                }
            }
            foreach ($doCartao['adiante'] as $fatura) {
                $chave = $fatura['vence_em']->format('Y-m');
                $adianteNoCartao[$chave][(int)$cartao->id] ??= ['nome' => $nome, 'valor' => 0];
                $adianteNoCartao[$chave][(int)$cartao->id]['valor'] += (int)$fatura['falta'];
            }
        }

        $contasAPagarDoMes = new ContasAPagarDoMes();
        $pendentes = (int)($contasAPagar ?? $contasAPagarDoMes->ler($hoje))['total_pendente'];
        $guardar = (int)($checklist ?? (new ChecklistDoMes($hoje))->ler($hoje))['guardar'];

        $reservas = ['total' => 0, 'nomes' => []];
        $ativas = array_map(fn(array $item): int => (int)$item['conta']->id, $saldos['contas']);
        foreach ($saldos['reservas'] as $item) {
            // A reserva de uma conta arquivada não tem dinheiro nos recursos: não desconta.
            if (!in_array((int)$item['conta']->id, $ativas, true)) {
                continue;
            }
            $reservas['total'] += (int)$item['reserva']->valor_centavos;
            $reservas['nomes'][] = (string)$item['reserva']->nome;
        }

        $adiante = [];
        foreach ($contasAPagarDoMes->adiante($hoje, self::MESES_ADIANTE) as $chave => $valor) {
            $cartoes = array_values($adianteNoCartao[$chave] ?? []);
            $adiante[] = [
                'mes' => new Date($chave . '-01'),
                'contas' => $valor,
                'cartoes' => $cartoes,
                'total' => $valor + array_sum(array_column($cartoes, 'valor')),
            ];
        }

        $quintoDiaUtil = $this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('livre_ate') !== 'fim_do_mes';

        return [
            'ate' => $quintoDiaUtil ? Datas::diaUtil($mesDeHoje->addMonths(1), 5) : $hoje->lastOfMonth(),
            'quinto_dia_util' => $quintoDiaUtil,
            'recursos' => $recursos,
            'faturas' => $faturas,
            'pendentes' => $pendentes,
            'guardar' => $guardar,
            'reservas' => $reservas,
            'livre' => $recursos
                - array_sum(array_column($faturas, 'total'))
                - $pendentes
                - $guardar
                - $reservas['total'],
            'adiante' => $adiante,
            'descontadas' => $descontadas,
        ];
    }
}
