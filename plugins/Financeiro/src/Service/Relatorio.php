<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\Banco;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;

/**
 * Relatórios do perfil aberto: o mês (HU-29) e o ano (HU-30). Receitas: os lançamentos do tipo receita, pela data.
 * Despesas: as do GastosPorCategoria, pela competência. Os totais são os de Movimentações. O
 * ajuste de saldo fica à parte: não conta como receita nem despesa.
 */
final class Relatorio
{
    use LocatorAwareTrait;

    private const POR_EXTENSO = [2 => 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze'];

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @return array{
     *     mes: \Cake\I18n\Date,
     *     anterior: \Cake\I18n\Date|null,
     *     vazio: bool,
     *     receitas: int,
     *     despesas: int,
     *     meses: list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int}>,
     *     frase: string,
     *     pagamento: array{conta: int, cartoes: list<array{nome: string, cor: string, valor: int}>},
     *     categorias: list<array{categoria: \Financeiro\Model\Entity\Categoria, valor: int, anterior: int}>,
     *     maior: int,
     *     ajuste: int,
     *     fora: array{faturas: int, investido: int}
     * }
     *
     * `meses` vai de janeiro até o mês. `categorias`: as que gastaram no mês ou no anterior, da
     * maior para a menor; `maior` é a escala dos medidores. `anterior` é nulo no primeiro mês do
     * sistema, que não tem com o que comparar. `ajuste`: o quanto os ajustes de
     * saldo mudaram as contas no mês. `fora`: o que mexeu no saldo sem ser receita nem despesa.
     */
    public function doMes(Date $mes): array
    {
        $mes = $mes->firstOfMonth();
        $anterior = $mes->subMonths(1);
        $chave = $mes->format('Y-m');
        $meses = $this->meses($mes->year, $mes->month);
        $doMes = $meses[$mes->month - 1];
        $gastos = (new GastosPorCategoria($this->hoje))->porMes($anterior, $mes->lastOfMonth());
        $categorias = $this->categorias(array_keys($gastos));

        $itens = [];
        foreach ($gastos as $id => $porMes) {
            if (isset($categorias[$id])) {
                $itens[] = ['categoria' => $categorias[$id], 'valor' => $porMes[$chave] ?? 0, 'anterior' => $porMes[$anterior->format('Y-m')] ?? 0];
            }
        }
        usort($itens, fn(array $a, array $b): int => [$b['valor'], $b['anterior']] <=> [$a['valor'], $a['anterior']]);
        $ajuste = $this->ajuste($mes);

        return [
            'mes' => $mes,
            'anterior' => $anterior->lessThan(new Date(GravarLancamento::INICIO)) ? null : $anterior,
            'vazio' => $doMes['receitas'] === 0 && $doMes['despesas'] === 0 && $ajuste === 0 && array_filter(array_column($itens, 'valor')) === [],
            'receitas' => $doMes['receitas'],
            'despesas' => $doMes['despesas'],
            'meses' => $meses,
            'frase' => self::frase($meses),
            'pagamento' => $this->pagamento($mes),
            'categorias' => $itens,
            'maior' => max([0, ...array_column($itens, 'valor'), ...array_column($itens, 'anterior')]),
            'ajuste' => $ajuste,
            'fora' => $this->fora($mes, $mes->lastOfMonth()),
        ];
    }

