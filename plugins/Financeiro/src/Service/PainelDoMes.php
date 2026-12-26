<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;

/**
 * O resumo do mês no Início do Pessoal (HU-35 D2; Figma: Co-dashboard), no perfil aberto: os
 * gastos do mês, cada cartão e cada banco, os investimentos, os próximos vencimentos, "Onde mais
 * gastei" e o patrimônio. Só o seu: o dinheiro de outras pessoas fica nas telas de cada conta.
 * O dinheiro livre é da CalculadoraDinheiroLivre.
 */
final class PainelDoMes
{
    use LocatorAwareTrait;

    /**
     * Quantos vencimentos e quantas categorias o Início mostra.
     */
    public const PROXIMOS = 6;

    public const CATEGORIAS = 8;

    /**
     * O orçamento do mês, lido uma vez para os gastos e para "Onde mais gastei".
     *
     * @var array<string, mixed>|null
     */
    private ?array $orcamento = null;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @return array<string, mixed>
     */
    private function orcamento(): array
    {
        return $this->orcamento ??= (new OrcamentoDoMes($this->hoje))->ler($this->hoje->firstOfMonth());
    }

    /**
     * Os gastos do mês (Figma: "Seus gastos em maio"): o total, o orçamento, o que saiu da conta e
     * o que foi no crédito de cada cartão; as receitas do mês; e o investido, à parte dos gastos.
     *
     * @return array{receitas: int, total: int, orcamento: array{gasto: int, limite: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}|null, conta: int, categoriasDaConta: list<array{nome: string, icone: string|null, cor: string, valor: int}>, cartoes: list<array{nome: string, cor: string, valor: int}>, investido: int, investimentos: list<array{nome: string, valor: int}>, vazio: bool}
     */
    public function gastos(): array
    {
        $mes = $this->hoje->firstOfMonth();
        $relatorio = (new Relatorio($this->hoje))->doMes($mes);
        $orcamento = $this->orcamento()['total'];

        return [
            'receitas' => $relatorio['receitas'],
            'total' => $relatorio['despesas'],
            'orcamento' => $orcamento === null ? null : [
                // Só o das categorias com limite, que é o que a porcentagem conta.
                'gasto' => $orcamento['gasto'],
                'limite' => $orcamento['limite'],
                'porcentagem' => $orcamento['porcentagem'],
                'faixa' => $orcamento['faixa'],
            ],
            'conta' => $relatorio['pagamento']['conta'],
            'categoriasDaConta' => $relatorio['pagamento']['categorias'],
            'cartoes' => $relatorio['pagamento']['cartoes'],
            'investido' => $relatorio['fora']['investido'],
            'investimentos' => array_values(array_map(
                fn(array $item): array => ['nome' => $item['nome'], 'valor' => $item['valor']],
                array_filter($relatorio['investimentos'], fn(array $item): bool => $item['valor'] !== 0),
            )),
            'vazio' => $relatorio['vazio'],
        ];
    }

    /**
     * Cada cartão ativo: as compras do mês, as três categorias que mais gastaram e as faturas
     * que ainda pesam no livre (as de antes com o que falta pagar, mesmo a atrasada de meses
     * atrás) e a em curso.
     *
     * @return list<array{cartao: \Financeiro\Model\Entity\Cartao, nome: string, compras: int, categorias: list<array{nome: string, total: int, icone: string|null, cor: string}>, faturas: list<array<string, mixed>>}>
     */
    public function cartoes(): array
    {
        $mes = $this->hoje->firstOfMonth();
        $faturas = new FaturasDoCartao();
        $lista = [];
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $porCategoria = $faturas->porCategoria($cartao, $mes);
            $aberta = $faturas->faturaAberta($cartao, $this->hoje);
            $lista[] = [
                'cartao' => $cartao,
                'nome' => preg_replace('/^Cartão\s+/u', '', (string)$cartao->conta?->nome),
                'compras' => $porCategoria['total'],
                'categorias' => array_map(
                    fn(array $categoria): array => array_intersect_key($categoria, ['nome' => 0, 'total' => 0, 'icone' => 0, 'cor' => 0]),
                    array_slice($porCategoria['categorias'], 0, 3),
                ),
                'faturas' => $this->faturasDoPainel($faturas, $cartao, $aberta),
            ];
        }

