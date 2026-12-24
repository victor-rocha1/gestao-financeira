<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;

/**
 * As faturas de um cartão do perfil aberto: a prévia do Lançar (HU-16), a linha do tempo, as
 * compras de cada fatura, o limite e o ano (HU-17).
 *
 * - Total da fatura: o que as linhas do cartão com a fatura puseram nela, de lançamentos não
 *   excluídos, fora o que entrou por pagamento.
 * - Pago: o que entrou na fatura por pagamento (pagamento_fatura): até o que saiu da conta.
 * - Rolado: o restante de um pagamento parcial (HU-18), o que entrou nesta fatura além do que
 *   saiu da conta. Na seguinte, ele e os juros contam como compra.
 * - Falta: total − pago − rolado.
 * - Situação (Arquitetura, Cartões), pelas datas e pelos pagamentos: futura, aberta (a que
 *   recebe as compras de hoje), fechada (até o vencimento), atrasada, parcial (paga em parte
 *   ou com o restante levado adiante) ou paga. Fatura passada sem nada: vazia.
 */
final class FaturasDoCartao
{
    use LocatorAwareTrait;

    public const SITUACOES = [
        'paga' => 'Paga',
        'parcial' => 'Parcial',
        'fechada' => 'Fechada',
        'aberta' => 'Aberta',
        'futura' => 'Futura',
        'atrasada' => 'Atrasada',
        'vazia' => 'Sem compras',
    ];

    /**
     * "Como ficam as faturas" no Lançar: para cada parcela, a fatura em que ela cai, quanto a
     * fatura tem hoje e quanto passa a ter. Vazio se o cartão não é do perfil aberto.
     *
     * @return array{faturas: list<array{mes: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, atual: int, depois: int}>}|null
     */
    public function previa(int $cartaoId, Date $data, int $valorCentavos, int $parcelas): ?array
    {
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->where(['Cartoes.id' => $cartaoId])->first();
        if ($cartao === null) {
            return null;
        }
        $ciclo = $this->ciclo($cartao);
        $meses = $ciclo->faturasDasParcelas($data, $parcelas);
        $movimentos = $this->movimentos($cartao);
        $faturas = [];
        foreach (Dinheiro::dividir($valorCentavos, $parcelas) as $indice => $parcela) {
            $mes = $meses[$indice];
            $atual = $movimentos[$mes->format('Y-m-d')]['total'] ?? 0;
            $faturas[] = [
                'mes' => $mes,
                'vence_em' => $ciclo->vencimento($mes),
                'atual' => $atual,
                'depois' => $atual + $parcela,
            ];
        }

        return ['faturas' => $faturas];
    }

    /**
     * As faturas em volta de um mês, da mais antiga à mais nova. Mês sem fatura gravada aparece
     * com as datas do ciclo e total zero.
     *
     * @return list<array{id: int|null, mes: \Cake\I18n\Date, fecha_em: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, total: int, pago: int, rolado: int, falta: int, informado: int|null, situacao: string}>
     *   Informado: o total do aplicativo do banco, guardado em Conferir com o banco.
     */
    public function linhaDoTempo(Cartao $cartao, Date $centro, Date $hoje, int $antes = 2, int $depois = 2): array
    {
        $movimentos = $this->movimentos($cartao);
        $ciclo = $this->ciclo($cartao);
        $aberta = $ciclo->faturaDaCompra($hoje);
        $linha = [];
        foreach (range(-$antes, $depois) as $deslocamento) {
            $mes = $centro->firstOfMonth()->addMonths($deslocamento);
            $fatura = $movimentos[$mes->format('Y-m-d')] ?? [
                'id' => null,
                'fecha_em' => $ciclo->fechamento($mes),
                'vence_em' => $ciclo->vencimento($mes),
                'total' => 0,
                'pago' => 0,
                'rolado' => 0,
                'informado' => null,
            ];
            $linha[] = ['mes' => $mes] + $fatura + [
                'falta' => self::falta($fatura),
                'situacao' => self::situacao($mes, $fatura, $aberta, $hoje),
            ];
        }

        return $linha;
    }