    /**
     * O ano (HU-30): os totais (a soma dos meses), os meses até hoje e as categorias com a
     * porcentagem das despesas, arredondada em cada uma.
     *
     * @return array{
     *     ano: int,
     *     vazio: bool,
     *     receitas: int,
     *     despesas: int,
     *     sobra: int,
     *     meses: list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int}>,
     *     emAndamento: \Cake\I18n\Date|null,
     *     categorias: list<array{categoria: \Financeiro\Model\Entity\Categoria, valor: int, porcentagem: int}>,
     *     maior: int,
     *     fora: array{faturas: int, investido: int}
     * }
     *
     * `emAndamento`: o mês de hoje, quando o ano é o de hoje.
     */
    public function doAno(int $ano): array
    {
        $ultimo = match (true) {
            $ano < $this->hoje->year => 12,
            $ano === $this->hoje->year => $this->hoje->month,
            default => 0,
        };
        $meses = $ultimo === 0 ? [] : $this->meses($ano, $ultimo);
        $receitas = array_sum(array_column($meses, 'receitas'));
        $despesas = array_sum(array_column($meses, 'despesas'));

        $gastos = $ultimo === 0 ? [] : (new GastosPorCategoria($this->hoje))->porMes(new Date("$ano-01-01"), new Date("$ano-12-31"));
        $categorias = $this->categorias(array_keys($gastos));
        $itens = [];
        foreach ($gastos as $id => $porMes) {
            $valor = array_sum($porMes);
            if (isset($categorias[$id]) && $valor > 0) {
                $itens[] = ['categoria' => $categorias[$id], 'valor' => $valor];
            }
        }
        // Sobre o que as categorias da lista somam: a que ficou negativa por um estorno (HU-36)
        // não entra. Arredonda meio para cima, sem float.
        $soma = array_sum(array_column($itens, 'valor'));
        $itens = array_map(fn(array $item): array => $item + ['porcentagem' => intdiv(200 * $item['valor'] + $soma, 2 * $soma)], $itens);
        usort($itens, fn(array $a, array $b): int => $b['valor'] <=> $a['valor']);

        return [
            'ano' => $ano,
            'vazio' => $receitas === 0 && $despesas === 0 && $gastos === [],
            'receitas' => $receitas,
            'despesas' => $despesas,
            'sobra' => $receitas - $despesas,
            'meses' => $meses,
            'emAndamento' => $ano === $this->hoje->year ? $this->hoje->firstOfMonth() : null,
            'categorias' => $itens,
            'maior' => max([0, ...array_column($itens, 'valor')]),
            'fora' => $this->fora(new Date("$ano-01-01"), new Date("$ano-12-31")),
        ];
    }

