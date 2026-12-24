<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Recorrencia;

/**
 * Os pagamentos do mês (HU-33 F6; Figma: Co-vr-pagamentos), no perfil aberto: cada conta fixa
 * do mês (recorrência) e cada conta avulsa de `contas_a_pagar`. A conta fixa só ganha a linha em
 * `contas_a_pagar` quando é paga (PagarConta); até lá, está "a pagar" pela recorrência. As
 * avulsas ainda abertas de meses anteriores entram como atrasadas, e as contas fixas que não
 * foram pagas nos últimos meses também (HU-34 C3).
 *
 * @phpstan-type Item array{recorrencia_id: int|null, id: int|null, nome: string, valor: int, vence_em: \Cake\I18n\Date, competencia: \Cake\I18n\Date, pago_em: \Cake\I18n\Date|null, lancamento_id: int|null, categoria_id: int, conta_id: int|null, no_cartao: string|null}
 *   `no_cartao`: o nome do cartão que cobra a conta fixa (entra na fatura, não sai do banco).
 */
final class ContasAPagarDoMes
{
    use LocatorAwareTrait;

    /**
     * Até quantos meses atrás a conta fixa não paga continua como atrasada.
     */
    public const MESES_ATRASADOS = 12;

    /**
     * @return array{pendentes: list<Item>, pagas: list<Item>, total_pendente: int, total_pago: int}
     */
    public function ler(Date $hoje): array
    {
        $mes = $hoje->firstOfMonth();
        $desde = $mes->subMonths(self::MESES_ATRASADOS);
        $itens = [];
        $registradas = [];
        // Linha de conta fixa cujo pagamento foi desfeito: a conta volta à regra (e ao checklist),
        // e o novo "Já paguei" reaproveita a linha.
        $semPagamento = [];
        $linhas = $this->fetchTable('Financeiro.ContasAPagar')->find()
            // Lançamento excluído (Desfazer do aviso, Excluir nas Movimentações): a conta volta a pendente.
            ->contain(['Lancamentos' => fn($consulta) => $consulta->where(['Lancamentos.deleted_at IS' => null])])
            ->where([
                'ContasAPagar.cancelada_em IS' => null,
                'OR' => [
                    ['ContasAPagar.competencia >=' => $desde, 'ContasAPagar.competencia <=' => $mes],
                    ['ContasAPagar.lancamento_id IS' => null, 'ContasAPagar.vence_em <' => $mes],
                ],
            ])
            ->all();
        foreach ($linhas as $linha) {
            $pago = $linha->lancamento?->data;
            if ($linha->recorrencia_id !== null) {
                $chave = self::chave((int)$linha->recorrencia_id, $linha->competencia);
                if ($pago === null) {
                    $semPagamento[$chave] = (int)$linha->id;
                    continue;
                }
                $registradas[$chave] = true;
            }
            // De mês anterior, só a que ainda falta pagar.
            if ($pago !== null && $linha->competencia->lessThan($mes)) {
                continue;
            }
            $itens[] = [
                'recorrencia_id' => $linha->recorrencia_id === null ? null : (int)$linha->recorrencia_id,
                'id' => (int)$linha->id,
                'nome' => (string)$linha->nome,
                // Paga: o que saiu de fato (a conta que varia); aberta: o previsto.
                'valor' => $pago !== null ? (int)$linha->lancamento->valor_total_centavos : (int)$linha->valor_centavos,
                'vence_em' => $linha->vence_em,
                'competencia' => $linha->competencia,
                'pago_em' => $pago,
                // Paga pelo "Já paguei": o lançamento, onde o valor pago se corrige.
                'lancamento_id' => $pago === null ? null : (int)$linha->lancamento_id,
                'categoria_id' => (int)$linha->categoria_id,
                'conta_id' => $linha->conta_id === null ? null : (int)$linha->conta_id,
                'no_cartao' => null,
            ];
        }
        $candidatas = $this->recorrencias($desde, $mes);
        $cartoes = $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
            ->where(['Contas.tipo' => TipoConta::Cartao->value, 'Contas.arquivada_em IS' => null])
            ->toArray();
        $checklist = new ChecklistDoMes($hoje);
        for ($competencia = $desde; !$mes->lessThan($competencia); $competencia = $competencia->addMonths(1)) {
            $doMes = array_filter($candidatas, fn(Recorrencia $recorrencia): bool => self::valeNoMes($recorrencia, $competencia)
                && !isset($registradas[self::chave((int)$recorrencia->id, $competencia)]));
            if ($doMes === []) {
                continue;
            }
            // Paga como o checklist da HU-31 diz: o gasto da categoria, a marca à mão ou o "Já paguei".
            $pagas = [];
            foreach ($checklist->ler($competencia, true) as $grupo => $lista) {
                foreach (in_array($grupo, ['contas', 'assinaturas'], true) ? $lista : [] as $item) {
                    if ($item['paga']) {
                        $pagas[$item['id']] = ['data' => $item['quando'] ?? $item['vence_em'], 'valor' => $item['valor']];
                    }
                }
            }
            foreach ($doMes as $recorrencia) {
                $pago = $pagas[(int)$recorrencia->id] ?? null;
                if ($pago !== null && $competencia->lessThan($mes)) {
                    continue;
                }
                $itens[] = [
                    'recorrencia_id' => (int)$recorrencia->id,
                    'id' => $semPagamento[self::chave((int)$recorrencia->id, $competencia)] ?? null,
                    'nome' => (string)$recorrencia->nome,
                    // Paga: o que saiu de fato, como no checklist.
                    'valor' => $pago['valor'] ?? (int)$recorrencia->valor_centavos,
                    'vence_em' => self::vencimento($recorrencia, $competencia),
                    'competencia' => $competencia,
                    'pago_em' => $pago['data'] ?? null,
                    'lancamento_id' => null,
                    'categoria_id' => (int)$recorrencia->categoria_id,
                    'conta_id' => $recorrencia->conta_id === null ? null : (int)$recorrencia->conta_id,
                    'no_cartao' => $cartoes[(int)$recorrencia->conta_id] ?? null,
                ];
            }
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
     * O que as contas fixas e as avulsas ainda abertas pedem nos meses seguintes ao de hoje
     * (HU-35, "Já comprometido nos próximos meses"). A conta fixa já paga adiantada não conta.
     *
     * @return array<string, int> "AAAA-MM" => centavos, do mês seguinte em diante.
     */
    public function adiante(Date $hoje, int $meses): array
    {
        $primeiro = $hoje->firstOfMonth()->addMonths(1);
        $ultimo = $primeiro->addMonths($meses - 1);
        $porMes = [];
        $pagas = [];
        $linhas = $this->fetchTable('Financeiro.ContasAPagar')->find()
            ->contain(['Lancamentos' => fn($consulta) => $consulta->where(['Lancamentos.deleted_at IS' => null])])
            ->where([
                'ContasAPagar.cancelada_em IS' => null,
                'ContasAPagar.competencia >=' => $primeiro,
                'ContasAPagar.competencia <=' => $ultimo,
            ])
            ->all();
        foreach ($linhas as $linha) {
            $chave = $linha->competencia->format('Y-m');
            if ($linha->recorrencia_id !== null) {
                if ($linha->lancamento !== null) {
                    $pagas[self::chave((int)$linha->recorrencia_id, $linha->competencia)] = true;
                }
            } elseif ($linha->lancamento === null) {
                $porMes[$chave] = ($porMes[$chave] ?? 0) + (int)$linha->valor_centavos;
            }
        }
        $recorrencias = $this->recorrencias($primeiro, $ultimo);
        $resultado = [];
        for ($mes = $primeiro; !$ultimo->lessThan($mes); $mes = $mes->addMonths(1)) {
            $chave = $mes->format('Y-m');
            $total = $porMes[$chave] ?? 0;
            foreach ($recorrencias as $recorrencia) {
                if (self::valeNoMes($recorrencia, $mes) && !isset($pagas[self::chave((int)$recorrencia->id, $mes)])) {
                    $total += (int)$recorrencia->valor_centavos;
                }
            }
            $resultado[$chave] = $total;
        }

        return $resultado;
    }

    private static function chave(int $recorrencia, Date $competencia): string
    {
        return $recorrencia . '|' . $competencia->format('Y-m');
    }

    /**
     * Recorrentes (HU-34 C6; Figma: Co-recorrentes): as contas fixas e as assinaturas em vigor,
     * cada grupo com o total, e o custo fixo por mês e por ano. A conta anual entra no ano pelo
     * valor e no mês pela décima segunda parte. `cobrancas` conta as que cobram neste mês.
     *
     * @return array{contas_fixas: list<\Financeiro\Model\Entity\Recorrencia>, assinaturas: list<\Financeiro\Model\Entity\Recorrencia>, totais: array{contas_fixas: int, assinaturas: int}, por_mes: int, por_ano: int, cobrancas: int}
     */
    public function recorrentes(Date $hoje): array
    {
        $mes = $hoje->firstOfMonth();
        $grupos = ['contas_fixas' => [], 'assinaturas' => []];
        $totais = ['contas_fixas' => 0, 'assinaturas' => 0];
        $porAno = 0;
        $cobrancas = 0;
        $recorrencias = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->where([
                'Recorrencias.tipo IN' => [TipoRecorrencia::ContaFixa->value, TipoRecorrencia::Assinatura->value],
                // A anual que começa adiante já é custo fixo; a mensal que ainda não começou, não.
                'OR' => [['Recorrencias.inicia_em <=' => $mes], ['Recorrencias.intervalo_meses >' => 1]],
            ])
            ->where(['OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => $mes]])
            ->orderBy(['Recorrencias.valor_centavos' => 'DESC', 'Recorrencias.nome' => 'ASC'])
            ->all();
        foreach ($recorrencias as $recorrencia) {
            $grupo = $recorrencia->tipo === TipoRecorrencia::Assinatura->value ? 'assinaturas' : 'contas_fixas';
            $grupos[$grupo][] = $recorrencia;
            $anual = intdiv((int)$recorrencia->valor_centavos * 12, max(1, (int)$recorrencia->intervalo_meses));
            // O total do grupo é por mês, como o custo fixo: a conta anual entra com 1/12.
            $totais[$grupo] += intdiv($anual, 12);
            $porAno += $anual;
            $cobrancas += self::valeNoMes($recorrencia, $mes) ? 1 : 0;
        }

        return $grupos + ['totais' => $totais, 'por_mes' => array_sum($totais), 'por_ano' => $porAno, 'cobrancas' => $cobrancas];
    }

    /**
     * Contas a pagar do Pessoal (HU-34; Figma: Co-contas-a-pagar): as pendentes e as faturas
     * dos cartões que vencem no mês, em Atrasada (venceu antes de hoje), Próximos 7 dias (de
     * hoje a hoje + 7) e Depois, cada grupo com o total, e o "Falta pagar no mês" dividido em
     * contas e faturas. A fatura vem da própria fatura (o que falta pagar) e leva a ela; ela fica
     * fora do `ler()`, que o livre usa e já desconta o cartão inteiro. `leitura` é o `ler()`
     * já feito, para não ler duas vezes. Fora dos totais: `faturas_pagas`, as do mês já quitadas, e
     * `proximas_faturas`, as que vencem depois do mês e o disponível já desconta.
     *
     * @param array<string, mixed>|null $leitura
     * @return array{faturas_pagas: list<array<string, mixed>>, proximas_faturas: list<array<string, mixed>>, atrasadas: list<array<string, mixed>>, proximas: list<array<string, mixed>>, depois: list<array<string, mixed>>, totais: array{atrasadas: int, proximas: int, depois: int}, falta: array{contas: int, faturas: list<array{nome: string, valor: int}>, total: int}}
     */
    public function grupos(Date $hoje, ?array $leitura = null): array
    {
        $grupos = ['atrasadas' => [], 'proximas' => [], 'depois' => []];
        $limite = $hoje->addDays(7);
        $leitura ??= $this->ler($hoje);
        ['pendentes' => $faturas, 'pagas' => $pagas, 'proximas' => $proximas] = $this->faturas($hoje);
        $itens = array_merge($leitura['pendentes'], $faturas);
        usort($itens, fn(array $a, array $b): int => [$a['vence_em'], $a['nome']] <=> [$b['vence_em'], $b['nome']]);
        foreach ($itens as $item) {
            $grupo = $item['vence_em'] < $hoje ? 'atrasadas' : ($item['vence_em'] <= $limite ? 'proximas' : 'depois');
            $grupos[$grupo][] = $item;
        }
        $falta = array_map(fn(array $fatura): array => ['nome' => $fatura['nome'], 'valor' => $fatura['valor']], $faturas);

        return $grupos + [
            'totais' => array_map(fn(array $lista): int => array_sum(array_column($lista, 'valor')), $grupos),
            'falta' => [
                'contas' => $leitura['total_pendente'],
                'faturas' => $falta,
                'total' => $leitura['total_pendente'] + array_sum(array_column($falta, 'valor')),
            ],
            'faturas_pagas' => $pagas,
            'proximas_faturas' => $proximas,
        ];
    }

    /**
     * As faturas dos cartões ativos: as que vencem no mês, com o que falta pagar ou já pagas, e as
     * que vencem depois até a aberta (a que recebe as compras de hoje).
     *
     * @return array{pendentes: list<array<string, mixed>>, pagas: list<array<string, mixed>>, proximas: list<array<string, mixed>>}
     */
    private function faturas(Date $hoje): array
    {
        $faturas = new FaturasDoCartao();
        $mes = $hoje->firstOfMonth();
        $resultado = ['pendentes' => [], 'pagas' => [], 'proximas' => []];
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $item = fn(array $fatura): array => [
                'recorrencia_id' => null,
                'id' => null,
                'cartao_id' => (int)$cartao->id,
                // "Cartão Inter" vira "Fatura Inter", como no Figma.
                'nome' => 'Fatura ' . preg_replace('/^Cartão\s+/u', '', (string)$cartao->conta?->nome),
                'valor' => (int)$fatura['falta'],
                'vence_em' => $fatura['vence_em'],
                'competencia' => $fatura['mes'],
                'situacao' => $fatura['situacao'],
                'pago_em' => null,
            ];
            $doMes = $faturas->fatura($cartao, $mes, $hoje);
            if ($doMes['falta'] > 0 && $doMes['situacao'] !== 'vazia') {
                $resultado['pendentes'][] = $item($doMes);
            } elseif ($doMes['pago'] > 0 && $doMes['id'] !== null) {
                $resultado['pagas'][] = ['valor' => (int)$doMes['pago'], 'pago_em' => $faturas->pagaEm($doMes['id']) ?? $hoje] + $item($doMes);
            }
            foreach ($faturas->doLivre($cartao, $hoje)['descontar'] as $fatura) {
                if ($fatura['mes']->greaterThan($mes)) {
                    $resultado['proximas'][] = $item($fatura);
                }
            }
        }

        return $resultado;
    }

    /**
     * O gasto recém-lançado parece uma conta paga pelo "Já paguei" neste mês (mesma categoria
     * e mesmo valor, por outro lançamento)? Devolve o aviso, contra o risco "Conta paga e também
     * lançada à mão" (HU-34 C4).
     */
    public function jaPagaParecida(int $lancamento, Date $hoje): ?string
    {
        $gasto = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where(['Lancamentos.id' => $lancamento, 'Lancamentos.deleted_at IS' => null])
            ->first();
        $categoria = null;
        foreach ($gasto === null ? [] : $gasto->linhas as $linha) {
            $categoria ??= $linha->categoria_id;
        }
        if ($gasto === null || $categoria === null) {
            return null;
        }
        $conta = $this->fetchTable('Financeiro.ContasAPagar')->find()
            // Pela data do pagamento: o "Já paguei" de março feito em maio também conta.
            ->innerJoinWith('Lancamentos', fn($consulta) => $consulta->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.data >=' => $hoje->firstOfMonth(),
                'Lancamentos.data <=' => $hoje->lastOfMonth(),
            ]))
            ->select(['ContasAPagar.nome', 'Lancamentos.data'])
            ->where([
                'ContasAPagar.categoria_id' => (int)$categoria,
                'Lancamentos.valor_total_centavos' => (int)$gasto->valor_total_centavos,
                'ContasAPagar.cancelada_em IS' => null,
                'ContasAPagar.lancamento_id !=' => $lancamento,
            ])
            ->disableHydration()
            ->first();
        if ($conta === null) {
            return null;
        }
        $data = $conta['_matchingData']['Lancamentos']['data'];

        return sprintf('Parece a conta %s, já paga em %d de %s. Se for a mesma, desfaça este lançamento.', $conta['nome'], $data->day, Formatador::nomeDoMes($data));
    }

    /**
     * A conta fixa ainda pendente do mês (o deste mês, sem `competencia`): o "Já paguei" parte
     * daqui. Com `id`, a linha do mês já existe (o pagamento anterior foi desfeito).
     *
     * @return Item|null
     */
    public function daRecorrencia(int $id, Date $hoje, ?Date $competencia = null): ?array
    {
        $competencia = ($competencia ?? $hoje)->firstOfMonth();
        foreach ($this->ler($hoje)['pendentes'] as $item) {
            if ($item['recorrencia_id'] === $id && $item['competencia']->equals($competencia)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * A conta avulsa ainda pendente (deste mês ou atrasada), pelo id da linha.
     *
     * @return Item|null
     */
    public function daAvulsa(int $id, Date $hoje): ?array
    {
        foreach ($this->ler($hoje)['pendentes'] as $item) {
            if ($item['recorrencia_id'] === null && $item['id'] === $id) {
                return $item;
            }
        }

        return null;
    }

    /**
     * O endereço do "Já paguei": a conta avulsa vai pelo id da linha; a fixa de um mês atrasado
     * leva o mês em `?mes=`.
     *
     * @param Item $item
     */
    public static function caminhoDoPagar(string $lista, array $item, Date $hoje): string
    {
        if ($item['recorrencia_id'] === null) {
            return $lista . '/avulsas/' . $item['id'] . '/pagar';
        }
        $caminho = $lista . '/' . $item['recorrencia_id'] . '/pagar';

        return $item['competencia']->equals($hoje->firstOfMonth()) ? $caminho : $caminho . '?mes=' . $item['competencia']->format('Y-m');
    }

    /**
     * O mês de `?mes=AAAA-MM`; nulo quando não veio ou não é um mês.
     */
    public static function mesDoEndereco(mixed $texto): ?Date
    {
        return is_string($texto) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $texto) === 1 ? new Date($texto . '-01') : null;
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
     * As contas fixas e assinaturas que valem em algum mês de `desde` a `mes`.
     *
     * @return list<\Financeiro\Model\Entity\Recorrencia>
     */
    private function recorrencias(Date $desde, Date $mes): array
    {
        return $this->fetchTable('Financeiro.Recorrencias')->find()
            ->where([
                'Recorrencias.tipo IN' => [TipoRecorrencia::ContaFixa->value, TipoRecorrencia::Assinatura->value],
                'Recorrencias.inicia_em <=' => $mes,
                'OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => $desde],
            ])
            ->all()
            ->toList();
    }

    /**
     * Se a regra cobra no mês: dentro do início e do fim, no intervalo e, nos meses que
     * passaram, só depois do cadastro (cadastrar em maio não cria atrasos de antes).
     */
    public static function valeNoMes(Recorrencia $recorrencia, Date $mes): bool
    {
        $fim = $recorrencia->termina_em;
        $criada = $recorrencia->created_at;
        if ($criada !== null && $mes->lessThan(Date::parse($criada->setTimezone('America/Sao_Paulo')->format('Y-m-01')))) {
            return false;
        }

        return !$mes->lessThan($recorrencia->inicia_em) && ($fim === null || !$fim->lessThan($mes)) && self::venceNoMes($recorrencia, $mes);
    }

    /**
     * Se a regra cobra neste mês: a mensal todo mês, a anual só no mês do início (HU-34 C1).
     * O início e o fim ficam com a consulta.
     */
    public static function venceNoMes(Recorrencia $recorrencia, Date $mes): bool
    {
        $inicio = $recorrencia->inicia_em;
        $meses = ($mes->year - $inicio->year) * 12 + $mes->month - $inicio->month;

        return $meses >= 0 && $meses % max(1, (int)$recorrencia->intervalo_meses) === 0;
    }
}
