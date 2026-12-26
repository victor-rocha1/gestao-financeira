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
 * ajuste de saldo fica à parte: não conta como receita nem despesa. O investido (InvestidoNoPeriodo)
 * também não é despesa, mas sai da sobra: receitas − despesas − investido.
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
     *     meses: list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int, investido: int, sobra: int}>,
     *     frase: string,
     *     pagamento: array{conta: int, cartoes: list<array{nome: string, cor: string, valor: int}>},
     *     categorias: list<array{categoria: \Financeiro\Model\Entity\Categoria, valor: int, anterior: int}>,
     *     investimentos: list<array{nome: string, valor: int, anterior: int}>,
     *     maior: int,
     *     ajuste: int,
     *     fora: array{faturas: int, investido: int}
     * }
     *
     * `meses` vai de janeiro até o mês. `categorias`: as que gastaram no mês ou no anterior, da
     * maior para a menor; `investimentos`, igual, pela categoria do investimento; `maior` é a escala dos medidores. `anterior` é nulo no primeiro mês do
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
        $investimentos = [];
        foreach ((new InvestidoNoPeriodo())->porMes($anterior, $mes->lastOfMonth()) as $nome => $porMes) {
            $investimentos[] = ['nome' => (string)$nome, 'valor' => $porMes[$chave] ?? 0, 'anterior' => $porMes[$anterior->format('Y-m')] ?? 0];
        }
        usort($investimentos, fn(array $a, array $b): int => [$b['valor'], $b['anterior']] <=> [$a['valor'], $a['anterior']]);
        $ajuste = $this->ajuste($mes);

        return [
            'mes' => $mes,
            'anterior' => $anterior->lessThan(new Date(GravarLancamento::INICIO)) ? null : $anterior,
            'vazio' => $doMes['receitas'] === 0 && $doMes['despesas'] === 0 && $ajuste === 0 && array_filter([...array_column($itens, 'valor'), ...array_column($investimentos, 'valor')]) === [],
            'receitas' => $doMes['receitas'],
            'despesas' => $doMes['despesas'],
            'meses' => $meses,
            'frase' => self::frase($meses),
            'pagamento' => $this->pagamento($mes),
            'categorias' => $itens,
            'investimentos' => $investimentos,
            'maior' => max([0, ...array_column($itens, 'valor'), ...array_column($itens, 'anterior'), ...array_column($investimentos, 'valor'), ...array_column($investimentos, 'anterior')]),
            'ajuste' => $ajuste,
            'fora' => ['faturas' => $this->faturasPagas($mes, $mes->lastOfMonth()), 'investido' => $doMes['investido']],
        ];
    }

    /**
     * O ano (HU-30): os totais (a soma dos meses), os meses até hoje e as categorias com a
     * porcentagem do que foi gasto e investido, arredondada em cada uma.
     *
     * @return array{
     *     ano: int,
     *     vazio: bool,
     *     receitas: int,
     *     despesas: int,
     *     sobra: int,
     *     meses: list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int, investido: int, sobra: int}>,
     *     emAndamento: \Cake\I18n\Date|null,
     *     categorias: list<array{categoria: \Financeiro\Model\Entity\Categoria, valor: int, porcentagem: int}>,
     *     investimentos: list<array{nome: string, valor: int, porcentagem: int}>,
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
        $fim = $ultimo === 0 ? null : end($meses)['mes']->lastOfMonth();
        $investimentos = [];
        foreach ($fim === null ? [] : (new InvestidoNoPeriodo())->porMes(new Date("$ano-01-01"), $fim) as $nome => $porMes) {
            if (array_sum($porMes) !== 0) {
                $investimentos[] = ['nome' => (string)$nome, 'valor' => array_sum($porMes)];
            }
        }
        // Sobre o que as duas listas somam: a categoria que ficou negativa por um estorno (HU-36) e
        // o investimento que mais devolveu do que recebeu não entram. Arredonda meio para cima, sem float.
        $soma = array_sum(array_filter([...array_column($itens, 'valor'), ...array_column($investimentos, 'valor')], fn(int $valor): bool => $valor > 0));
        $comPorcentagem = fn(array $item): array => $item + ['porcentagem' => $item['valor'] <= 0 ? 0 : intdiv(200 * $item['valor'] + $soma, 2 * $soma)];
        $itens = array_map($comPorcentagem, $itens);
        $investimentos = array_map($comPorcentagem, $investimentos);
        usort($itens, fn(array $a, array $b): int => $b['valor'] <=> $a['valor']);
        usort($investimentos, fn(array $a, array $b): int => $b['valor'] <=> $a['valor']);

        return [
            'ano' => $ano,
            'vazio' => $receitas === 0 && $despesas === 0 && $gastos === [] && $investimentos === [],
            'receitas' => $receitas,
            'despesas' => $despesas,
            'sobra' => array_sum(array_column($meses, 'sobra')),
            'meses' => $meses,
            'emAndamento' => $ano === $this->hoje->year ? $this->hoje->firstOfMonth() : null,
            'categorias' => $itens,
            'investimentos' => $investimentos,
            'maior' => max([0, ...array_column($itens, 'valor'), ...array_column($investimentos, 'valor')]),
            'fora' => [
                'faturas' => $fim === null ? 0 : $this->faturasPagas(new Date("$ano-01-01"), $fim),
                'investido' => array_sum(array_column($meses, 'investido')),
            ],
        ];
    }

    /**
     * Receitas, despesas, investido e o que sobrou, de janeiro até o mês do ano.
     *
     * @return list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int, investido: int, sobra: int}>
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
        $investido = [];
        foreach ((new InvestidoNoPeriodo())->porMes($inicio, $fim) as $porMes) {
            foreach ($porMes as $mes => $valor) {
                $investido[$mes] = ($investido[$mes] ?? 0) + $valor;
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
            $doMes = ['receitas' => $receitas[$chave] ?? 0, 'despesas' => $despesas[$chave] ?? 0, 'investido' => $investido[$chave] ?? 0];
            $meses[] = ['mes' => $data] + $doMes + ['sobra' => $doMes['receitas'] - $doMes['despesas'] - $doMes['investido']];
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
     * De onde vem a sobra, para não parecer o saldo da conta nem a fatura contada duas vezes.
     *
     * @param array{faturas: int, investido: int, ...} $fora De doMes(), doAno() ou do resumo de Movimentações.
     */
    public static function explicacao(array $fora): string
    {
        $investido = match ($fora['investido'] <=> 0) {
            1 => ' e menos o que você investiu',
            -1 => ', mais o que você resgatou dos investimentos',
            default => '',
        };

        return "A sobra é receitas menos despesas$investido. Não é o saldo da conta."
            . ' Compra no cartão conta no mês em que foi feita, e a parcela no mês dela'
            . ($fora['faturas'] > 0 ? ': por isso a fatura paga (' . Formatador::formatarMoeda($fora['faturas']) . ') não desconta de novo.' : '.');
    }

    /**
     * "Sobrou dinheiro no fim do mês?". Mês sem receita, despesa nem investimento não conta.
     *
     * @param list<array{mes: \Cake\I18n\Date, receitas: int, despesas: int, investido: int, sobra: int}> $meses
     */
    private static function frase(array $meses): string
    {
        $contam = array_values(array_filter($meses, fn(array $mes): bool => $mes['receitas'] !== 0 || $mes['despesas'] !== 0 || $mes['investido'] !== 0));
        if ($contam === []) {
            return '';
        }
        $resultado = fn(array $mes): int => $mes['sobra'];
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
     * O dinheiro seu que pagou faturas no período. Não é despesa: cada compra conta no mês dela.
     */
    private function faturasPagas(Date $inicio, Date $fim): int
    {
        $contas = $this->fetchTable('Financeiro.Contas')->find()
            ->select(['Contas.id'])
            ->where(['Contas.tipo IN' => [TipoConta::Banco->value, TipoConta::Carteira->value]])
            ->all()
            ->extract('id')
            ->toList();
        if ($contas === []) {
            return 0;
        }
        $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::PagamentoFatura->value,
                'Lancamentos.data >=' => $inicio,
                'Lancamentos.data <=' => $fim,
            ]))
            // A linha da pessoa guardada na conta tem o sinal trocado: tira a parte dela.
            ->where(['OR' => ['LinhasLancamento.conta_id IN' => $contas, 'LinhasLancamento.guardado_em_conta_id IN' => $contas]]);

        return -(int)$query->select(['soma' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->disableHydration()
            ->first()['soma'];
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