    /**
     * Receitas e despesas de janeiro até o mês do ano.
     *
     * @return list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int}>
     */
    private function meses(int $ano, int $ate): array
    {
        $inicio = new Date(sprintf('%d-01-01', $ano));
        $fim = (new Date(sprintf('%d-%02d-01', $ano, $ate)))->lastOfMonth();
        $despesas = [];
        foreach ((new GastosPorCategoria($this->hoje))->porMes($inicio, $fim) as $porMes) {
            foreach ($porMes as $mes => $valor) {
                $despesas[$mes] = ($despesas[$mes] ?? 0) + $valor;
            }
        }
        $receitas = [];
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo IN' => [TipoLancamento::Receita->value, TipoLancamento::RetiradaSocio->value],
                'Lancamentos.data >=' => $inicio,
                'Lancamentos.data <=' => $fim,
            ])
            ->all();
        foreach ($lancamentos as $lancamento) {
            $mes = $lancamento->data->format('Y-m');
            $receitas[$mes] = ($receitas[$mes] ?? 0) + self::entrada($lancamento);
        }

        $meses = [];
        for ($numero = 1; $numero <= $ate; $numero++) {
            $data = new Date(sprintf('%d-%02d-01', $ano, $numero));
            $chave = $data->format('Y-m');
            $meses[] = ['mes' => $data, 'receitas' => $receitas[$chave] ?? 0, 'despesas' => $despesas[$chave] ?? 0];
        }

        return $meses;
    }

    /**
     * "De onde veio o dinheiro?" (HU-33 F7; Figma: Co-vr-relato-rios): as receitas do mês por
     * categoria de entrada, da maior para a menor.
     *
     * @return list<array{nome: string, valor: int}>
     */
    public function entradasDoMes(Date $mes): array
    {
        $mes = $mes->firstOfMonth();
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo IN' => [TipoLancamento::Receita->value, TipoLancamento::RetiradaSocio->value],
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $mes->lastOfMonth(),
            ])
            ->all();
        $porCategoria = [];
        foreach ($lancamentos as $lancamento) {
            foreach ($lancamento->linhas as $linha) {
                if ($linha->categoria_id !== null) {
                    $porCategoria[(int)$linha->categoria_id] = ($porCategoria[(int)$linha->categoria_id] ?? 0) - (int)$linha->valor_centavos;
                }
            }
        }
        if ($porCategoria === []) {
            return [];
        }
        $nomes = $this->fetchTable('Financeiro.Categorias')->find('list', valueField: 'nome')
            ->where(['Categorias.id IN' => array_keys($porCategoria)])
            ->toArray();
        $itens = [];
        foreach ($porCategoria as $id => $valor) {
            $itens[] = ['nome' => (string)($nomes[$id] ?? ''), 'valor' => $valor];
        }
        usort($itens, fn(array $a, array $b): int => $b['valor'] <=> $a['valor']);

        return $itens;
    }

    /**
     * Quanto o lançamento trouxe de receita: a receita inteira; a retirada do sócio, só no perfil
     * que a recebe (o Pessoal, com a linha da categoria "Retirada da ..."). Na empresa ela não
     * tem categoria e não conta.
     */
    private static function entrada(Lancamento $lancamento): int
    {
        if ($lancamento->tipo === TipoLancamento::Receita->value) {
            return (int)$lancamento->valor_total_centavos;
        }
        $valor = 0;
        foreach ($lancamento->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $valor -= (int)$linha->valor_centavos;
            }
        }

        return $valor;
    }

    /**
     * O que o "sobrou" é, e o que saiu da conta sem entrar nele, para não parecer o saldo.
     *
     * @param array{faturas: int, investido: int} $fora De doMes() ou doAno().
     */
    public static function explicacao(array $fora): string
    {
        $partes = [];
        if ($fora['faturas'] > 0) {
            $partes[] = Formatador::formatarMoeda($fora['faturas']) . ' de fatura, que já contaram no mês da compra';
        }
        if ($fora['investido'] > 0) {
            $partes[] = Formatador::formatarMoeda($fora['investido']) . ' investidos, que continuam seus';
        }

        return 'É o que recebeu menos o que gastou, não o saldo da conta.'
            . ($partes === [] ? '' : ' Também saíram da conta ' . implode(', e ', $partes) . '.');
    }

    /**
     * "Sobrou dinheiro no fim do mês?". Mês sem receita nem despesa não conta.
     *
     * @param list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int}> $meses
     */
    private static function frase(array $meses): string
    {
        $contam = array_values(array_filter($meses, fn(array $mes): bool => $mes['receitas'] !== 0 || $mes['despesas'] !== 0));
        if ($contam === []) {
            return '';
        }
        $resultado = fn(array $mes): int => $mes['receitas'] - $mes['despesas'];
        if (count($contam) === 1) {
            $sobra = $resultado($contam[0]);

            return $sobra >= 0
                ? 'Sim, sobraram ' . Formatador::formatarMoeda($sobra) . '.'
                : 'Não, faltaram ' . Formatador::formatarMoeda(-$sobra) . '.';
        }
        $vermelhos = array_map(
            fn(array $mes): string => Formatador::nomeDoMes($mes['mes']),
            array_values(array_filter($contam, fn(array $mes): bool => $resultado($mes) < 0)),
        );
        if ($vermelhos !== []) {
            $ultimo = array_pop($vermelhos);

            return 'Não em ' . ($vermelhos === [] ? $ultimo : implode(', ', $vermelhos) . ' e ' . $ultimo) . '.';
        }
        $menor = $contam[0];
        foreach ($contam as $mes) {
            if ($resultado($mes) < $resultado($menor)) {
                $menor = $mes;
            }
        }

        return sprintf(
            'Sim, nos %s meses. O menor resultado foi em %s, com %s.',
            self::POR_EXTENSO[count($contam)],
            Formatador::nomeDoMes($menor['mes']),
            Formatador::formatarMoeda($resultado($menor)),
        );
    }

    /**
     * "Como paguei?": o gasto do mês direto da conta e no crédito de cada cartão. O lançamento
     * com linha numa conta de cartão (compra e juros da fatura) conta no cartão. `categorias` divide
     * só o que saiu da conta, pela categoria principal, da maior para a menor.
     *
     * @return array{conta: int, categorias: list<array{nome: string, icone: string|null, cor: string, valor: int}>, cartoes: list<array{nome: string, cor: string, valor: int}>}
     */
    private function pagamento(Date $mes): array
    {
        /** @var array<int, \Financeiro\Model\Entity\Categoria> $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias')->find()->where(['Categorias.grupo' => 'gasto'])->all()->indexBy('id')->toArray();
        $deGasto = array_keys($categorias);
        $porLancamento = [];
        $principais = [];
        if ($deGasto !== [] && !$mes->greaterThan($this->hoje)) {
            $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
                ->select(['lancamento_id', 'categoria_id', 'valor_centavos'])
                ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]))
                ->where(['LinhasLancamento.categoria_id IN' => $deGasto, 'LinhasLancamento.competencia' => $mes])
                ->disableHydration()
                ->all();
            foreach ($linhas as $linha) {
                $porLancamento[(int)$linha['lancamento_id']] = ($porLancamento[(int)$linha['lancamento_id']] ?? 0) + (int)$linha['valor_centavos'];
                $principal = $categorias[(int)$linha['categoria_id']]->categoria_pai_id ?? (int)$linha['categoria_id'];
                $principais[(int)$linha['lancamento_id']][$principal] = ($principais[(int)$linha['lancamento_id']][$principal] ?? 0) + (int)$linha['valor_centavos'];
            }
        }
        /** @var array<int, \Financeiro\Model\Entity\Conta> $cartoes */
        $cartoes = $this->fetchTable('Financeiro.Contas')->find()->where(['Contas.tipo' => TipoConta::Cartao->value])->all()->indexBy('id')->toArray();
        $cartaoDe = [];
        if ($porLancamento !== [] && $cartoes !== []) {
            $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
                ->select(['lancamento_id', 'conta_id'])
                ->where(['LinhasLancamento.lancamento_id IN' => array_keys($porLancamento), 'LinhasLancamento.conta_id IN' => array_keys($cartoes)])
                ->disableHydration()
                ->all();
            foreach ($linhas as $linha) {
                $cartaoDe[(int)$linha['lancamento_id']] = (int)$linha['conta_id'];
            }
        }

        $conta = 0;
        $porCategoria = [];
        $porCartao = [];
        foreach ($porLancamento as $lancamento => $valor) {
            if (isset($cartaoDe[$lancamento])) {
                $porCartao[$cartaoDe[$lancamento]] = ($porCartao[$cartaoDe[$lancamento]] ?? 0) + $valor;
            } else {
                $conta += $valor;
                foreach ($principais[$lancamento] as $id => $parte) {
                    $porCategoria[$id] = ($porCategoria[$id] ?? 0) + $parte;
                }
            }
        }
        arsort($porCategoria);
        $aparencia = new ListaDeCategorias();
        $daConta = [];
        foreach ($porCategoria as $id => $valor) {
            $daConta[] = ['nome' => (string)$categorias[$id]->nome, 'valor' => $valor] + $aparencia->aparencia($categorias[$id]);
        }
        arsort($porCartao);
        // Dois cartões do mesmo banco aparecem pelo nome de cada um, para não ficarem iguais.
        $porBanco = array_count_values(array_map(fn(int $id): string => (string)$cartoes[$id]->banco, array_keys($porCartao)));
        $lista = [];
        foreach ($porCartao as $id => $valor) {
            $banco = Banco::tryFrom((string)$cartoes[$id]->banco);
            $repetido = $banco !== null && $porBanco[$banco->value] > 1;
            $lista[] = [
                'nome' => $banco === null || $repetido ? (string)$cartoes[$id]->nome : $banco->rotulo(),
                'cor' => Banco::cor($banco?->value),
                'valor' => $valor,
            ];
        }

        return ['conta' => $conta, 'categorias' => $daConta, 'cartoes' => $lista];
    }

    /**
     * Quanto os ajustes de saldo do mês mudaram as contas (a linha da categoria tem o sinal
     * contrário).
     */
    private function ajuste(Date $mes): int
    {
        $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::Ajuste->value,
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $mes->lastOfMonth(),
            ]))
            ->where(['LinhasLancamento.categoria_id IS NOT' => null]);

        return -(int)$query->select(['soma' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->disableHydration()
            ->first()['soma'];
    }

    /**
     * O dinheiro seu que saiu das contas no período sem ser despesa: as faturas pagas (as compras
     * delas já contaram no mês de cada uma) e o que foi aplicado, menos o resgatado.
     *
     * @return array{faturas: int, investido: int}
     */
    private function fora(Date $inicio, Date $fim): array
    {
        $contas = $this->fetchTable('Financeiro.Contas')->find()
            ->select(['Contas.id'])
            ->where(['Contas.tipo IN' => [TipoConta::Banco->value, TipoConta::Carteira->value]])
            ->all()
            ->extract('id')
            ->toList();
        if ($contas === []) {
            return ['faturas' => 0, 'investido' => 0];
        }
        $soma = function (TipoLancamento ...$tipos) use ($inicio, $fim, $contas): int {
            $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
                ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                    'Lancamentos.deleted_at IS' => null,
                    'Lancamentos.tipo IN' => array_column($tipos, 'value'),
                    'Lancamentos.data >=' => $inicio,
                    'Lancamentos.data <=' => $fim,
                ]))
                // A linha da pessoa guardada na conta tem o sinal trocado: tira a parte dela.
                ->where(['OR' => ['LinhasLancamento.conta_id IN' => $contas, 'LinhasLancamento.guardado_em_conta_id IN' => $contas]]);

            return -(int)$query->select(['soma' => $query->func()->sum('LinhasLancamento.valor_centavos')])
                ->disableHydration()
                ->first()['soma'];
        };

        return ['faturas' => $soma(TipoLancamento::PagamentoFatura), 'investido' => $soma(TipoLancamento::Aporte, TipoLancamento::Resgate)];
    }

    /**
     * @param list<int> $ids
     * @return array<int, \Financeiro\Model\Entity\Categoria>
     */
    private function categorias(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var array<int, \Financeiro\Model\Entity\Categoria> */
        return $this->fetchTable('Financeiro.Categorias')->find()->where(['Categorias.id IN' => $ids])->all()->indexBy('id')->toArray();
    }
}
