<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\Banco;
use Financeiro\Enum\TipoInvestimento;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Investimento;

/**
 * As aplicações do perfil aberto (HU-21 e HU-22), com o saldo, o aplicado e o rendimento de
 * cada uma, vindos dos registros da conta (os lançamentos não excluídos):
 *
 * - saldo: a soma das linhas da conta;
 * - aplicado: o aplicado antes de 2027 mais o dinheiro que entrou e saiu (aportes, resgates e
 *   transferências). Rendimento e ajuste não são dinheiro aplicado; a abertura só é quando o
 *   aplicado antes de 2027 não foi informado;
 * - rendeu: saldo menos aplicado (bruto, antes dos impostos).
 *
 * Quando parte da aplicação é de outra pessoa (HU-25), `parte` traz os números dela, com as
 * mesmas contas sobre as linhas guardadas na aplicação; saldo, aplicado e rendeu continuam os da
 * aplicação inteira, como no aplicativo do banco. Os totais da tela contam só a sua parte.
 *
 * As excluídas ficam de fora; as arquivadas, só em arquivados().
 */
final class ListaDeInvestimentos
{
    use LocatorAwareTrait;

    /**
     * Tipos de lançamento que põem ou tiram dinheiro aplicado, pelo valor. O resgate tira na
     * proporção do saldo: ver numeros().
     */
    private const CAPITAL = [
        TipoLancamento::Aporte,
        TipoLancamento::Transferencia,
        TipoLancamento::MovimentoTerceiro,
    ];

    /**
     * As ativas, na ordem de cadastro.
     *
     * @return list<array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int, aplicado: int, rendeu: int, parte: array{nome: string, porcentagem: int, saldo: int, aplicado: int, rendeu: int}|null}>
     */
    public function ativos(): array
    {
        return array_map(fn(array $item): array => $this->item($item), $this->carregar(false));
    }

    /**
     * As arquivadas, na ordem de cadastro.
     *
     * @return list<array<string, mixed>> Como as ativas.
     */
    public function arquivados(): array
    {
        return array_map(fn(array $item): array => $this->item($item), $this->carregar(true));
    }

    /**
     * As categorias do Atualizar saldo (HU-23): as aplicações ativas com dinheiro, juntas pelo
     * tipo (Casa ou carro, Viagens...) e pelo banco, como o aplicativo do banco mostra o saldo.
     * Cada uma tem o nome (o tipo; com o banco quando o tipo está em mais de um), o saldo somado,
     * desde quando conta o rendimento (o último saldo informado ou, sem nenhum, o primeiro
     * registro), o saldo e o nome de cada aplicação. Na ordem dos tipos e dos bancos.
     *
     * @return array<string, array{nome: string, saldo: int, desde: \Cake\I18n\Date, aplicacoes: array<int, int>, nomes: list<string>}> Por "tipo.banco".
     */
    public function atualizaveis(): array
    {
        $grupos = [];
        foreach ($this->carregar(false) as $item) {
            $linhas = $item['linhas'];
            $saldo = array_sum(array_column($linhas, 'valor'));
            if ($saldo <= 0) {
                continue;
            }
            $investimento = $item['investimento'];
            $tipo = TipoInvestimento::tryFrom($investimento->tipo) ?? TipoInvestimento::Outro;
            $banco = Banco::tryFrom((string)$investimento->conta?->banco);
            $chave = self::categoriaDe($investimento);
            $grupos[$chave] ??= ['tipo' => $tipo, 'banco' => $banco, 'saldo' => 0, 'ultimo' => null, 'primeiro' => null, 'aplicacoes' => [], 'nomes' => []];
            $grupo = &$grupos[$chave];
            $grupo['saldo'] += $saldo;
            $grupo['aplicacoes'][$investimento->id] = $saldo;
            $grupo['nomes'][] = (string)$investimento->conta?->nome;
            $ultimo = $this->ultimoSaldo($linhas);
            if ($ultimo !== null && ($grupo['ultimo'] === null || $ultimo->greaterThan($grupo['ultimo']))) {
                $grupo['ultimo'] = $ultimo;
            }
            if ($grupo['primeiro'] === null || $linhas[0]['data']->lessThan($grupo['primeiro'])) {
                $grupo['primeiro'] = $linhas[0]['data'];
            }
            unset($grupo);
        }

        $bancosDoTipo = array_count_values(array_map(fn(array $grupo): string => $grupo['tipo']->value, $grupos));
        $ordemDosTipos = array_flip(array_map(fn(TipoInvestimento $tipo): string => $tipo->value, TipoInvestimento::cases()));
        $ordemDosBancos = array_flip([...array_map(fn(Banco $banco): string => $banco->value, Banco::cases()), 'outro']);
        uksort($grupos, function (string $a, string $b) use ($ordemDosTipos, $ordemDosBancos): int {
            [$tipoA, $bancoA] = explode('.', $a);
            [$tipoB, $bancoB] = explode('.', $b);

            return [$ordemDosTipos[$tipoA], $ordemDosBancos[$bancoA]] <=> [$ordemDosTipos[$tipoB], $ordemDosBancos[$bancoB]];
        });

        return array_map(function (array $grupo) use ($bancosDoTipo): array {
            $nome = $grupo['tipo']->rotulo();
            if ($bancosDoTipo[$grupo['tipo']->value] > 1) {
                $nome .= ' (' . ($grupo['banco']?->rotulo() ?? 'outro banco') . ')';
            }

            return [
                'nome' => $nome,
                'saldo' => $grupo['saldo'],
                'desde' => $grupo['ultimo'] ?? $grupo['primeiro'],
                'aplicacoes' => $grupo['aplicacoes'],
                'nomes' => $grupo['nomes'],
            ];
        }, $grupos);
    }

