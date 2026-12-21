<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Categoria;
use Financeiro\Model\Entity\Recorrencia;

/**
 * O checklist do mês (HU-31): as contas fixas, faturas e aplicações, cada uma paga ou não, e as
 * assinaturas, cobradas ou não. Marca sozinho pelo registro do mês, até hoje:
 * - conta fixa e assinatura: um lançamento com gasto na categoria (ou numa subcategoria dela)
 *   e, se a recorrência diz de onde sai, com uma linha nessa conta ou cartão. Um lançamento
 *   marca uma recorrência só, na ordem do dia e do cadastro;
 * - fatura: a fatura do cartão que vence no mês está paga (HU-18);
 * - aplicação: um aporte no investimento (HU-24).
 * Sem registro, vale a marca feita à mão para o mês (`recorrencias_marcadas`). A assinatura
 * não se marca à mão.
 *
 * @phpstan-type Item array{id: int, tipo: \Financeiro\Enum\TipoRecorrencia, nome: string, valor: int, vence_em: \Cake\I18n\Date, paga: bool, vencida: bool, dia: int, origem: 'lancamento'|'mao'|'nada'|null, quando: \Cake\I18n\Date|null, conta: string|null, conta_tipo: string|null, categoria_id: int|null, cartao_id: int|null, fatura: \Cake\I18n\Date|null, investimento_id: int|null, icone: string|null, cor: string|null}
 */
final class ChecklistDoMes
{
    use LocatorAwareTrait;

    private ListaDeCategorias $categorias;

    /**
     * @param \Cake\I18n\Date $hoje
     */
    public function __construct(private readonly Date $hoje)
    {
        $this->categorias = new ListaDeCategorias();
    }

    /**
     * @param \Cake\I18n\Date $mes Qualquer dia do mês.
     * @return array{mes: \Cake\I18n\Date, contas: list<Item>, assinaturas: list<Item>, total: int, pagas: int, falta: int, mensal: int, cobrado: int}
     */
    public function ler(Date $mes): array
    {
        $mes = $mes->firstOfMonth();
        $recorrencias = $this->recorrencias($mes);
        $ate = $mes->lastOfMonth()->lessThan($this->hoje) ? $mes->lastOfMonth() : $this->hoje;
        $gastos = $ate->lessThan($mes) ? [] : $this->gastos($mes, $ate);
        $maos = $this->marcadas($mes);

        // Primeiro o gasto da própria categoria; só o que sobrar vale para a conta da principal.
        $doGasto = [];
        foreach (['categorias', 'principais'] as $chave) {
            foreach ($recorrencias as $recorrencia) {
                $tipo = TipoRecorrencia::from((string)$recorrencia->get('tipo'));
                if (!isset($doGasto[$recorrencia->id]) && in_array($tipo, [TipoRecorrencia::ContaFixa, TipoRecorrencia::Assinatura], true)) {
                    $doGasto[$recorrencia->id] = $this->usarGasto($recorrencia, $gastos, $chave);
                }
            }
        }

        $contas = [];
        $assinaturas = [];
        foreach ($recorrencias as $recorrencia) {
            $item = $this->item($recorrencia, $mes);
            $tipo = $item['tipo'];
            $registro = match ($tipo) {
                TipoRecorrencia::ContaFixa, TipoRecorrencia::Assinatura => $doGasto[$recorrencia->id] ?? null,
                TipoRecorrencia::Fatura => $this->fatura($recorrencia, $mes, $item),
                TipoRecorrencia::Aplicacao => $ate->lessThan($mes) ? null : $this->aporte($recorrencia, $mes, $ate),
            };
            if ($item['origem'] === 'nada') {
                $item['paga'] = true;
            } elseif ($registro !== null) {
                $item = ['paga' => true, 'origem' => 'lancamento', 'quando' => $registro] + $item;
            } elseif ($tipo->temCaixa() && isset($maos[$item['id']])) {
                $item = ['paga' => true, 'origem' => 'mao', 'quando' => $maos[$item['id']]] + $item;
            }
            $item['vencida'] = !$item['paga'] && $item['vence_em']->lessThan($this->hoje);
            if ($tipo === TipoRecorrencia::Assinatura) {
                $assinaturas[] = $item;
            } else {
                $contas[] = $item;
            }
        }
        // As abertas primeiro, cada grupo pelo vencimento (a ordem do cadastro desempata).
        usort($contas, fn(array $a, array $b): int => [$a['paga'], $a['vence_em'], $a['id']] <=> [$b['paga'], $b['vence_em'], $b['id']]);

        $abertas = array_filter($contas, fn(array $item): bool => !$item['paga']);

        return [
            'mes' => $mes,
            'contas' => $contas,
            'assinaturas' => $assinaturas,
            'total' => count($contas),
            'pagas' => count($contas) - count($abertas),
            'falta' => array_sum(array_column($abertas, 'valor')),
            'mensal' => array_sum(array_column($assinaturas, 'valor')),
            'cobrado' => array_sum(array_column(array_filter($assinaturas, fn(array $item): bool => $item['paga']), 'valor')),
        ];
    }

