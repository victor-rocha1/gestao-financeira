<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\CorCategoria;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Model\Entity\LinhaLancamento;

/**
 * Movimentações do perfil aberto (HU-11): gastos, entradas, transferências, retiradas e ajustes
 * na mesma lista, do mais novo para o mais antigo, com os filtros de período (um mês ou o ano),
 * categoria (a principal leva as subcategorias), conta e busca, e o resumo do topo.
 *
 * Lê o período inteiro de uma vez (um ano de uso pessoal cabe com folga); a tela mostra por
 * partes. Lançamentos excluídos ficam de fora da lista e dos totais.
 */
final class ListaDeMovimentacoes
{
    use LocatorAwareTrait;

    /**
     * @var array<int, \Financeiro\Model\Entity\Conta>
     */
    private array $contas = [];

    /**
     * @var array<int, \Financeiro\Model\Entity\Categoria>
     */
    private array $categorias = [];

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * Os períodos para escolher: o ano e os meses até hoje, do mais novo para o mais antigo.
     *
     * @return array<string, string> Valor ("2027" ou "2027-05") => rótulo.
     */
    public static function periodos(Date $hoje): array
    {
        $primeiro = (int)substr(GravarLancamento::INICIO, 0, 4);
        $periodos = [];
        for ($ano = max($primeiro, $hoje->year); $ano >= $primeiro; $ano--) {
            $periodos[(string)$ano] = 'Ano de ' . $ano;
            $ultimo = $ano === $hoje->year ? $hoje->month : ($ano < $hoje->year ? 12 : 0);
            for ($mes = $ultimo; $mes >= 1; $mes--) {
                $periodos[sprintf('%d-%02d', $ano, $mes)] = Formatador::formatarMes($ano, $mes);
            }
        }

        return $periodos;
    }

    /**
     * @param array{periodo?: string|null, categoria?: int|null, conta?: int|null, busca?: string|null} $filtros
     * @return array{
     *     periodo: array{valor: string, rotulo: string, ano: int, mes: int|null},
     *     itens: list<array<string, mixed>>,
     *     resumo: array{receitas: int, despesas: int, retiradas: int, investido: int, faturas: int, sobra: int},
     *     temSobra: bool,
     *     retiradasDe: list<string>,
     *     categoria: array{nome: string, total: int, media: int, meses: array<int, int>}|null,
     *     temAlguma: bool
     * }
     *
     * `sobra`: receitas − despesas − investido (InvestidoNoPeriodo). `faturas`: as pagas, que não são
     * despesa de novo. `temSobra`: falso na conta de cartão ou de investimento, em que ela não diz nada.
     *
     * `retiradasDe`: as pessoas cujo dinheiro fica guardado na conta filtrada (HU-26). As
     * retiradas delas só aparecem no resumo dessa conta; sem conta escolhida, a lista é vazia.
     */
    public function listar(array $filtros): array
    {
        $periodo = $this->periodo((string)($filtros['periodo'] ?? ''));
        $this->contas = $this->fetchTable('Financeiro.Contas')->find()->all()->indexBy('id')->toArray();
        $this->categorias = $this->fetchTable('Financeiro.Categorias')->find()->all()->indexBy('id')->toArray();

        $daCategoria = $this->comSubcategorias($filtros['categoria'] ?? null);
        $conta = $filtros['conta'] ?? null;
        $busca = mb_strtolower(trim((string)($filtros['busca'] ?? '')));

        $itens = [];
        $resumo = ['receitas' => 0, 'despesas' => 0, 'retiradas' => 0, 'investido' => 0, 'faturas' => 0, 'sobra' => 0];
        $porMes = [];
        foreach ($this->lancamentos($periodo['inicio'], $periodo['fim']) as $lancamento) {
            $linhas = $lancamento->linhas;
            if ($conta !== null && !in_array($conta, array_column($this->linhasComoArray($linhas), 'conta_id'), true)) {
                continue;
            }
            if ($daCategoria !== [] && array_intersect($daCategoria, array_column($this->linhasComoArray($linhas), 'categoria_id')) === []) {
                continue;
            }
            $item = $this->item($lancamento);
            if ($busca !== '' && !$this->encontra($busca, $lancamento, $item)) {
                continue;
            }

            $total = $lancamento->valor_total_centavos;
            match ($item['grupo']) {
                'receita' => $resumo['receitas'] += $total,
                'gasto' => $resumo['despesas'] += $this->gastoNoPeriodo($lancamento, $periodo),
                'retirada' => $resumo['retiradas'] += $total,
                'investimento' => $resumo['investido'] += InvestidoNoPeriodo::parteSua($linhas, $this->contas, [TipoConta::Investimento]),
                'fatura' => $resumo['faturas'] -= InvestidoNoPeriodo::parteSua($linhas, $this->contas, TipoConta::comSaldo()),
                default => null,
            };
            $this->somarPorMes($porMes, $lancamento, $daCategoria, $periodo);
            unset($item['grupo']);
            $itens[] = $item;
        }
        // Parcelas de compras no cartão de antes do período que caem nele (D1): entram no gasto,
        // mas a compra aparece na lista só no mês em que foi feita.
        foreach ($this->parcelasAnteriores($periodo['inicio'], $periodo['fim']) as $lancamento) {
            $linhas = $this->linhasComoArray($lancamento->linhas);
            if ($conta !== null && !in_array($conta, array_column($linhas, 'conta_id'), true)) {
                continue;
            }
            if ($daCategoria !== [] && array_intersect($daCategoria, array_column($linhas, 'categoria_id')) === []) {
                continue;
            }
            if ($busca !== '' && !$this->encontra($busca, $lancamento, $this->item($lancamento))) {
                continue;
            }
            $resumo['despesas'] += $this->gastoNoPeriodo($lancamento, $periodo);
            $this->somarPorMes($porMes, $lancamento, $daCategoria, $periodo);
        }
        $resumo['sobra'] = $resumo['receitas'] - $resumo['despesas'] - $resumo['investido'];

        return [
            'periodo' => ['valor' => $periodo['valor'], 'rotulo' => $periodo['rotulo'], 'ano' => $periodo['ano'], 'mes' => $periodo['mes']],
            'itens' => $itens,
            'resumo' => $resumo,
            'temSobra' => $conta === null || in_array($this->contas[$conta]->tipo ?? null, array_column(TipoConta::comSaldo(), 'value'), true),
            'retiradasDe' => $conta === null ? [] : array_values(array_map(
                fn($pessoa): string => (string)$pessoa->nome,
                array_filter($this->contas, fn($outra): bool => $outra->tipo === TipoConta::Pessoa->value && $outra->guardado_em_conta_id === $conta),
            )),
            'categoria' => $daCategoria === [] ? null : $this->resumoDaCategoria((int)$filtros['categoria'], $periodo, $porMes),
            'temAlguma' => $this->fetchTable('Financeiro.Lancamentos')->exists(['Lancamentos.deleted_at IS' => null]),
        ];
    }