    /**
     * A categoria do Atualizar saldo de uma aplicação ("tipo.banco"), a mesma de atualizaveis().
     */
    public static function categoriaDe(Investimento $investimento): string
    {
        $tipo = TipoInvestimento::tryFrom($investimento->tipo) ?? TipoInvestimento::Outro;

        return $tipo->value . '.' . (Banco::tryFrom((string)$investimento->conta?->banco)?->value ?? 'outro');
    }

    /**
     * A tela Investimentos (HU-22): os totais, a data do último saldo informado, as ativas por
     * banco (Inter, Bradesco e outros bancos, nessa ordem) e a evolução do saldo de janeiro
     * até o mês de hoje. O saldo, o aplicado, o rendeu e a evolução são só a sua parte; o total
     * de cada banco é o das aplicações inteiras.
     *
     * @return array{
     *     saldo: int,
     *     aplicado: int,
     *     rendeu: int,
     *     ultimoSaldo: \Cake\I18n\Date|null,
     *     bancos: list<array{banco: string|null, total: int, itens: list<array<string, mixed>>}>,
     *     evolucao: list<array{mes: \Cake\I18n\Date, valor: int}>
     * }
     */
    public function resumo(Date $hoje): array
    {
        $carregados = $this->carregar(false);
        $itens = array_map(fn(array $item): array => $this->item($item), $carregados);
        $todas = array_merge([], ...array_column($carregados, 'linhas'));
        $delas = array_merge([], ...array_column($carregados, 'delas'));
        $meu = fn(string $numero): int => array_sum(array_column($itens, $numero))
            - array_sum(array_column(array_filter(array_column($itens, 'parte')), $numero));

        $bancos = [];
        foreach ([...array_map(fn(Banco $banco): string => $banco->value, Banco::cases()), null] as $banco) {
            $doBanco = array_values(array_filter(
                $itens,
                fn(array $item): bool => Banco::tryFrom((string)$item['investimento']->conta?->banco)?->value === $banco,
            ));
            if ($doBanco !== []) {
                $bancos[] = ['banco' => $banco, 'total' => array_sum(array_column($doBanco, 'saldo')), 'itens' => $doBanco];
            }
        }

        return [
            'saldo' => $meu('saldo'),
            'aplicado' => $meu('aplicado'),
            'rendeu' => $meu('rendeu'),
            'ultimoSaldo' => $this->ultimoSaldo($todas),
            'bancos' => $bancos,
            'evolucao' => $this->evolucao([...$todas, ...array_map(fn(array $linha): array => ['valor' => -$linha['valor']] + $linha, $delas)], $hoje),
        ];
    }