    /**
     * De onde sai, como nas telas: "conta Inter", "cartão Inter". O nome que já começa com a
     * palavra não a repete; o investimento vai só pelo nome.
     */
    public static function onde(?string $nome, ?string $tipo): ?string
    {
        if ($nome === null || $nome === '') {
            return null;
        }
        $palavra = match ($tipo) {
            'cartao' => 'cartão',
            'investimento' => '',
            default => 'conta',
        };
        if ($palavra === '') {
            return $nome;
        }
        if (mb_stripos($nome, $palavra) === 0) {
            return $palavra . mb_substr($nome, mb_strlen($palavra));
        }

        return "$palavra $nome";
    }

    /**
     * @return list<\Financeiro\Model\Entity\Recorrencia>
     */
    private function recorrencias(Date $mes): array
    {
        /** @var list<\Financeiro\Model\Entity\Recorrencia> */
        return $this->fetchTable('Financeiro.Recorrencias')->find()
            ->contain(['Categorias', 'Contas', 'Investimentos.Contas'])
            ->where([
                'Recorrencias.tipo IN' => array_column(TipoRecorrencia::cases(), 'value'),
                'Recorrencias.inicia_em <=' => $mes,
                'OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => $mes],
            ])
            ->orderBy(['Recorrencias.dia_vencimento' => 'ASC', 'Recorrencias.id' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * O item ainda sem registro: o vencimento cai no último dia quando o mês é mais curto.
     *
     * @return Item
     */
    private function item(Recorrencia $recorrencia, Date $mes): array
    {
        $dia = min((int)$recorrencia->get('dia_vencimento'), (int)$mes->lastOfMonth()->day);
        $conta = $recorrencia->get('conta');
        $investimento = $recorrencia->get('investimento');
        $categoria = $recorrencia->get('categoria');
        // Ícone e cor da categoria (os da principal, na subcategoria), como a assinatura aparece no Início.
        $aparencia = $categoria instanceof Categoria ? $this->categorias->aparencia($categoria) : ['icone' => null, 'cor' => null];

        return [
            'id' => (int)$recorrencia->id,
            'tipo' => TipoRecorrencia::from((string)$recorrencia->get('tipo')),
            'nome' => (string)$recorrencia->get('nome'),
            'valor' => (int)$recorrencia->get('valor_centavos'),
            'dia' => (int)$recorrencia->get('dia_vencimento'),
            'vence_em' => $mes->day($dia),
            'paga' => false,
            'vencida' => false,
            'origem' => null,
            'quando' => null,
            'conta' => $investimento?->conta?->nome ?? $conta?->nome,
            'conta_tipo' => $investimento !== null ? 'investimento' : $conta?->tipo,
            'categoria_id' => $recorrencia->get('categoria_id') === null ? null : (int)$recorrencia->get('categoria_id'),
            'cartao_id' => null,
            'fatura' => null,
            'investimento_id' => $investimento?->id,
            'icone' => $aparencia['icone'],
            'cor' => $aparencia['cor'],
        ];
    }

    /**
     * Os gastos e as compras no cartão do mês, até hoje, com as categorias de gasto, a principal
     * de cada uma e as contas das linhas, na ordem da data. Juros no pagamento da fatura e os
     * outros tipos de lançamento não marcam conta fixa.
     *
     * @return array<int, array{data: \Cake\I18n\Date, categorias: array<int, true>, principais: array<int, true>, contas: array<int, true>}>
     */
    private function gastos(Date $mes, Date $ate): array
    {
        $pais = $this->fetchTable('Financeiro.Categorias')->find()
            ->select(['id', 'categoria_pai_id'])
            ->where(['Categorias.grupo' => 'gasto'])
            ->disableHydration()
            ->all()
            ->combine('id', 'categoria_pai_id')
            ->toArray();
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['LinhasLancamento.lancamento_id', 'LinhasLancamento.categoria_id', 'LinhasLancamento.conta_id', 'Lancamentos.data'])
            ->innerJoinWith('Lancamentos', fn(SelectQuery $lancamentos) => $lancamentos->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo IN' => [TipoLancamento::Gasto->value, TipoLancamento::CompraCartao->value],
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $ate,
            ]))
            ->orderBy(['Lancamentos.data' => 'ASC', 'LinhasLancamento.lancamento_id' => 'ASC'])
            ->disableHydration()
            ->all();
        $gastos = [];
        foreach ($linhas as $linha) {
            $id = (int)$linha['lancamento_id'];
            $gastos[$id] ??= ['data' => $linha['_matchingData']['Lancamentos']['data'], 'categorias' => [], 'principais' => [], 'contas' => []];
            $categoria = $linha['categoria_id'];
            if ($categoria !== null && array_key_exists((int)$categoria, $pais)) {
                $gastos[$id]['categorias'][(int)$categoria] = true;
                $gastos[$id]['principais'][(int)($pais[(int)$categoria] ?? $categoria)] = true;
            }
            if ($linha['conta_id'] !== null) {
                $gastos[$id]['contas'][(int)$linha['conta_id']] = true;
            }
        }

        return array_filter($gastos, fn(array $gasto): bool => $gasto['categorias'] !== []);
    }