    /**
     * O cartão no dinheiro livre (HU-35; Arquitetura, "Dinheiro livre"). `descontar`: as faturas
     * até a aberta (as fechadas e a em curso) no que falta pagar. `adiante`: as seguintes, pelo
     * que já está nelas (as parcelas), para o "Já comprometido nos próximos meses". Da mais antiga à mais nova.
     *
     * @return array{aberta: \Cake\I18n\Date, descontar: list<array<string, mixed>>, adiante: list<array<string, mixed>>}
     */
    public function doLivre(Cartao $cartao, Date $hoje): array
    {
        $aberta = $this->ciclo($cartao)->faturaDaCompra($hoje);
        $descontar = [];
        $adiante = [];
        foreach ($this->movimentos($cartao) as $chave => $fatura) {
            $mes = new Date($chave);
            $item = ['mes' => $mes] + $fatura + [
                'falta' => self::falta($fatura),
                'situacao' => self::situacao($mes, $fatura, $aberta, $hoje),
            ];
            if ($mes->greaterThan($aberta)) {
                if ($item['falta'] > 0) {
                    $adiante[] = $item;
                }
            } elseif ($item['falta'] > 0) {
                $descontar[] = $item;
            }
        }

        return ['aberta' => $aberta, 'descontar' => $descontar, 'adiante' => $adiante];
    }

    /**
     * Até onde vai a navegação das faturas (HU-36): da primeira fatura com movimento (sem
     * nenhuma, a do mês do cadastro) até a última com parcela. A aberta hoje sempre entra.
     *
     * @return array{primeira: \Cake\I18n\Date, ultima: \Cake\I18n\Date}
     */
    public function limites(Cartao $cartao, Date $hoje): array
    {
        $aberta = $this->faturaAberta($cartao, $hoje);
        $comMovimento = array_keys(array_filter(
            $this->movimentos($cartao),
            fn(array $fatura): bool => $fatura['total'] !== 0 || $fatura['pago'] !== 0 || $fatura['rolado'] !== 0,
        ));
        if ($comMovimento === []) {
            $cadastro = $cartao->get('created_at');
            $primeira = $cadastro === null ? $aberta : $this->ciclo($cartao)->faturaDaCompra(new Date($cadastro->format('Y-m-d')));

            return ['primeira' => $primeira->lessThan($aberta) ? $primeira : $aberta, 'ultima' => $aberta];
        }
        $primeira = new Date($comMovimento[0]);
        $ultima = new Date($comMovimento[count($comMovimento) - 1]);

        return [
            'primeira' => $primeira->lessThan($aberta) ? $primeira : $aberta,
            'ultima' => $ultima->greaterThan($aberta) ? $ultima : $aberta,
        ];
    }

    /**
     * A fatura que recebe as compras de hoje.
     */
    public function faturaAberta(Cartao $cartao, Date $hoje): Date
    {
        return $this->ciclo($cartao)->faturaDaCompra($hoje);
    }