    /**
     * O que rendeu, foi aplicado e foi resgatado no período, só a sua parte: no total, em cada
     * aplicação e em cada mês. As arquivadas só entram se tiveram algo no período. O rendimento é
     * o do dia em que o saldo foi informado (com os ajustes); resgatar não diminui o que rendeu.
     *
     * @return array{
     *     total: array{rendeu: int, aplicado: int, resgatado: int},
     *     itens: list<array{investimento: \Financeiro\Model\Entity\Investimento, rendeu: int, aplicado: int, resgatado: int}>,
     *     meses: list<array{mes: \Cake\I18n\Date, rendeu: int, aplicado: int, resgatado: int}>
     * }
     */
    public function noPeriodo(Date $inicio, Date $fim): array
    {
        $itens = [];
        $todas = [];
        foreach ([false, true] as $arquivados) {
            foreach ($this->carregar($arquivados) as $item) {
                $linhas = array_values(array_filter(
                    [...$item['linhas'], ...array_map(fn(array $linha): array => ['valor' => -$linha['valor']] + $linha, $item['delas'])],
                    fn(array $linha): bool => !$linha['data']->lessThan($inicio) && !$linha['data']->greaterThan($fim),
                ));
                $numeros = $this->movimento($linhas);
                if (!$arquivados || array_filter($numeros) !== []) {
                    $itens[] = ['investimento' => $item['investimento']] + $numeros;
                    $todas = [...$todas, ...$linhas];
                }
            }
        }
        $meses = [];
        for ($mes = $inicio->firstOfMonth(); !$mes->greaterThan($fim); $mes = $mes->addMonths(1)) {
            $meses[] = ['mes' => $mes] + $this->movimento(array_filter($todas, fn(array $linha): bool => $linha['data']->firstOfMonth()->equals($mes)));
        }

        return ['total' => $this->movimento($todas), 'itens' => $itens, 'meses' => $meses];
    }

    /**
     * @param array<array<string, mixed>> $linhas
     * @return array{rendeu: int, aplicado: int, resgatado: int}
     */
    private function movimento(array $linhas): array
    {
        $numeros = ['rendeu' => 0, 'aplicado' => 0, 'resgatado' => 0];
        foreach ($linhas as $linha) {
            $tipo = TipoLancamento::from($linha['tipo']);
            if ($tipo === TipoLancamento::Resgate) {
                $numeros['resgatado'] -= $linha['valor'];
            } elseif (in_array($tipo, self::CAPITAL, true)) {
                $numeros['aplicado'] += $linha['valor'];
            } elseif ($tipo !== TipoLancamento::Abertura) {
                $numeros['rendeu'] += $linha['valor'];
            }
        }

        return $numeros;
    }

    /**
     * Uma aplicação (HU-22): os números, a evolução do ano, os registros do mais novo para o
     * mais antigo e o saldo depois de cada um.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Excluída ou de outro perfil.
     * @return array<string, mixed>
     */
    public function detalhe(int $id, Date $hoje): array
    {
        /** @var \Financeiro\Model\Entity\Investimento $investimento */
        $investimento = $this->consulta()->where(['Investimentos.id' => $id])->firstOrFail();
        $linhas = $this->linhas([$investimento->conta_id])[$investimento->conta_id] ?? [];
        $delas = $this->linhas([$investimento->conta_id], 'guardado_em_conta_id')[$investimento->conta_id] ?? [];

        return $this->item(['investimento' => $investimento, 'linhas' => $linhas, 'delas' => $delas]) + [
            'evolucao' => $this->evolucao($linhas, $hoje),
            'registros' => $this->registros($investimento->conta_id, $linhas),
        ];
    }

    /**
     * As aplicações com as linhas da conta e as da pessoa que tem parte nelas (`delas`).
     *
     * @return list<array{investimento: \Financeiro\Model\Entity\Investimento, linhas: list<array<string, mixed>>, delas: list<array<string, mixed>>}>
     */
    private function carregar(bool $arquivados): array
    {
        /** @var list<\Financeiro\Model\Entity\Investimento> $investimentos */
        $investimentos = $this->consulta()
            ->where(['Contas.arquivada_em IS' . ($arquivados ? ' NOT' : '') => null])
            ->all()
            ->toList();
        $contas = array_map(fn(Investimento $investimento): int => $investimento->conta_id, $investimentos);
        $linhas = $this->linhas($contas);
        $delas = $this->linhas($contas, 'guardado_em_conta_id');

        return array_map(fn(Investimento $investimento): array => [
            'investimento' => $investimento,
            'linhas' => $linhas[$investimento->conta_id] ?? [],
            'delas' => $delas[$investimento->conta_id] ?? [],
        ], $investimentos);
    }

