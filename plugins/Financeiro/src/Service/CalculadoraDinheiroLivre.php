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
 *   saldo das contas (bancos e carteira)
 * + as aplicações marcadas como disponíveis (a sua parte)
 * − as faturas de cada cartão até a em curso, no que falta pagar
 * − as contas pendentes até o fim do mês, inclusive as atrasadas
 * − as reservas
 * − o dinheiro das pessoas guardado nas contas
 * = livre. Pode ficar negativo: aí são os "Faltam".
 *
 * O livre precisa durar até o 5º dia útil do mês seguinte (ou o fim do mês, pelo `livre_ate` do
 * perfil), mas as contas do mês seguinte não entram (decisão de 15/12/2026). As faturas depois
 * da em curso e as contas fixas dos próximos meses ficam no "Comprometido adiante". Pagar algo
 * já previsto não muda o livre: o saldo cai e o compromisso some.
 */
final class CalculadoraDinheiroLivre
{
    use LocatorAwareTrait;

    /**
     * Quantos meses o "Comprometido adiante" mostra.
     */
    public const MESES_ADIANTE = 5;

    /**
     * @param array<string, mixed>|null $contasAPagar O `ContasAPagarDoMes::ler()` já feito.
     * @param array<string, mixed>|null $saldos O `SaldosDasContas::resumo()` já feito.
     * @param list<array<string, mixed>>|null $investimentos O `ListaDeInvestimentos::ativos()` já feito.
     * @return array{
     *     ate: \Cake\I18n\Date,
     *     quinto_dia_util: bool,
     *     contas: int,
     *     investimentos: list<array{nome: string, valor: int}>,
     *     recursos: int,
     *     faturas: list<array{cartao_id: int, nome: string, banco: string|null, total: int, faturas: list<array{mes: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, situacao: string, falta: int}>}>,
     *     pendentes: int,
     *     reservas: array{total: int, nomes: list<string>},
     *     pessoas: list<array{nome: string, valor: int, onde: list<string>}>,
     *     livre: int,
     *     adiante: list<array{mes: \Cake\I18n\Date, contas: int, cartoes: list<array{nome: string, valor: int}>, total: int}>,
     *     descontadas: list<array{nome: string, mes: \Cake\I18n\Date}>
     * }
     *   `descontadas`: as faturas em curso que vencem depois deste mês e já saíram do livre.
     */
    public function ler(Date $hoje, ?array $contasAPagar = null, ?array $saldos = null, ?array $investimentos = null): array
    {
        $saldos ??= (new SaldosDasContas())->resumo();
        $contas = (int)$saldos['total'];
        $doLivre = array_values(array_filter(
            $investimentos ?? (new ListaDeInvestimentos())->ativos(),
            fn(array $item): bool => (bool)$item['investimento']->conta?->entra_no_livre,
        ));
        $disponiveis = array_values(array_filter(array_map(fn(array $item): array => [
            'nome' => (string)$item['investimento']->conta?->nome,
            'valor' => max(0, (int)$item['saldo'] - (int)($item['parte']['saldo'] ?? 0)),
        ], $doLivre), fn(array $item): bool => $item['valor'] > 0));
        $recursos = $contas + array_sum(array_column($disponiveis, 'valor'));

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

        // Só o que está nos bancos e na carteira: a parte das pessoas nas aplicações já ficou fora.
        $nasContas = [];
        foreach ($saldos['contas'] as $item) {
            $nasContas[(int)$item['conta']->id] = (string)$item['conta']->nome;
        }
        $pessoas = [];
        foreach ($saldos['pessoas'] as $pessoa) {
            $guardado = array_values(array_filter($pessoa['guardado'], fn(array $onde): bool => isset($nasContas[(int)$onde['conta']->id])));
            $valor = array_sum(array_column($guardado, 'valor'));
            if ($valor !== 0) {
                $pessoas[] = [
                    'nome' => (string)$pessoa['conta']->nome,
                    'valor' => $valor,
                    'onde' => array_map(fn(array $onde): string => $nasContas[(int)$onde['conta']->id], $guardado),
                ];
            }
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
            'contas' => $contas,
            'investimentos' => $disponiveis,
            'recursos' => $recursos,
            'faturas' => $faturas,
            'pendentes' => $pendentes,
            'reservas' => $reservas,
            'pessoas' => $pessoas,
            'livre' => $recursos
                - array_sum(array_column($faturas, 'total'))
                - $pendentes
                - $reservas['total']
                - array_sum(array_column($pessoas, 'valor')),
            'adiante' => $adiante,
            'descontadas' => $descontadas,
        ];
    }
}