    /**
     * Uma movimentação aberta (HU-12): o item da lista, a categoria, o efeito de excluir em cada
     * conta e o histórico de alterações, do mais novo. Excluída ou de outro perfil: não encontrada.
     *
     * @return array{
     *     lancamento: \Financeiro\Model\Entity\Lancamento,
     *     item: array<string, mixed>,
     *     categoria: string|null,
     *     efeitos: list<array{conta: string, antes: int, depois: int}>,
     *     historico: list<array{titulo: string, quando: string}>
     * }
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function detalhe(int $id): array
    {
        $this->contas = $this->fetchTable('Financeiro.Contas')->find()->all()->indexBy('id')->toArray();
        $this->categorias = $this->fetchTable('Financeiro.Categorias')->find()->all()->indexBy('id')->toArray();
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where(['Lancamentos.id' => $id, 'Lancamentos.deleted_at IS' => null])
            ->firstOrFail();

        $categoria = null;
        $efeitos = [];
        $saldos = new SaldosDasContas();
        foreach ($lancamento->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $daLinha = $this->categorias[$linha->categoria_id] ?? null;
                $principal = $daLinha?->categoria_pai_id === null ? $daLinha : ($this->categorias[$daLinha->categoria_pai_id] ?? $daLinha);
                $categoria = $principal?->nome;
            } elseif (isset($this->contas[$linha->conta_id]) && in_array($this->contas[$linha->conta_id]->tipo, array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo()), true)) {
                $antes = $saldos->saldoDe($linha->conta_id);
                $efeitos[] = ['conta' => $this->contas[$linha->conta_id]->nome, 'antes' => $antes, 'depois' => $antes - $linha->valor_centavos];
            }
        }

        $nomes = ['criou' => 'Lançado', 'editou' => 'Alterado', 'excluiu' => 'Excluído', 'desfez' => 'Desfeito'];
        $historico = [];
        $registros = $this->fetchTable('Financeiro.HistoricoAlteracoes')->find()
            ->where(['HistoricoAlteracoes.entidade' => 'lancamentos', 'HistoricoAlteracoes.entidade_id' => $id])
            ->orderBy(['HistoricoAlteracoes.id' => 'DESC'])
            ->all();
        foreach ($registros as $registro) {
            $quando = $registro->get('criado_em')->setTimezone('America/Sao_Paulo');
            $quando = Formatador::formatarData(new Date($quando->format('Y-m-d'))) . ', ' . $quando->format('H:i');
            // A edição diz o que mudou, uma linha por mudança (HU-36).
            $titulos = $registro->get('acao') === 'editou' && is_array($registro->get('antes')) && is_array($registro->get('depois'))
                ? $this->mudancas($registro->get('antes'), $registro->get('depois'))
                : [];
            foreach ($titulos === [] ? [$nomes[$registro->get('acao')] ?? (string)$registro->get('acao')] : $titulos as $titulo) {
                $historico[] = ['titulo' => $titulo, 'quando' => $quando];
            }
        }
        $item = $this->item($lancamento);
        unset($item['grupo']);

        return ['lancamento' => $lancamento, 'item' => $item, 'categoria' => $categoria, 'efeitos' => $efeitos, 'historico' => $historico];
    }

    /**
     * O que uma edição mudou, como no Figma (Co-movimentac-a-o-detalhes): "Valor alterado de
     * R$ 82,00 para R$ 90,00", "Descrição adicionada". Usa os retratos do histórico.
     *
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $depois
     * @return list<string>
     */
    private function mudancas(array $antes, array $depois): array
    {
        $moeda = fn(mixed $centavos): string => Formatador::formatarMoeda((int)$centavos);
        $mudou = [];
        if ($antes['valor_total_centavos'] !== $depois['valor_total_centavos']) {
            $mudou[] = sprintf('Valor alterado de %s para %s', $moeda($antes['valor_total_centavos']), $moeda($depois['valor_total_centavos']));
        }
        if ($antes['data'] !== $depois['data']) {
            $mudou[] = sprintf('Data alterada de %s para %s', Formatador::formatarData(new Date($antes['data'])), Formatador::formatarData(new Date($depois['data'])));
        }
        $mudou[] = match (true) {
            $antes['descricao'] === $depois['descricao'] => null,
            $antes['descricao'] === null => 'Descrição adicionada',
            $depois['descricao'] === null => 'Descrição removida',
            default => 'Descrição alterada',
        };
        if ($antes['parcelas'] !== $depois['parcelas']) {
            $mudou[] = sprintf('Parcelas alteradas de %dx para %dx', $antes['parcelas'], $depois['parcelas']);
        }
        // Mover a compra (HU-36): as mesmas parcelas em outras faturas.
        $faturas = fn(array $retrato): array => array_column(array_filter($retrato['linhas'], fn(array $linha): bool => ($linha['fatura_id'] ?? null) !== null), 'fatura_id', 'parcela');
        if ($antes['parcelas'] === $depois['parcelas'] && $faturas($antes) !== $faturas($depois)) {
            $mudou[] = 'Movida para outra fatura';
        }
        $nomeDaConta = fn(int $id): string => $this->contas[$id]->nome ?? 'Conta';
        $nomeDaCategoria = fn(int $id): string => $this->categorias[$id]->nome ?? 'Categoria';
        $daPessoa = fn(array $linha): bool => $linha['conta_id'] !== null
            && ($this->contas[$linha['conta_id']]->tipo ?? null) === TipoConta::Pessoa->value;
        $daConta = fn(int $sinal): callable => fn(array $linha): bool => $linha['conta_id'] !== null
            && !$daPessoa($linha)
            && $linha['valor_centavos'] * $sinal > 0;
        // Com conta dos dois lados (a transferência, a aplicação), origem e destino.
        $doisLados = array_filter($depois['linhas'], $daConta(-1)) !== [] && array_filter($depois['linhas'], $daConta(1)) !== [];
        $partes = [
            [$doisLados ? 'Origem alterada de %s para %s' : 'Conta alterada de %s para %s', $daConta(-1), 'conta_id', $nomeDaConta, null],
            [$doisLados ? 'Destino alterado de %s para %s' : 'Conta alterada de %s para %s', $daConta(1), 'conta_id', $nomeDaConta, null],
            ['Categoria alterada de %s para %s', fn(array $linha): bool => $linha['categoria_id'] !== null, 'categoria_id', $nomeDaCategoria, null],
            ['De quem é alterado de %s para %s', $daPessoa, 'conta_id', $nomeDaConta, 'Meu'],
        ];
        foreach ($partes as [$frase, $filtro, $campo, $nome, $vazio]) {
            $ids = fn(array $retrato): array => array_values(array_unique(array_map(
                fn(array $linha): int => (int)$linha[$campo],
                array_filter($retrato['linhas'], $filtro),
            )));
            $eram = $ids($antes);
            $sao = $ids($depois);
            sort($eram);
            sort($sao);
            if ($eram === $sao) {
                continue;
            }
            $lista = fn(array $de): string => $de === [] ? (string)$vazio : implode(' e ', array_map($nome, $de));
            if ($vazio === null && ($eram === [] || $sao === [])) {
                continue;
            }
            $mudou[] = sprintf($frase, $lista($eram), $lista($sao));
        }

        // A parte da pessoa num gasto dividido (HU-36), quando só o valor dela mudou.
        $parte = fn(array $retrato): array => array_reduce(
            array_filter($retrato['linhas'], fn(array $linha): bool => $daPessoa($linha) && $linha['guardado_em_conta_id'] === null),
            fn(array $soma, array $linha): array => [$linha['conta_id'] => ($soma[$linha['conta_id']] ?? 0) + $linha['valor_centavos']] + $soma,
            [],
        );
        $eraDela = $parte($antes);
        $eDela = $parte($depois);
        if (count($eDela) === 1 && array_keys($eraDela) === array_keys($eDela) && $eraDela !== $eDela) {
            $mudou[] = sprintf('Parte de %s alterada de %s para %s', $nomeDaConta((int)key($eDela)), $moeda(current($eraDela)), $moeda(current($eDela)));
        }

        return array_values(array_filter($mudou));
    }