    /**
     * Os números da aplicação inteira e, se houver, os da parte da pessoa.
     *
     * @param array{investimento: \Financeiro\Model\Entity\Investimento, linhas: list<array<string, mixed>>, delas: list<array<string, mixed>>} $item
     * @return array{investimento: \Financeiro\Model\Entity\Investimento, saldo: int, aplicado: int, rendeu: int, parte: array{nome: string, porcentagem: int, saldo: int, aplicado: int, rendeu: int}|null}
     */
    private function item(array $item): array
    {
        $investimento = $item['investimento'];

        return ['investimento' => $investimento]
            + $this->numeros($item['linhas'], $investimento->aplicado_inicial_centavos)
            + ['parte' => $investimento->parte_pessoa === null ? null : [
                'nome' => (string)$investimento->pessoa?->nome,
                'porcentagem' => $investimento->parte_pessoa,
            ] + $this->numeros($item['delas'], 0)];
    }

    private function consulta(): SelectQuery
    {
        return $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->contain(['Contas', 'Objetivos', 'Pessoas'])
            ->orderBy(['Investimentos.id' => 'ASC']);
    }

    /**
     * As linhas das contas, dos lançamentos não excluídos, em ordem de data. Com o campo
     * `guardado_em_conta_id`, as da pessoa que tem parte nelas, com o sinal trocado: a linha dela
     * é negativa quando o dinheiro dela entra.
     *
     * @param list<int> $contas
     * @return array<int, list<array{lancamento_id: int, tipo: string, data: \Cake\I18n\Date, valor: int}>>
     */
    private function linhas(array $contas, string $campo = 'conta_id'): array
    {
        if ($contas === []) {
            return [];
        }
        $resultado = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]))
            ->select([
                'conta' => "LinhasLancamento.$campo",
                'lancamento_id' => 'LinhasLancamento.lancamento_id',
                'valor' => 'LinhasLancamento.valor_centavos',
                'tipo' => 'Lancamentos.tipo',
                'data' => 'Lancamentos.data',
            ])
            ->where(["LinhasLancamento.$campo IN" => $contas])
            ->orderBy(['Lancamentos.data' => 'ASC', 'Lancamentos.id' => 'ASC', 'LinhasLancamento.id' => 'ASC'])
            ->disableHydration()
            ->all();

        $porConta = [];
        foreach ($resultado as $linha) {
            $porConta[(int)$linha['conta']][] = [
                'lancamento_id' => (int)$linha['lancamento_id'],
                'tipo' => (string)$linha['tipo'],
                // A consulta já devolve a data como Date (o tipo da coluna vale sem hidratar).
                'data' => $linha['data'] instanceof Date ? $linha['data'] : new Date((string)$linha['data']),
                'valor' => $campo === 'conta_id' ? (int)$linha['valor'] : -(int)$linha['valor'],
            ];
        }

        return $porConta;
    }

    /**
     * O saldo, o aplicado e o que rendeu. O resgate leva junto a parte do rendimento: o
     * aplicado cai na proporção do saldo de antes dele (HU-24).
     *
     * @param list<array<string, mixed>> $linhas Em ordem de data.
     * @param int $aplicado O aplicado antes de 2027.
     * @return array{saldo: int, aplicado: int, rendeu: int}
     */
    private function numeros(array $linhas, int $aplicado): array
    {
        $capital = array_map(fn(TipoLancamento $tipo): string => $tipo->value, self::CAPITAL);
        // Sem o aplicado antes de 2027 informado, o saldo da Abertura conta como aplicado: o
        // rendimento de antes não aparece como se fosse deste ano.
        if ($aplicado === 0) {
            $capital[] = TipoLancamento::Abertura->value;
        }
        $saldo = 0;
        foreach ($linhas as $linha) {
            if ($linha['tipo'] === TipoLancamento::Resgate->value) {
                $fica = $saldo + $linha['valor'];
                $aplicado = $fica <= 0 ? 0 : Dinheiro::repartir($aplicado, [$fica, -$linha['valor']])[0];
            } elseif (in_array($linha['tipo'], $capital, true)) {
                $aplicado += $linha['valor'];
            }
            $saldo += $linha['valor'];
        }

        return ['saldo' => $saldo, 'aplicado' => $aplicado, 'rendeu' => $saldo - $aplicado];
    }

    /**
     * O dia do saldo informado mais recente (o rendimento, HU-23). Vazio se nunca houve.
     *
     * @param list<array<string, mixed>> $linhas
     */
    private function ultimoSaldo(array $linhas): ?Date
    {
        $ultimo = null;
        foreach ($linhas as $linha) {
            if ($linha['tipo'] === TipoLancamento::Rendimento->value && ($ultimo === null || $linha['data']->greaterThan($ultimo))) {
                $ultimo = $linha['data'];
            }
        }

        return $ultimo;
    }

    /**
     * O saldo no fim de cada mês, de janeiro até o mês de hoje (o mês de hoje vai até hoje).
     *
     * @param list<array<string, mixed>> $linhas
     * @return list<array{mes: \Cake\I18n\Date, valor: int}>
     */
    private function evolucao(array $linhas, Date $hoje): array
    {
        $meses = [];
        for ($mes = 1; $mes <= $hoje->month; $mes++) {
            $inicio = new Date(sprintf('%04d-%02d-01', $hoje->year, $mes));
            $fim = $inicio->lastOfMonth();
            $valor = 0;
            foreach ($linhas as $linha) {
                if (!$linha['data']->greaterThan($fim)) {
                    $valor += $linha['valor'];
                }
            }
            $meses[] = ['mes' => $inicio, 'valor' => $valor];
        }

        return $meses;
    }

    /**
     * Os registros da conta, do mais novo para o mais antigo: o tipo, o dia, o valor que entrou
     * ou saiu, o saldo depois dele e a outra conta (de onde veio ou para onde foi).
     *
     * @param list<array<string, mixed>> $linhas
     * @return list<array{lancamento_id: int, tipo: string, data: \Cake\I18n\Date, valor: int, saldo: int, outraConta: string|null}>
     */
    private function registros(int $contaId, array $linhas): array
    {
        $porLancamento = [];
        foreach ($linhas as $linha) {
            $id = $linha['lancamento_id'];
            if (isset($porLancamento[$id])) {
                $porLancamento[$id]['valor'] += $linha['valor'];
            } else {
                $porLancamento[$id] = $linha;
            }
        }
        $outras = $this->outrasContas($contaId, array_keys($porLancamento));
        $saldo = 0;
        $registros = [];
        foreach ($porLancamento as $id => $registro) {
            $saldo += $registro['valor'];
            $registros[] = $registro + ['saldo' => $saldo, 'outraConta' => $outras[$id] ?? null];
        }

        return array_reverse($registros);
    }

    /**
     * O nome da outra conta de cada lançamento (a primeira que não é a do investimento). A da
     * pessoa que tem parte nele não conta: só diz de quem é o dinheiro.
     *
     * @param list<int> $lancamentos
     * @return array<int, string>
     */
    private function outrasContas(int $contaId, array $lancamentos): array
    {
        if ($lancamentos === []) {
            return [];
        }
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Contas')
            ->select(['lancamento_id' => 'LinhasLancamento.lancamento_id', 'nome' => 'Contas.nome'])
            ->where([
                'LinhasLancamento.lancamento_id IN' => $lancamentos,
                'LinhasLancamento.conta_id !=' => $contaId,
                'LinhasLancamento.guardado_em_conta_id IS' => null,
            ])
            ->orderBy(['LinhasLancamento.id' => 'ASC'])
            ->disableHydration()
            ->all();
        $nomes = [];
        foreach ($linhas as $linha) {
            $nomes[(int)$linha['lancamento_id']] ??= (string)$linha['nome'];
        }

        return $nomes;
    }
}