    /**
     * As compras de uma fatura, da mais nova: a categoria, a data ou a parcela, a descrição e
     * o valor que entrou na fatura.
     *
     * `compra` diz se o item é uma compra no cartão, que se edita na fatura (HU-20); o restante
     * e os juros de um pagamento parcial abrem como movimentação.
     *
     * @return list<array{id: int, titulo: string, detalhe: string, valor: int, icone: string|null, cor: string, compra: bool}>
     */
    public function compras(Cartao $cartao, Date $mes): array
    {
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->contain(['Lancamentos' => ['Linhas']])
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo !=' => TipoLancamento::PagamentoFatura->value,
            ]))
            ->innerJoinWith('Faturas', fn(SelectQuery $faturas) => $faturas->where([
                'Faturas.cartao_id' => $cartao->id,
                'Faturas.mes' => $mes->firstOfMonth(),
            ]))
            ->where(['LinhasLancamento.conta_id' => $cartao->conta_id])
            ->orderBy(['Lancamentos.data' => 'DESC', 'Lancamentos.id' => 'DESC', 'LinhasLancamento.id' => 'ASC'])
            ->all();
        $categorias = $this->fetchTable('Financeiro.Categorias')->find()->all()->indexBy('id')->toArray();
        $lista = new ListaDeCategorias();
        $compras = [];
        foreach ($linhas as $linha) {
            /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
            $lancamento = $linha->get('lancamento');
            $categoria = null;
            foreach ($lancamento->linhas as $outra) {
                if ($outra->categoria_id !== null && $outra->parcela === $linha->parcela) {
                    $categoria = $categorias[$outra->categoria_id] ?? null;
                }
            }
            $quando = $linha->parcela !== null
                ? "Parcela {$linha->parcela} de {$lancamento->parcelas}"
                : Formatador::formatarData($lancamento->data);
            $aparencia = $categoria === null ? ['icone' => null, 'cor' => 'cinza'] : $lista->aparencia($categoria);
            // O que a Abertura informou (HU-32) é um valor só, sem compra nem categoria.
            if ($lancamento->tipo === TipoLancamento::Abertura->value) {
                $compras[] = [
                    'id' => $lancamento->id,
                    'titulo' => 'Compras antes do sistema',
                    'detalhe' => 'Informado na Abertura',
                    'valor' => -$linha->valor_centavos,
                    'icone' => 'flag',
                    'cor' => 'cinza',
                    'compra' => false,
                ];
                continue;
            }
            $compras[] = [
                'id' => $lancamento->id,
                'titulo' => $categoria->nome ?? ($lancamento->descricao ?? 'Compra'),
                'detalhe' => $lancamento->descricao === null ? $quando : "$quando. {$lancamento->descricao}",
                'valor' => -$linha->valor_centavos,
                'icone' => $aparencia['icone'],
                'cor' => $aparencia['cor'],
                'compra' => $lancamento->tipo === TipoLancamento::CompraCartao->value,
            ];
        }

        // O restante de um pagamento parcial da fatura anterior e os juros (HU-18), no fim.
        $anterior = Formatador::nomeDoMes($mes->firstOfMonth()->subMonths(1));
        $pagamentos = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::PagamentoFatura->value,
                'Lancamentos.id IN' => $this->fetchTable('Financeiro.LinhasLancamento')->find()
                    ->select(['LinhasLancamento.lancamento_id'])
                    ->innerJoinWith('Faturas', fn(SelectQuery $faturas) => $faturas->where([
                        'Faturas.cartao_id' => $cartao->id,
                        'Faturas.mes' => $mes->firstOfMonth(),
                    ]))
                    ->where(['LinhasLancamento.conta_id' => $cartao->conta_id, 'LinhasLancamento.valor_centavos <' => 0]),
            ])
            ->orderBy(['Lancamentos.data' => 'ASC', 'Lancamentos.id' => 'ASC'])
            ->all();
        foreach ($pagamentos as $pagamento) {
            $entrou = 0;
            $juros = [];
            foreach ($pagamento->linhas as $linha) {
                if ($linha->conta_id === $cartao->conta_id && $linha->valor_centavos < 0) {
                    $entrou -= $linha->valor_centavos;
                } elseif ($linha->categoria_id !== null) {
                    $juros[] = $linha;
                }
            }
            $quando = Formatador::formatarData($pagamento->data);
            $restante = $entrou - array_sum(array_map(fn($linha): int => $linha->valor_centavos, $juros));
            if ($restante > 0) {
                $compras[] = [
                    'id' => $pagamento->id,
                    'titulo' => "Restante da fatura de $anterior",
                    'detalhe' => "Pagamento parcial em $quando",
                    'valor' => $restante,
                    'icone' => 'arrow-bend-down-right',
                    'cor' => 'cinza',
                    'compra' => false,
                ];
            }
            foreach ($juros as $linha) {
                $categoria = $categorias[$linha->categoria_id] ?? null;
                $aparencia = $categoria === null ? ['icone' => null, 'cor' => 'cinza'] : $lista->aparencia($categoria);
                $compras[] = [
                    'id' => $pagamento->id,
                    'titulo' => $categoria->nome ?? 'Juros',
                    'detalhe' => "$quando. Juros da fatura de $anterior",
                    'valor' => $linha->valor_centavos,
                    'icone' => $aparencia['icone'],
                    'cor' => $aparencia['cor'],
                    'compra' => false,
                ];
            }
        }

        return $compras;
    }

    /**
     * Uma compra no cartão do perfil aberto, parcela por parcela (HU-20): o mês da fatura, o
     * valor e se está travada. Travada é a parcela de fatura fechada (anterior à fatura aberta
     * hoje) ou paga (a aberta, com pagamento adiantado) (Arquitetura, Cartões). A fatura futura
     * não se paga (HU-18), então as travadas são sempre as primeiras. Nulo se o lançamento não
     * é uma compra no cartão.
     *
     * @return array{lancamento: \Financeiro\Model\Entity\Lancamento, cartao: \Financeiro\Model\Entity\Cartao, categoria_id: int, parcelas: list<array{numero: int, mes: \Cake\I18n\Date, valor: int, travada: bool}>, travadas: int, valor_travado: int}|null
     */
    public function parcelasDaCompra(int $lancamentoId, Date $hoje): ?array
    {
        /** @var \Financeiro\Model\Entity\Lancamento|null $lancamento */
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.id' => $lancamentoId,
                'Lancamentos.tipo' => TipoLancamento::CompraCartao->value,
                'Lancamentos.deleted_at IS' => null,
            ])
            ->first();
        if ($lancamento === null) {
            return null;
        }
        $doCartao = array_values(array_filter($lancamento->linhas, fn($linha): bool => $linha->fatura_id !== null));
        $categoria = current(array_filter($lancamento->linhas, fn($linha): bool => $linha->categoria_id !== null));
        if ($doCartao === [] || $categoria === false) {
            return null;
        }
        /** @var \Financeiro\Model\Entity\Cartao $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()
            ->contain(['Contas'])
            ->where(['Cartoes.conta_id' => $doCartao[0]->conta_id])
            ->firstOrFail();
        $meses = $this->fetchTable('Financeiro.Faturas')->find('list', valueField: 'mes')
            ->where(['Faturas.id IN' => array_map(fn($linha): int => $linha->fatura_id, $doCartao)])
            ->toArray();
        $aberta = $this->faturaAberta($cartao, $hoje);
        $abertaPaga = null;
        $parcelas = [];
        foreach ($doCartao as $linha) {
            $mes = $meses[$linha->fatura_id];
            if ($mes->equals($aberta)) {
                $abertaPaga ??= $this->fatura($cartao, $aberta, $hoje)['pago'] > 0;
            }
            $parcelas[] = [
                'numero' => $linha->parcela ?? 1,
                'mes' => $mes,
                'valor' => -$linha->valor_centavos,
                'travada' => $mes->lessThan($aberta) || ($mes->equals($aberta) && $abertaPaga),
            ];
        }
        usort($parcelas, fn(array $a, array $b): int => $a['numero'] <=> $b['numero']);
        $travadas = array_filter($parcelas, fn(array $parcela): bool => $parcela['travada']);

        return [
            'lancamento' => $lancamento,
            'cartao' => $cartao,
            'categoria_id' => $categoria->categoria_id,
            'parcelas' => $parcelas,
            'travadas' => count($travadas),
            'valor_travado' => Dinheiro::somar(...array_column($travadas, 'valor')),
        ];
    }

    /**
     * A fatura que recebe um mês: as datas, o total, o pago, o rolado e o que falta.
     *
     * @return array{id: int|null, mes: \Cake\I18n\Date, fecha_em: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, total: int, pago: int, rolado: int, falta: int, informado: int|null, situacao: string}
     */
    public function fatura(Cartao $cartao, Date $mes, Date $hoje): array
    {
        return $this->linhaDoTempo($cartao, $mes, $hoje, 0, 0)[0];
    }

    /**
     * O dia do último pagamento de uma fatura gravada.
     */
    public function pagaEm(int $faturaId): ?Date
    {
        $ultimo = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->select(['Lancamentos.data'])
            ->innerJoinWith('Linhas', fn(SelectQuery $linhas) => $linhas->where(['Linhas.fatura_id' => $faturaId]))
            ->where(['Lancamentos.deleted_at IS' => null, 'Lancamentos.tipo' => TipoLancamento::PagamentoFatura->value])
            ->orderBy(['Lancamentos.data' => 'DESC'])
            ->disableHydration()
            ->first();

        return $ultimo['data'] ?? null;
    }

    /**
     * O que foi comprado no cartão com competência no mês (D1), por categoria principal, do
     * maior para o menor.
     *
     * @return array{total: int, categorias: list<array{nome: string, icone: string|null, cor: string, total: int}>}
     */
    public function porCategoria(Cartao $cartao, Date $mes): array
    {
        $linhasDoCartao = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['LinhasLancamento.lancamento_id'])
            ->where(['LinhasLancamento.conta_id' => $cartao->conta_id]);
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]))
            ->where([
                'LinhasLancamento.categoria_id IS NOT' => null,
                'LinhasLancamento.competencia' => $mes->firstOfMonth(),
                'LinhasLancamento.lancamento_id IN' => $linhasDoCartao,
            ])
            ->all();
        $categorias = $this->fetchTable('Financeiro.Categorias')->find()->all()->indexBy('id')->toArray();
        $lista = new ListaDeCategorias();
        $porPrincipal = [];
        $total = 0;
        foreach ($linhas as $linha) {
            $categoria = $categorias[$linha->categoria_id] ?? null;
            if ($categoria === null || $categoria->grupo !== 'gasto') {
                continue;
            }
            $principal = $categoria->categoria_pai_id === null ? $categoria : ($categorias[$categoria->categoria_pai_id] ?? $categoria);
            $porPrincipal[$principal->id] ??= ['nome' => $principal->nome] + $lista->aparencia($principal) + ['total' => 0];
            $porPrincipal[$principal->id]['total'] += $linha->valor_centavos;
            $total += $linha->valor_centavos;
        }
        $lista = array_values($porPrincipal);
        usort($lista, fn(array $a, array $b): int => $b['total'] <=> $a['total'] ?: strcmp($a['nome'], $b['nome']));

        return ['total' => $total, 'categorias' => $lista];
    }

    /**
     * O limite e o que ele já tem de compromisso: o que falta pagar das faturas fechadas, da
     * aberta (a que recebe as compras de hoje) e das próximas, e o que sobra disponível (o limite
     * menos tudo que falta pagar).
     *
     * @return array{limite: int, fechadas: int, aberta: int, proximas: int, disponivel: int}
     */
    public function limite(Cartao $cartao, Date $hoje): array
    {
        $aberta = $this->faturaAberta($cartao, $hoje);
        $partes = ['fechadas' => 0, 'aberta' => 0, 'proximas' => 0];
        foreach ($this->movimentos($cartao) as $mes => $fatura) {
            $data = new Date($mes);
            $parte = $data->equals($aberta) ? 'aberta' : ($data->greaterThan($aberta) ? 'proximas' : 'fechadas');
            $partes[$parte] += self::falta($fatura);
        }

        return ['limite' => $cartao->limite_centavos] + $partes + ['disponivel' => $cartao->limite_centavos - array_sum($partes)];
    }

    /**
     * A fatura teve compras e não falta mais nada: foi paga (ou o resto passou para a seguinte).
     */
    public function quitada(Cartao $cartao, Date $mes): bool
    {
        $fatura = $this->movimentos($cartao)[$mes->firstOfMonth()->format('Y-m-d')] ?? null;

        return $fatura !== null && $fatura['total'] > 0 && self::falta($fatura) === 0;
    }

    /**
     * O total de cada fatura do ano de hoje, de janeiro até a aberta (a que recebe as compras
     * de hoje); em dezembro, até dezembro.
     *
     * @return array<int, int> Mês => total.
     */
    public function doAno(Cartao $cartao, Date $hoje): array
    {
        $movimentos = $this->movimentos($cartao);
        $ano = [];
        $aberta = $this->faturaAberta($cartao, $hoje);
        $ultimo = $aberta->year > $hoje->year ? 12 : max($hoje->month, $aberta->month);
        foreach (range(1, $ultimo) as $mes) {
            $ano[$mes] = $movimentos[sprintf('%d-%02d-01', $hoje->year, $mes)]['total'] ?? 0;
        }

        return $ano;
    }

    /**
     * O nome de uma situação, como na tela.
     */
    public static function rotulo(string $situacao): string
    {
        return self::SITUACOES[$situacao] ?? $situacao;
    }

    /**
     * "vence em" ou, na atrasada, "venceu em".
     */
    public static function vencimento(string $situacao): string
    {
        return $situacao === 'atrasada' ? 'venceu em' : 'vence em';
    }

    /**
     * @param array{total: int, pago: int, rolado: int} $fatura
     */
    private static function falta(array $fatura): int
    {
        return max(0, $fatura['total'] - $fatura['pago'] - $fatura['rolado']);
    }

    /**
     * @param array{vence_em: \Cake\I18n\Date, total: int, pago: int, rolado: int} $fatura
     */
    private static function situacao(Date $mes, array $fatura, Date $aberta, Date $hoje): string
    {
        return match (true) {
            $mes->greaterThan($aberta) => 'futura',
            $mes->equals($aberta) => 'aberta',
            $fatura['total'] <= 0 => $fatura['pago'] > 0 ? 'paga' : 'vazia',
            self::falta($fatura) === 0 => $fatura['rolado'] > 0 ? 'parcial' : 'paga',
            $fatura['pago'] > 0 => 'parcial',
            !$fatura['vence_em']->lessThan($hoje) => 'fechada',
            default => 'atrasada',
        };
    }

    private function ciclo(Cartao $cartao): CicloDoCartao
    {
        return new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);
    }

    /**
     * As faturas gravadas do cartão, com o total e o pago de cada uma.
     *
     * @return array<string, array{id: int, fecha_em: \Cake\I18n\Date, vence_em: \Cake\I18n\Date, total: int, pago: int, rolado: int, informado: int|null}> "AAAA-MM-01" => fatura.
     */
    private function movimentos(Cartao $cartao): array
    {
        $faturas = [];
        $porId = [];
        $gravadas = $this->fetchTable('Financeiro.Faturas')->find()
            ->where(['Faturas.cartao_id' => $cartao->id])
            ->orderBy(['Faturas.mes' => 'ASC'])
            ->all();
        foreach ($gravadas as $fatura) {
            $mes = $fatura->get('mes')->format('Y-m-d');
            $faturas[$mes] = [
                'id' => (int)$fatura->get('id'),
                'fecha_em' => $fatura->get('fecha_em'),
                'vence_em' => $fatura->get('vence_em'),
                'total' => 0,
                'pago' => 0,
                'rolado' => 0,
                'informado' => $fatura->get('total_informado_centavos') === null ? null : (int)$fatura->get('total_informado_centavos'),
            ];
            $porId[(int)$fatura->get('id')] = $mes;
        }
        if ($porId === []) {
            return [];
        }
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['LinhasLancamento.lancamento_id', 'LinhasLancamento.fatura_id', 'LinhasLancamento.valor_centavos', 'Lancamentos.tipo'])
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where(['Lancamentos.deleted_at IS' => null]))
            ->where([
                'LinhasLancamento.conta_id' => $cartao->conta_id,
                'LinhasLancamento.fatura_id IN' => array_keys($porId),
            ])
            ->disableHydration()
            ->all();
        // Pagamento: o que saiu da conta é pago; o que entrou além disso é o restante levado
        // para a fatura seguinte.
        $daConta = [];
        $doPagamento = array_values(array_unique(array_map(
            fn(array $linha): int => (int)$linha['lancamento_id'],
            array_filter($linhas->toList(), fn(array $linha): bool => $linha['_matchingData']['Lancamentos']['tipo'] === TipoLancamento::PagamentoFatura->value),
        )));
        if ($doPagamento !== []) {
            $saidas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
                ->select(['LinhasLancamento.lancamento_id', 'LinhasLancamento.valor_centavos'])
                ->where([
                    'LinhasLancamento.lancamento_id IN' => $doPagamento,
                    'LinhasLancamento.conta_id !=' => $cartao->conta_id,
                    'LinhasLancamento.valor_centavos <' => 0,
                ])
                ->disableHydration()
                ->all();
            foreach ($saidas as $saida) {
                $id = (int)$saida['lancamento_id'];
                $daConta[$id] = ($daConta[$id] ?? 0) - (int)$saida['valor_centavos'];
            }
        }
        foreach ($linhas as $linha) {
            $mes = $porId[(int)$linha['fatura_id']];
            $valor = (int)$linha['valor_centavos'];
            if ($linha['_matchingData']['Lancamentos']['tipo'] === TipoLancamento::PagamentoFatura->value && $valor > 0) {
                $id = (int)$linha['lancamento_id'];
                $pago = min($valor, $daConta[$id] ?? 0);
                $daConta[$id] = ($daConta[$id] ?? 0) - $pago;
                $faturas[$mes]['pago'] += $pago;
                $faturas[$mes]['rolado'] += $valor - $pago;
            } else {
                $faturas[$mes]['total'] -= $valor;
            }
        }

        return $faturas;
    }
}