    /**
     * Extrato de uma conta no mês (HU-13): entradas e retiradas separadas, com o total de cada
     * bloco, de quem é cada linha (sua ou da pessoa cujo dinheiro está guardado na conta), o
     * saldo no começo e no fim do mês (começo + entradas - retiradas = fim) e de quem é o saldo.
     * Mês fora do sistema (antes de 2027 ou depois de hoje): o mês de hoje. Conta sem saldo
     * (pessoa, patrimônio) ou de outro perfil: não encontrada.
     *
     * @return array{
     *     conta: \Financeiro\Model\Entity\Conta,
     *     periodo: array{valor: string, rotulo: string, anterior: string|null, proximo: string|null},
     *     entradas: list<array<string, mixed>>,
     *     retiradas: list<array<string, mixed>>,
     *     totalEntradas: int,
     *     totalRetiradas: int,
     *     saldoInicio: int,
     *     saldoFim: int,
     *     donos: list<array{nome: string|null, entrou: int, saiu: int, saldo: int}>
     * }
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function extrato(int $contaId, string $mes): array
    {
        $this->contas = $this->fetchTable('Financeiro.Contas')->find()->all()->indexBy('id')->toArray();
        $this->categorias = $this->fetchTable('Financeiro.Categorias')->find()->all()->indexBy('id')->toArray();
        $conta = $this->contas[$contaId] ?? null;
        $comSaldo = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo());
        if ($conta === null || !in_array($conta->tipo, $comSaldo, true)) {
            throw new RecordNotFoundException('Conta não encontrada.');
        }

        $primeiro = new Date(GravarLancamento::INICIO);
        $periodo = $this->periodo(preg_match('/^\d{4}-\d{2}$/', $mes) ? $mes : '');
        if ($periodo['inicio']->lessThan($primeiro) || $periodo['inicio']->greaterThan($this->hoje)) {
            $periodo = $this->periodo('');
        }
        $inicio = $periodo['inicio'];

        $entradas = [];
        $retiradas = [];
        $donos = [null => ['nome' => null, 'entrou' => 0, 'saiu' => 0, 'saldo' => 0]];
        foreach ($this->lancamentos($inicio, $periodo['fim']) as $lancamento) {
            $valor = 0;
            // Quanto do valor é de cada pessoa: a linha dela é negativa quando o dinheiro entra.
            $delas = [];
            foreach ($lancamento->linhas as $linha) {
                if ($linha->conta_id === $contaId) {
                    $valor += $linha->valor_centavos;
                } elseif ($linha->guardado_em_conta_id === $contaId) {
                    $nome = $this->contas[$linha->conta_id]->nome ?? '';
                    $delas[$nome] = ($delas[$nome] ?? 0) - $linha->valor_centavos;
                }
            }
            if ($valor === 0) {
                continue;
            }
            $item = $this->item($lancamento);
            $seu = $valor - array_sum($delas);
            $dono = $delas !== [] && $seu === 0 ? array_key_first($delas) : null;
            $detalhe = Formatador::formatarData($lancamento->data) . match (true) {
                $delas === [] => ', seu',
                $dono !== null => ', dela',
                // Aplicação ou resgate com parte dela (HU-25).
                default => sprintf(', %s seus e %s dela', Formatador::formatarMoeda(abs($seu)), Formatador::formatarMoeda(abs(array_sum($delas)))),
            };
            $item = [
                'detalhe' => $lancamento->descricao === null ? $detalhe : "$detalhe. {$lancamento->descricao}",
                'valor' => $valor,
                'neutro' => false,
                'marca' => $dono,
            ] + $item;
            unset($item['grupo']);
            if ($valor > 0) {
                $entradas[] = $item;
            } else {
                $retiradas[] = $item;
            }
            foreach ([null => $seu] + $delas as $nome => $parte) {
                $donos[$nome] ??= ['nome' => $nome, 'entrou' => 0, 'saiu' => 0, 'saldo' => 0];
                $donos[$nome][$parte > 0 ? 'entrou' : 'saiu'] += abs($parte);
            }
        }

        $totalEntradas = array_sum(array_column($entradas, 'valor'));
        $totalRetiradas = -array_sum(array_column($retiradas, 'valor'));
        $saldoInicio = $this->saldoAntes($contaId, $inicio);
        $saldoFim = $saldoInicio + $totalEntradas - $totalRetiradas;

        // O que é de cada pessoa na conta no fim do mês; o resto é seu.
        $dasPessoas = 0;
        foreach ($this->guardadoAte($contaId, $periodo['fim']) as $pessoa => $valor) {
            $nome = $this->contas[$pessoa]->nome ?? null;
            if ($nome === null || ($valor === 0 && !isset($donos[$nome]))) {
                continue;
            }
            $donos[$nome] ??= ['nome' => $nome, 'entrou' => 0, 'saiu' => 0, 'saldo' => 0];
            $donos[$nome]['saldo'] = $valor;
            $dasPessoas += $valor;
        }
        $donos[null]['saldo'] = $saldoFim - $dasPessoas;

        return [
            'conta' => $conta,
            'periodo' => [
                'valor' => $periodo['valor'],
                'rotulo' => $periodo['rotulo'],
                'anterior' => $inicio->greaterThan($primeiro) ? $inicio->subMonths(1)->format('Y-m') : null,
                'proximo' => $periodo['fim']->lessThan($this->hoje) ? $inicio->addMonths(1)->format('Y-m') : null,
            ],
            'entradas' => $entradas,
            'retiradas' => $retiradas,
            'totalEntradas' => $totalEntradas,
            'totalRetiradas' => $totalRetiradas,
            'saldoInicio' => $saldoInicio,
            'saldoFim' => $saldoFim,
            'donos' => array_values($donos),
        ];
    }

    /**
     * O saldo da conta antes da data: as linhas dos lançamentos não excluídos.
     */
    private function saldoAntes(int $contaId, Date $data): int
    {
        $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.data <' => $data,
            ]))
            ->where(['LinhasLancamento.conta_id' => $contaId]);

        return (int)$query->select(['soma' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->disableHydration()
            ->first()['soma'];
    }

    /**
     * O dinheiro de cada pessoa guardado na conta até a data (a linha da pessoa é negativa
     * quando o dinheiro dela entra na conta).
     *
     * @return array<int, int> Conta da pessoa => valor.
     */
    private function guardadoAte(int $contaId, Date $data): array
    {
        $query = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.data <=' => $data,
            ]))
            ->where(['LinhasLancamento.guardado_em_conta_id' => $contaId]);
        $resultado = $query
            ->select(['pessoa' => 'LinhasLancamento.conta_id', 'valor' => $query->func()->sum('LinhasLancamento.valor_centavos')])
            ->groupBy(['LinhasLancamento.conta_id'])
            ->disableHydration()
            ->all();

        $guardado = [];
        foreach ($resultado as $linha) {
            $guardado[(int)$linha['pessoa']] = -(int)$linha['valor'];
        }

        return $guardado;
    }

    /**
     * "2027" (o ano) ou "2027-05" (o mês). Fora disso, ou antes do sistema, o mês de hoje.
     *
     * @return array{valor: string, rotulo: string, ano: int, mes: int|null, inicio: \Cake\I18n\Date, fim: \Cake\I18n\Date}
     */
    private function periodo(string $valor): array
    {
        $ano = $this->hoje->year;
        $mes = $this->hoje->month;
        $menor = (int)substr(GravarLancamento::INICIO, 0, 4) - 1;
        if (preg_match('/^(\d{4})(?:-(\d{2}))?$/', $valor, $partes) && (int)$partes[1] >= $menor && (int)$partes[1] <= max($ano, $menor + 1)) {
            $escolhido = isset($partes[2]) ? (int)$partes[2] : null;
            if ($escolhido === null || ($escolhido >= 1 && $escolhido <= 12)) {
                $ano = (int)$partes[1];
                $mes = $escolhido;
            }
        }
        if ($mes === null) {
            return [
                'valor' => (string)$ano,
                'rotulo' => 'Ano de ' . $ano,
                'ano' => $ano,
                'mes' => null,
                'inicio' => new Date("$ano-01-01"),
                'fim' => new Date("$ano-12-31"),
            ];
        }
        $inicio = new Date(sprintf('%d-%02d-01', $ano, $mes));

        return [
            'valor' => $inicio->format('Y-m'),
            'rotulo' => Formatador::formatarMes($ano, $mes),
            'ano' => $ano,
            'mes' => $mes,
            'inicio' => $inicio,
            'fim' => $inicio->lastOfMonth(),
        ];
    }

    /**
     * @return list<\Financeiro\Model\Entity\Lancamento>
     */
    private function lancamentos(Date $inicio, Date $fim): array
    {
        /** @var list<\Financeiro\Model\Entity\Lancamento> */
        return $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.data >=' => $inicio,
                'Lancamentos.data <=' => $fim,
            ])
            ->orderBy(['Lancamentos.data' => 'DESC', 'Lancamentos.id' => 'DESC'])
            ->all()
            ->toList();
    }

    /**
     * Compras no cartão feitas antes do período com parcela dentro dele.
     *
     * @return list<\Financeiro\Model\Entity\Lancamento>
     */
    private function parcelasAnteriores(Date $inicio, Date $fim): array
    {
        /** @var list<\Financeiro\Model\Entity\Lancamento> */
        return $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::CompraCartao->value,
                'Lancamentos.data <' => $inicio,
            ])
            ->matching('Linhas', fn(SelectQuery $linhas) => $linhas->where([
                'Linhas.competencia >=' => $inicio,
                'Linhas.competencia <=' => $fim,
            ]))
            ->distinct(['Lancamentos.id'])
            ->all()
            ->toList();
    }

    /**
     * O gasto do lançamento que cai no período: as linhas das categorias de gasto com a
     * competência dentro dele (D1). No gasto com conta, é o total; na compra parcelada, as
     * parcelas do período.
     *
     * @param array{inicio: \Cake\I18n\Date, fim: \Cake\I18n\Date} $periodo
     */
    private function gastoNoPeriodo(Lancamento $lancamento, array $periodo): int
    {
        $soma = 0;
        foreach ($lancamento->linhas as $linha) {
            if ($this->naCompetencia($linha, $periodo) && ($this->categorias[$linha->categoria_id]->grupo ?? null) === 'gasto') {
                $soma += $linha->valor_centavos;
            }
        }

        return $soma;
    }

    /**
     * Soma, mês a mês, o que as linhas das categorias filtradas puseram no período (o gasto
     * soma, o resto subtrai), pelo mês da competência.
     *
     * @param array<int, int> $porMes
     * @param list<int> $daCategoria
     * @param array{inicio: \Cake\I18n\Date, fim: \Cake\I18n\Date} $periodo
     */
    private function somarPorMes(array &$porMes, Lancamento $lancamento, array $daCategoria, array $periodo): void
    {
        foreach ($lancamento->linhas as $linha) {
            if (!in_array($linha->categoria_id, $daCategoria, true) || !$this->naCompetencia($linha, $periodo)) {
                continue;
            }
            $mes = ($linha->competencia ?? $lancamento->data)->month;
            $sinal = $this->categorias[$linha->categoria_id]->grupo === 'gasto' ? 1 : -1;
            $porMes[$mes] = ($porMes[$mes] ?? 0) + $sinal * $linha->valor_centavos;
        }
    }

    /**
     * Se a linha de categoria tem a competência no período e não no futuro: no ano corrente,
     * as parcelas dos meses que ainda vêm ficam de fora.
     *
     * @param array{inicio: \Cake\I18n\Date, fim: \Cake\I18n\Date} $periodo
     */
    private function naCompetencia(LinhaLancamento $linha, array $periodo): bool
    {
        return $linha->categoria_id !== null
            && $linha->competencia !== null
            && !$linha->competencia->lessThan($periodo['inicio'])
            && !$linha->competencia->greaterThan($periodo['fim'])
            && !$linha->competencia->greaterThan($this->hoje);
    }

    /**
     * A categoria escolhida e, se for principal, as subcategorias dela.
     *
     * @return list<int>
     */
    private function comSubcategorias(mixed $id): array
    {
        if (!is_int($id) || !isset($this->categorias[$id])) {
            return [];
        }
        $ids = [$id];
        foreach ($this->categorias as $categoria) {
            if ($categoria->categoria_pai_id === $id) {
                $ids[] = $categoria->id;
            }
        }

        return $ids;
    }

    /**
     * @param iterable<\Financeiro\Model\Entity\LinhaLancamento> $linhas
     * @return list<array{conta_id: int|null, categoria_id: int|null}>
     */
    private function linhasComoArray(iterable $linhas): array
    {
        $lista = [];
        foreach ($linhas as $linha) {
            $lista[] = ['conta_id' => $linha->conta_id, 'categoria_id' => $linha->categoria_id];
        }

        return $lista;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function encontra(string $busca, Lancamento $lancamento, array $item): bool
    {
        $valor = Dinheiro::deTexto($busca);
        if ($valor !== null && $valor === $lancamento->valor_total_centavos) {
            return true;
        }
        foreach ([$lancamento->descricao, $item['titulo'], $item['detalhe']] as $texto) {
            if ($texto !== null && str_contains(mb_strtolower($texto), $busca)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Como o lançamento aparece na lista. `grupo` diz em que total do resumo ele entra. `marca`
     * é a pessoa dona do dinheiro; quando só parte é dela (investimento, HU-25), `parte` diz
     * quanto e de quem.
     *
     * @return array<string, mixed>
     */
    private function item(Lancamento $lancamento): array
    {
        $descricao = $lancamento->descricao;
        $total = $lancamento->valor_total_centavos;
        $categoria = null;
        $contas = [];
        $pessoa = null;
        // Quanto entrou e quanto saiu do dinheiro de cada pessoa.
        $delas = [];
        foreach ($lancamento->linhas as $linha) {
            if ($linha->categoria_id !== null) {
                $categoria = $this->categorias[$linha->categoria_id] ?? null;
            } elseif (($this->contas[$linha->conta_id]->tipo ?? null) === TipoConta::Pessoa->value) {
                $pessoa = $this->contas[$linha->conta_id];
                $delas[$pessoa->nome] ??= ['entrou' => 0, 'saiu' => 0];
                $delas[$pessoa->nome][$linha->valor_centavos < 0 ? 'entrou' : 'saiu'] += abs($linha->valor_centavos);
            } else {
                $contas[] = $linha;
            }
        }
        $nomeDa = fn($linha): string => $this->contas[$linha->conta_id]->nome ?? '';
        $saiu = array_values(array_filter($contas, fn($linha): bool => $linha->valor_centavos < 0));
        $entrou = array_values(array_filter($contas, fn($linha): bool => $linha->valor_centavos > 0));
        $deUmaParaOutra = $saiu !== [] && $entrou !== [] ? $nomeDa($saiu[0]) . ' para ' . $nomeDa($entrou[0]) : null;
        $comDescricao = fn(string $tipo): string => $descricao === null ? $tipo : "$tipo. $descricao";
        $delas = array_map(max(...), $delas);
        $deInvestimento = in_array($lancamento->tipo, [TipoLancamento::Aporte->value, TipoLancamento::Resgate->value, TipoLancamento::Rendimento->value], true);
        $parte = $deInvestimento && $delas !== [] && (count($delas) > 1 || current($delas) < $total)
            ? implode(' e ', array_map(fn(string $nome): string => Formatador::formatarMoeda($delas[$nome]) . " de $nome", array_keys($delas)))
            : null;
        $comParte = fn(string $tipo): string => $comDescricao($parte === null ? $tipo : "$tipo, com $parte");

        $item = [
            'id' => $lancamento->id,
            'data' => $lancamento->data,
            'titulo' => $descricao ?? 'Movimentação',
            'detalhe' => '',
            'conta' => $contas === [] ? '' : $nomeDa($contas[0]),
            'valor' => $total,
            'neutro' => false,
            // O dinheiro que foi para um investimento: o valor aparece em amarelo.
            'aplicacao' => false,
            'marca' => $parte === null ? $pessoa?->nome : null,
            'parte' => $parte,
            'icone' => 'arrows-left-right',
            'cor' => 'azul',
            'grupo' => null,
        ];

        switch ($lancamento->tipo) {
            case TipoLancamento::Gasto->value:
            case TipoLancamento::CompraCartao->value:
                $principal = $categoria?->categoria_pai_id === null ? null : ($this->categorias[$categoria->categoria_pai_id] ?? null);
                $aparencia = $principal ?? $categoria;
                // Compra no cartão: a conta é o cartão; parcelada, o detalhe diz em quantas vezes.
                $tipo = ($principal->nome ?? 'Gasto') . ($lancamento->parcelas > 1 ? ", em {$lancamento->parcelas}x" : '');
                // Dividido com uma pessoa (HU-36): é seu, com a parte dela, que ela deve.
                $dividido = $pessoa === null ? null : Formatador::formatarMoeda($delas[$pessoa->nome] ?? 0) . ' de ' . $pessoa->nome;

                return [
                    'marca' => null,
                    'parte' => $dividido,
                    'titulo' => $categoria->nome ?? 'Gasto',
                    'detalhe' => $comDescricao($tipo),
                    'valor' => -$total,
                    'icone' => $aparencia?->icone ?? 'tag',
                    'cor' => (CorCategoria::tryFrom((string)$aparencia?->cor) ?? CorCategoria::Cinza)->value,
                    'grupo' => 'gasto',
                ] + $item;
            case TipoLancamento::Estorno->value:
            case TipoLancamento::Reembolso->value:
                // HU-36: o estorno e o reembolso de um gasto seu abatem a categoria (não são
                // receita); o reembolso de uma pessoa abate o que ela deve.
                $estorno = $lancamento->tipo === TipoLancamento::Estorno->value;
                $nome = $estorno ? 'Estorno' : 'Reembolso';
                if ($categoria !== null) {
                    return [
                        'titulo' => $descricao ?? $nome,
                        'detalhe' => "$nome. " . $categoria->nome,
                        'icone' => 'arrow-u-up-left',
                        'cor' => 'petroleo',
                        'grupo' => 'gasto',
                    ] + $item;
                }

                return [
                    'titulo' => $descricao ?? ($pessoa === null ? 'Reembolso' : "{$pessoa->nome} devolveu"),
                    'detalhe' => 'Reembolso',
                    'marca' => null,
                    'icone' => 'arrow-u-up-left',
                    'cor' => 'petroleo',
                ] + $item;
            case TipoLancamento::Receita->value:
                return [
                    'titulo' => $categoria->nome ?? 'Entrada',
                    'detalhe' => $comDescricao('Entrada'),
                    'icone' => 'arrow-up',
                    'cor' => 'petroleo',
                    'grupo' => 'receita',
                ] + $item;
            case TipoLancamento::MovimentoTerceiro->value:
                $nome = $pessoa->nome ?? 'pessoa';
                if ($deUmaParaOutra !== null) {
                    return ['titulo' => $descricao ?? 'Saque', 'detalhe' => 'Transferência', 'conta' => $deUmaParaOutra, 'neutro' => true] + $item;
                }
                if ($entrou !== []) {
                    return [
                        'titulo' => $descricao ?? "Depósito de $nome",
                        'detalhe' => 'Entrada',
                        'icone' => 'arrow-up',
                        'cor' => 'petroleo',
                    ] + $item;
                }

                return [
                    'titulo' => "Retirada de $nome",
                    'detalhe' => $comDescricao('Retirada'),
                    'valor' => -$total,
                    'icone' => 'arrow-down',
                    'cor' => 'rosa',
                    'grupo' => 'retirada',
                ] + $item;
            case TipoLancamento::RetiradaSocio->value:
            case TipoLancamento::AporteSocio->value:
                // Retirada e aporte do sócio (HU-33): cada perfil vê o seu lado. A conta que aparece
                // é a do banco (a outra é a do sócio). Não é gasto nem receita da empresa; no
                // Pessoal, a retirada entra como a entrada da categoria "Retirada da ...".
                $comSaldo = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo());
                $banco = current(array_filter($contas, fn($linha): bool => in_array($this->contas[$linha->conta_id]->tipo ?? null, $comSaldo, true))) ?: null;
                $entrouNoBanco = $banco !== null && $banco->valor_centavos > 0;
                $retirada = $lancamento->tipo === TipoLancamento::RetiradaSocio->value;
                if ($retirada && $categoria !== null) {
                    return [
                        'titulo' => $categoria->nome,
                        'detalhe' => $comDescricao('Entrada'),
                        'conta' => $banco === null ? $item['conta'] : $nomeDa($banco),
                        'icone' => 'arrow-up',
                        'cor' => 'petroleo',
                        'grupo' => 'receita',
                    ] + $item;
                }

                return [
                    'titulo' => $retirada ? 'Retirada do sócio' : 'Aporte do sócio',
                    'detalhe' => $comDescricao($retirada ? 'Retirada' : 'Aporte'),
                    'conta' => $banco === null ? $item['conta'] : $nomeDa($banco),
                    'valor' => $entrouNoBanco ? $total : -$total,
                    'icone' => $entrouNoBanco ? 'arrow-up' : 'arrow-down',
                    'cor' => $entrouNoBanco ? 'petroleo' : 'rosa',
                    'grupo' => $retirada ? 'retirada' : null,
                ] + $item;
            case TipoLancamento::Transferencia->value:
                return [
                    'titulo' => $descricao ?? 'Entre suas contas',
                    'detalhe' => 'Transferência',
                    'conta' => $deUmaParaOutra ?? $item['conta'],
                    'neutro' => true,
                ] + $item;
            case TipoLancamento::Aporte->value:
            case TipoLancamento::Resgate->value:
                // Aplicar e resgatar (HU-24) não são gasto nem receita: contam à parte, como investido.
                return [
                    'titulo' => $lancamento->tipo === TipoLancamento::Resgate->value ? 'Resgate' : 'Aplicação',
                    'detalhe' => $comParte('Investimento'),
                    'conta' => $deUmaParaOutra ?? $item['conta'],
                    'neutro' => true,
                    'aplicacao' => $lancamento->tipo === TipoLancamento::Aporte->value,
                    'icone' => 'piggy-bank',
                    'cor' => 'investimento',
                    'grupo' => 'investimento',
                ] + $item;
            case TipoLancamento::PagamentoFatura->value:
                // Pagamento (HU-18): da conta para o cartão, não é gasto. O valor é o que saiu
                // da conta; restante e juros só mexem nas faturas (os juros contam como gasto
                // pela linha da categoria).
                $daConta = array_filter($saiu, fn($linha): bool => ($this->contas[$linha->conta_id]->tipo ?? null) !== TipoConta::Cartao->value);
                $pago = -Dinheiro::somar(0, ...array_map(fn($linha): int => $linha->valor_centavos, $daConta));
                $juros = $categoria === null ? '' : ', com juros';

                return [
                    'titulo' => 'Pagamento da fatura',
                    'detalhe' => ($descricao ?? 'Fatura do cartão') . $juros,
                    'conta' => $deUmaParaOutra ?? $item['conta'],
                    'valor' => $pago,
                    'neutro' => true,
                    'icone' => 'credit-card',
                    'grupo' => 'fatura',
                ] + $item;
            case TipoLancamento::Ajuste->value:
                return [
                    'titulo' => 'Ajuste de saldo',
                    'detalhe' => $descricao ?? 'Ajuste',
                    'valor' => $contas === [] ? $total : $contas[0]->valor_centavos,
                    'icone' => 'scales',
                    'cor' => 'cinza',
                ] + $item;
            case TipoLancamento::Rendimento->value:
                // O saldo de um investimento atualizado (HU-23): muda o patrimônio, mas não é
                // receita. Pode ser de mais de uma aplicação da mesma categoria.
                return [
                    'titulo' => 'Rendimento',
                    'detalhe' => $comParte('Saldo atualizado'),
                    'conta' => implode(', ', array_map($nomeDa, $contas)),
                    'valor' => Dinheiro::somar(0, ...array_map(fn($linha): int => $linha->valor_centavos, $contas)),
                    'icone' => 'trend-up',
                    'cor' => 'verde',
                ] + $item;
            case TipoLancamento::Abertura->value:
                $comSaldo = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo());
                $daConta = current(array_filter($saiu, fn($linha): bool => in_array($this->contas[$linha->conta_id]->tipo ?? null, $comSaldo, true))) ?: null;
                // Investimento que já estava no saldo digitado da conta (HU-32): só mudou de lugar.
                if ($daConta !== null && $entrou !== []) {
                    return [
                        'titulo' => 'Investido em ' . $nomeDa($entrou[0]),
                        'detalhe' => 'Abertura',
                        'conta' => $nomeDa($daConta) . ' para ' . $nomeDa($entrou[0]),
                        'valor' => $entrou[0]->valor_centavos,
                        'neutro' => true,
                        'aplicacao' => true,
                    ] + $item;
                }

                return [
                    'titulo' => 'Saldo de abertura',
                    'detalhe' => $comDescricao('Abertura'),
                    'valor' => $contas === [] ? $total : $contas[0]->valor_centavos,
                    'icone' => 'flag',
                    'cor' => 'cinza',
                ] + $item;
        }

        return ['detalhe' => $lancamento->tipo, 'neutro' => true] + $item;
    }

    /**
     * Total da categoria no período, a média por mês e o valor de cada mês (do mais novo).
     *
     * @param array{ano: int, mes: int|null} $periodo
     * @param array<int, int> $porMes
     * @return array{nome: string, total: int, media: int, meses: array<int, int>}
     */
    private function resumoDaCategoria(int $id, array $periodo, array $porMes): array
    {
        if ($periodo['mes'] !== null) {
            $meses = [$periodo['mes']];
        } else {
            $ultimo = $periodo['ano'] === $this->hoje->year ? $this->hoje->month : 12;
            $meses = range($ultimo, 1);
        }
        $valores = [];
        foreach ($meses as $mes) {
            $valores[$mes] = $porMes[$mes] ?? 0;
        }
        $total = array_sum($valores);

        return [
            'nome' => $this->categorias[$id]->nome,
            'total' => $total,
            'media' => intdiv($total, count($valores)),
            'meses' => $valores,
        ];
    }
}