        return $lista;
    }

    /**
     * As faturas de antes que ainda têm o que pagar e a em curso, mesmo vazia.
     *
     * @return list<array<string, mixed>>
     */
    private function faturasDoPainel(FaturasDoCartao $faturas, Cartao $cartao, Date $aberta): array
    {
        $lista = array_values(array_filter(
            $faturas->doLivre($cartao, $this->hoje)['descontar'],
            fn(array $fatura): bool => $fatura['mes']->lessThan($aberta),
        ));
        $lista[] = $faturas->fatura($cartao, $aberta, $this->hoje);

        return $lista;
    }

    /**
     * Cada banco (Figma: o bloco do Bradesco): o seu saldo e o que entrou e saiu no mês, sem o
     * dinheiro das pessoas guardado nele (esse aparece em Contas bancárias e no extrato).
     *
     * @param array<string, mixed> $saldos O `SaldosDasContas::resumo()`.
     * @return list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int, investido: int, entrou: int, saiu: int}>
     */
    public function bancos(array $saldos): array
    {
        $bancos = array_values(array_filter($saldos['contas'], fn(array $item): bool => $item['conta']->tipo === TipoConta::Banco->value));
        if ($bancos === []) {
            return [];
        }
        $ids = array_map(fn(array $item): int => (int)$item['conta']->id, $bancos);
        $movimento = [];
        foreach ($this->linhasDoMes()->where(['LinhasLancamento.conta_id IN' => $ids])->all() as $linha) {
            $valor = (int)$linha['valor_centavos'];
            $movimento[(int)$linha['conta_id']][$valor > 0 ? 'entrou' : 'saiu'] = ($movimento[(int)$linha['conta_id']][$valor > 0 ? 'entrou' : 'saiu'] ?? 0) + abs($valor);
        }
        // A linha da pessoa guardada na conta: negativa quando o dinheiro dela entra.
        $dela = [];
        $daPessoa = $this->linhasDoMes()
            ->select(['LinhasLancamento.guardado_em_conta_id'])
            ->where(['LinhasLancamento.guardado_em_conta_id IN' => $ids]);
        foreach ($daPessoa->all() as $linha) {
            $valor = (int)$linha['valor_centavos'];
            $id = (int)$linha['guardado_em_conta_id'];
            $chave = $valor < 0 ? 'entrou' : 'saiu';
            $dela[$id][$chave] = ($dela[$id][$chave] ?? 0) + abs($valor);
        }

        $lista = [];
        foreach ($bancos as $item) {
            $id = (int)$item['conta']->id;
            $lista[] = [
                'conta' => $item['conta'],
                'saldo' => (int)$item['saldo'] - (int)$item['daPessoa'],
                'investido' => (int)$item['investido'],
                'entrou' => ($movimento[$id]['entrou'] ?? 0) - ($dela[$id]['entrou'] ?? 0),
                'saiu' => ($movimento[$id]['saiu'] ?? 0) - ($dela[$id]['saiu'] ?? 0),
            ];
        }

        return $lista;
    }

    /**
     * Os investimentos, à parte do dinheiro do mês: a sua parte em cada aplicação ativa e o que
     * ela rendeu no mês (Figma: "CDB Bradesco rendeu em maio"), da maior para a menor.
     *
     * @param list<array<string, mixed>> $ativos O `ListaDeInvestimentos::ativos()`.
     * @return array{total: int, rendeu: int, itens: list<array{id: int, nome: string, banco: string|null, saldo: int, rendeu: int}>}
     */
    public function investimentos(array $ativos): array
    {
        $rendimentos = $this->rendimentos();
        $itens = array_map(fn(array $item): array => [
            'id' => (int)$item['investimento']->id,
            'nome' => (string)$item['investimento']->conta?->nome,
            'banco' => $item['investimento']->conta?->banco,
            'saldo' => (int)$item['saldo'] - (int)($item['parte']['saldo'] ?? 0),
            'rendeu' => $rendimentos[(int)$item['investimento']->conta_id] ?? 0,
        ], $ativos);
        usort($itens, fn(array $a, array $b): int => [$b['saldo'], $a['nome']] <=> [$a['saldo'], $b['nome']]);

        return [
            'total' => array_sum(array_column($itens, 'saldo')),
            'rendeu' => array_sum(array_column($itens, 'rendeu')),
            'itens' => $itens,
        ];
    }

    /**
     * O que cada aplicação rendeu no mês, só a sua parte.
     *
     * @return array<int, int> Conta da aplicação => centavos.
     */
    private function rendimentos(): array
    {
        $investimentos = $this->fetchTable('Financeiro.Contas')->find()
            ->where(['Contas.tipo' => TipoConta::Investimento->value])
            ->all()
            ->indexBy('id')
            ->toArray();
        if ($investimentos === []) {
            return [];
        }
        $porConta = [];
        $linhas = $this->linhasDoMes(TipoLancamento::Rendimento)
            ->select(['LinhasLancamento.guardado_em_conta_id'])
            ->where(['OR' => [
                'LinhasLancamento.conta_id IN' => array_keys($investimentos),
                'LinhasLancamento.guardado_em_conta_id IN' => array_keys($investimentos),
            ]])
            ->all();
        foreach ($linhas as $linha) {
            $valor = (int)$linha['valor_centavos'];
            if (isset($investimentos[(int)$linha['conta_id']])) {
                $porConta[(int)$linha['conta_id']] = ($porConta[(int)$linha['conta_id']] ?? 0) + $valor;
            } else {
                // A parte da pessoa: a linha dela é negativa quando a parte cresce.
                $id = (int)$linha['guardado_em_conta_id'];
                $porConta[$id] = ($porConta[$id] ?? 0) + $valor;
            }
        }

        return $porConta;
    }

    /**
     * Os próximos vencimentos (Figma: "Próximos vencimentos"): as atrasadas e as do mês, com as
     * faturas, da mais antiga.
     *
     * @param array<string, mixed> $grupos O `ContasAPagarDoMes::grupos()`.
     * @return list<array<string, mixed>>
     */
    public function proximos(array $grupos): array
    {
        return array_slice([...$grupos['atrasadas'], ...$grupos['proximas'], ...$grupos['depois']], 0, self::PROXIMOS);
    }

    /**
     * "Onde mais gastei": as principais que mais gastaram no mês, com o limite quando houver. A
     * subcategoria com teto próprio conta na principal dela, que aparece uma vez, com tudo.
     *
     * @return list<array{categoria: \Financeiro\Model\Entity\Categoria, gasto: int, limite: int|null, porcentagem: int|null, faixa: \Financeiro\Enum\FaixaDoOrcamento|null, icone: string|null, cor: string}>
     */
    public function ondeMaisGastei(): array
    {
        $orcamento = $this->orcamento();
        $lista = [];
        foreach ($orcamento['itens'] as $item) {
            if ($item['gasto'] > 0 && $item['pai'] === null) {
                $lista[$item['categoria']->id] = ['categoria' => $item['categoria'], 'nome' => $item['categoria']->nome, 'gasto' => $item['gasto'], 'limite' => $item['limite'], 'porcentagem' => $item['porcentagem'], 'faixa' => $item['faixa']];
            }
        }
        foreach ([...$orcamento['semLimite'], ...array_filter(array_column($orcamento['itens'], 'pai'))] as $item) {
            if ($item['gasto'] > 0) {
                $lista[$item['categoria']->id] ??= ['categoria' => $item['categoria'], 'nome' => $item['categoria']->nome, 'gasto' => $item['gasto'], 'limite' => null, 'porcentagem' => null, 'faixa' => null];
            }
        }
        usort($lista, fn(array $a, array $b): int => [$b['gasto'], $a['categoria']->nome] <=> [$a['gasto'], $b['categoria']->nome]);

        $categorias = new ListaDeCategorias();

        return array_map(
            fn(array $item): array => $item + $categorias->aparencia($item['categoria']),
            array_slice($lista, 0, self::CATEGORIAS),
        );
    }

    /**
     * O patrimônio (Figma: "Patrimônio"): as contas (sem o dinheiro das pessoas), as
     * aplicações (só a sua parte) e o que se deve em cada cartão; e o patrimônio no fim de cada
     * mês, de janeiro até o mês de hoje.
     *
     * @param array<string, mixed> $saldos O `SaldosDasContas::resumo()`.
     * @param int $investimentos A sua parte nas aplicações.
     * @return array{total: int, partes: list<array{nome: string, valor: int}>, evolucao: list<array{mes: \Cake\I18n\Date, valor: int}>}
     */
    public function patrimonio(array $saldos, int $investimentos): array
    {
        $partes = [
            ['nome' => 'Contas', 'valor' => (int)$saldos['seu']],
            ['nome' => 'Investimentos', 'valor' => $investimentos],
        ];
        $soma = new SaldosDasContas();
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $deve = $soma->saldoDe((int)$cartao->conta_id);
            if ($deve !== 0) {
                $partes[] = ['nome' => (string)$cartao->conta?->nome, 'valor' => $deve];
            }
        }

        $tipos = [TipoConta::Banco, TipoConta::Carteira, TipoConta::Cartao, TipoConta::Investimento, TipoConta::Pessoa];
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento');
        $consulta = $linhas->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]))
            // Só as contas ativas, como as partes: a arquivada com saldo não entra em nenhuma.
            ->innerJoinWith('Contas', fn(SelectQuery $contas) => $contas->where([
                'Contas.tipo IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, $tipos),
                'Contas.arquivada_em IS' => null,
            ]))
            ->where(['Lancamentos.data <=' => $this->hoje->lastOfMonth()]);
        $porMes = $consulta
            ->select([
                'mes' => $consulta->func()->date_format(['Lancamentos.data' => 'identifier', "'%Y-%m'" => 'literal']),
                'valor' => $consulta->func()->sum('LinhasLancamento.valor_centavos'),
            ])
            ->groupBy(['mes'])
            ->disableHydration()
            ->all()
            ->combine('mes', 'valor')
            ->toArray();
        ksort($porMes);
        $inicio = $this->hoje->firstOfMonth()->month(1);
        $acumulado = 0;
        foreach ($porMes as $mes => $valor) {
            if ($mes < $inicio->format('Y-m')) {
                $acumulado += (int)$valor;
            }
        }
        $evolucao = [];
        for ($mes = $inicio; !$this->hoje->firstOfMonth()->lessThan($mes); $mes = $mes->addMonths(1)) {
            $acumulado += (int)($porMes[$mes->format('Y-m')] ?? 0);
            $evolucao[] = ['mes' => $mes, 'valor' => $acumulado];
        }
        // O que se deve a pessoas fora das contas e das aplicações (raro) fecha a conta.
        $outras = $acumulado - array_sum(array_column($partes, 'valor'));
        if ($outras !== 0) {
            $partes[] = ['nome' => $outras > 0 ? 'A receber' : 'A devolver', 'valor' => $outras];
        }

        return ['total' => $acumulado, 'partes' => $partes, 'evolucao' => $evolucao];
    }

    /**
     * As linhas do mês de hoje, dos lançamentos não excluídos (de um tipo, se pedido).
     */
    private function linhasDoMes(?TipoLancamento $tipo = null): SelectQuery
    {
        $mes = $this->hoje->firstOfMonth();

        return $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['LinhasLancamento.conta_id', 'LinhasLancamento.valor_centavos'])
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $mes->lastOfMonth(),
            ] + ($tipo === null ? [] : ['Lancamentos.tipo' => $tipo->value])))
            ->disableHydration();
    }
}