    /**
     * O primeiro lançamento que serve para a recorrência, tirado da lista para não marcar outra.
     * Com `categorias`, só o gasto na própria categoria; com `principais`, também o de uma
     * subcategoria dela.
     *
     * @param array<int, array{data: \Cake\I18n\Date, categorias: array<int, true>, principais: array<int, true>, contas: array<int, true>}> $gastos
     * @param 'categorias'|'principais' $chave
     */
    private function usarGasto(Recorrencia $recorrencia, array &$gastos, string $chave): ?Date
    {
        $categoria = (int)$recorrencia->get('categoria_id');
        $conta = $recorrencia->get('conta_id');
        foreach ($gastos as $id => $gasto) {
            if (isset($gasto[$chave][$categoria]) && ($conta === null || isset($gasto['contas'][(int)$conta]))) {
                unset($gastos[$id]);

                return $gasto['data'];
            }
        }

        return null;
    }

    /**
     * A fatura do cartão que vence no mês: o valor previsto é o que falta (ou o total, se já
     * paga) e o vencimento é o dela. Paga (ou com o resto passado para a próxima): a data do
     * último pagamento. Fechada sem compras: nada a pagar (origem `nada`).
     *
     * @param Item $item
     */
    private function fatura(Recorrencia $recorrencia, Date $mes, array &$item): ?Date
    {
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->where(['Cartoes.conta_id' => (int)$recorrencia->get('conta_id')])->first();
        if ($cartao === null) {
            return null;
        }
        $fatura = (new FaturasDoCartao())->fatura($cartao, $mes, $this->hoje);
        $paga = $fatura['situacao'] === 'paga' || ($fatura['situacao'] === 'parcial' && $fatura['falta'] === 0);
        $item = ['valor' => $paga ? $fatura['total'] : $fatura['falta'], 'vence_em' => $fatura['vence_em'], 'cartao_id' => (int)$cartao->id, 'fatura' => $fatura['mes']] + $item;
        if ($fatura['situacao'] === 'vazia') {
            $item['origem'] = 'nada';

            return null;
        }
        if (!$paga || $fatura['id'] === null) {
            return null;
        }
        $ultimo = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->select(['Lancamentos.data'])
            ->innerJoinWith('Linhas', fn(SelectQuery $linhas) => $linhas->where(['Linhas.fatura_id' => $fatura['id']]))
            ->where(['Lancamentos.deleted_at IS' => null, 'Lancamentos.tipo' => TipoLancamento::PagamentoFatura->value])
            ->orderBy(['Lancamentos.data' => 'DESC'])
            ->disableHydration()
            ->first();

        return $ultimo['data'] ?? $this->hoje;
    }

    /**
     * O primeiro aporte do mês, até hoje, na conta do investimento.
     */
    private function aporte(Recorrencia $recorrencia, Date $mes, Date $ate): ?Date
    {
        $conta = $recorrencia->get('investimento')?->conta_id;
        if ($conta === null) {
            return null;
        }
        $aporte = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->select(['Lancamentos.data'])
            ->innerJoinWith('Linhas', fn(SelectQuery $linhas) => $linhas->where(['Linhas.conta_id' => (int)$conta]))
            ->where([
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.tipo' => TipoLancamento::Aporte->value,
                'Lancamentos.data >=' => $mes,
                'Lancamentos.data <=' => $ate,
            ])
            ->orderBy(['Lancamentos.data' => 'ASC'])
            ->disableHydration()
            ->first();

        return $aporte['data'] ?? null;
    }

    /**
     * As marcas à mão do mês, com o dia em que foram feitas (no fuso do sistema).
     *
     * @return array<int, \Cake\I18n\Date>
     */
    private function marcadas(Date $mes): array
    {
        $marcas = [];
        foreach ($this->fetchTable('Financeiro.RecorrenciasMarcadas')->find()->where(['RecorrenciasMarcadas.competencia' => $mes])->all() as $marca) {
            $quando = $marca->get('created_at');
            $marcas[(int)$marca->get('recorrencia_id')] = $quando === null ? $this->hoje : new Date($quando->setTimezone('America/Sao_Paulo')->format('Y-m-d'));
        }

        return $marcas;
    }
}
