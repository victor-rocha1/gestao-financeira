<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Utility\Text;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\FaixaDoOrcamento;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Categoria;

/**
 * O orçamento de um mês no perfil aberto (HU-28): o total só das categorias com limite, cada
 * uma da mais usada para a menos, e as que gastaram sem limite, fora do total. O gasto é o do
 * GastosPorCategoria; o limite, o do LimitesDoOrcamento.
 */
final class OrcamentoDoMes
{
    use LocatorAwareTrait;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @return array{
     *     mes: \Cake\I18n\Date,
     *     total: array{gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}|null,
     *     itens: list<array{categoria: \Financeiro\Model\Entity\Categoria, principal: string|null, jaContada: bool, gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}>,
     *     semLimite: list<array{categoria: \Financeiro\Model\Entity\Categoria, gasto: int, menos: list<string>}>
     * }
     *
     * `total` é nulo quando nenhuma categoria tem limite no mês. `resta` negativo: passou.
     * `principal`: o nome da principal, na subcategoria. `jaContada`: a subcategoria de uma
     * principal que também tem limite; o total já a conta na principal. `menos`: as
     * subcategorias que saíram do gasto da principal sem limite: as que têm limite próprio e as
     * das contas fixas e assinaturas, que não têm limite.
     */
    public function ler(Date $mes): array
    {
        $mes = $mes->firstOfMonth();
        $doOrcamento = new LimitesDoOrcamento();
        $limites = $doOrcamento->doMes($mes);
        $fixas = $doOrcamento->fixas($mes);
        $gastos = $this->somaDoMes($mes, false);
        /** @var array<int, \Financeiro\Model\Entity\Categoria> $todas */
        $todas = $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.grupo' => 'gasto'])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->all()
            ->indexBy('id')
            ->toArray();
        $comLimite = array_filter($todas, fn(Categoria $categoria): bool => isset($limites[$categoria->id]));
        $dasSubcategorias = $fixas === [] && array_filter($comLimite, fn(Categoria $categoria): bool => $categoria->categoria_pai_id !== null) === [] ? [] : $this->somaDoMes($mes, true);

        $itens = [];
        $menos = [];
        foreach ($comLimite as $id => $categoria) {
            $pai = $categoria->categoria_pai_id === null ? null : ($todas[$categoria->categoria_pai_id] ?? null);
            $gasto = ($pai === null ? $gastos : $dasSubcategorias)[$id] ?? 0;
            if ($pai !== null) {
                $menos[$pai->id][$categoria->nome] = $gasto;
            }
            if ($gasto > 0 || $categoria->arquivada_em === null) {
                $itens[] = ['categoria' => $categoria, 'principal' => $pai?->nome, 'jaContada' => $pai !== null && isset($limites[$pai->id])]
                    + self::uso($gasto, $limites[$id]);
            }
        }
        foreach (array_intersect_key($todas, $fixas) as $id => $categoria) {
            if ($categoria->categoria_pai_id !== null && ($dasSubcategorias[$id] ?? 0) > 0) {
                $menos[$categoria->categoria_pai_id][$categoria->nome] = $dasSubcategorias[$id];
            }
        }
        $semLimite = [];
        foreach ($todas as $id => $categoria) {
            $gasto = ($gastos[$id] ?? 0) - array_sum($menos[$id] ?? []);
            if ($categoria->categoria_pai_id === null && !isset($limites[$id]) && $gasto > 0) {
                $semLimite[] = ['categoria' => $categoria, 'gasto' => $gasto, 'menos' => array_keys($menos[$id] ?? [])];
            }
        }
        // Da mais usada para a menos, pela fração exata (a porcentagem arredondada empata).
        usort($itens, fn(array $a, array $b): int => $b['gasto'] * $a['limite'] <=> $a['gasto'] * $b['limite']);
        usort($semLimite, fn(array $a, array $b): int => $b['gasto'] <=> $a['gasto']);
        $noTotal = array_filter($itens, fn(array $item): bool => !$item['jaContada']);

        return [
            'mes' => $mes,
            'total' => $noTotal === [] ? null : self::uso(
                array_sum(array_column($noTotal, 'gasto')),
                array_sum(array_column($noTotal, 'limite')),
            ),
            'itens' => $itens,
            'semLimite' => $semLimite,
        ];
    }

    /**
     * O que os campos dos tetos mostram, no Orçamento e na Abertura: valem do primeiro mês que
     * aceita teto em diante.
     *
     * @param array<string, array<int, mixed>> $digitados O que voltou com erro, por grupo (tetos, faturas, investimentos).
     * @param array<string, array<int, string>> $erros
     * @return array<string, mixed>
     */
    public function camposDosTetos(array $digitados = [], array $erros = []): array
    {
        $mes = DefinirLimite::primeiroMes($this->hoje);
        $limites = new LimitesDoOrcamento();
        $vazio = ['tetos' => [], 'faturas' => [], 'investimentos' => []];

        return [
            'faturas' => $this->faturasAbertas(),
            'investimentos' => $this->quantoGuardar($mes),
            'semTeto' => $limites->semLimite($mes),
            'categorias' => (new ListaDeCategorias())->resumo()['gastos'],
            'atuais' => $limites->doMes($mes),
            'gastos' => $this->gastos($mes),
            'digitados' => $digitados + $vazio,
            'erros' => $erros + $vazio,
            'mes' => $mes,
        ];
    }

    /**
     * Os cartões ativos, com a fatura que recebe as compras de hoje e quanto ela já tem.
     *
     * @return list<array{cartao: \Financeiro\Model\Entity\Cartao, mes: \Cake\I18n\Date, total: int}>
     */
    public function faturasAbertas(): array
    {
        $faturas = new FaturasDoCartao();
        $abertas = [];
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $mes = $faturas->faturaAberta($cartao, $this->hoje);
            $abertas[] = ['cartao' => $cartao, 'mes' => $mes, 'total' => $faturas->fatura($cartao, $mes, $this->hoje)['total']];
        }

        return $abertas;
    }

    /**
     * O que ainda vai cair no mês de hoje: as contas fixas, as assinaturas e as avulsas não pagas,
     * na categoria delas e na principal dela. Nos outros meses, nada.
     *
     * @return array<int, int> Categoria => centavos.
     */
    public function previstos(Date $mes): array
    {
        if (!$mes->firstOfMonth()->equals($this->hoje->firstOfMonth())) {
            return [];
        }
        $principais = $this->fetchTable('Financeiro.Categorias')->find('list', valueField: 'categoria_pai_id')
            ->where(['Categorias.categoria_pai_id IS NOT' => null])
            ->toArray();
        $previstos = [];
        foreach ((new ContasAPagarDoMes())->ler($this->hoje)['pendentes'] as $conta) {
            $categoria = $conta['categoria_id'];
            foreach (array_filter([$categoria, $principais[$categoria] ?? null]) as $id) {
                $previstos[$id] = ($previstos[$id] ?? 0) + $conta['valor'];
            }
        }

        return $previstos;
    }

    /**
     * Como o teto fecha o mês quando o que ainda vai cair for pago.
     *
     * @param array{gasto: int, limite: int, ...} $item
     * @return array{gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}
     */
    public static function fechamento(array $item, int $previsto): array
    {
        return self::uso($item['gasto'] + $previsto, $item['limite']);
    }

    /**
     * O que já foi gasto no mês, em cada categoria: a principal soma as partes dela.
     *
     * @return array<int, int> Categoria => centavos.
     */
    public function gastos(Date $mes): array
    {
        return $this->somaDoMes($mes, false) + $this->somaDoMes($mes, true);
    }

    /**
     * @return array<int, int> Principal (ou cada categoria) => centavos.
     */
    private function somaDoMes(Date $mes, bool $cadaUma): array
    {
        return array_map(
            fn(array $meses): int => $meses[$mes->format('Y-m')] ?? 0,
            (new GastosPorCategoria($this->hoje))->porMes($mes->firstOfMonth(), $mes->lastOfMonth(), $cadaUma),
        );
    }

    /**
     * "Transporte, sem Gasolina": o que ficou no gasto de uma principal sem limite.
     *
     * @param array{categoria: \Financeiro\Model\Entity\Categoria, menos: list<string>, ...} $item De `semLimite`.
     */
    public static function nomeSemLimite(array $item): string
    {
        return $item['categoria']->nome . ($item['menos'] === [] ? '' : ', sem ' . Text::toList($item['menos'], 'e'));
    }

    /**
     * As metas que não são de categoria (HU-27), fora do total para nada contar duas vezes: a
     * fatura de cada cartão com meta (a que vence no mês e, no mês de hoje, também a aberta, que
     * recebe as compras de agora) e quanto guardar em cada investimento das contas fixas.
     *
     * @return list<array{tipo: 'fatura'|'guardar', nome: string, mes: \Cake\I18n\Date, cartao_id: int|null, investimento_id: int|null, gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}>
     */
    public function metas(Date $mes): array
    {
        $mes = $mes->firstOfMonth();
        if ($mes->lessThan(new Date(GravarLancamento::INICIO))) {
            return [];
        }
        $metas = [];
        $faturas = new FaturasDoCartao();
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            if ($cartao->meta_fatura_centavos === null) {
                continue;
            }
            $aberta = $faturas->faturaAberta($cartao, $this->hoje);
            $meses = $mes->equals($this->hoje->firstOfMonth()) && $aberta->greaterThan($mes) ? [$mes, $aberta] : [$mes];
            foreach ($meses as $daFatura) {
                $metas[] = ['tipo' => 'fatura', 'nome' => (string)$cartao->conta?->nome, 'mes' => $daFatura, 'cartao_id' => (int)$cartao->id, 'investimento_id' => null]
                    + self::uso($faturas->fatura($cartao, $daFatura, $this->hoje)['total'], $cartao->meta_fatura_centavos);
            }
        }
        foreach ($this->quantoGuardar($mes) as $item) {
            $metas[] = ['tipo' => 'guardar', 'nome' => $item['nome'], 'mes' => $mes, 'cartao_id' => null, 'investimento_id' => $item['investimento_id']]
                + self::uso($item['guardado'], $item['valor']);
        }

        return $metas;
    }

    /**
     * Quanto guardar por mês em cada investimento (as aplicações das contas fixas) e o já guardado.
     *
     * @return list<array{id: int, nome: string, investimento_id: int|null, valor: int, guardado: int}>
     */
    private function quantoGuardar(Date $mes): array
    {
        $itens = [];
        foreach ((new ChecklistDoMes($this->hoje))->ler($mes)['contas'] as $item) {
            if ($item['tipo'] === TipoRecorrencia::Aplicacao) {
                $itens[] = ['id' => $item['id'], 'nome' => $item['nome'], 'investimento_id' => $item['investimento_id'],
                    'valor' => $item['previsto'], 'guardado' => $item['paga'] ? $item['valor'] : 0];
            }
        }

        return $itens;
    }

    /**
     * @return array{gasto: int, limite: int, resta: int, porcentagem: int, faixa: \Financeiro\Enum\FaixaDoOrcamento}
     */
    private static function uso(int $gasto, int $limite): array
    {
        // Arredonda meio para cima, sem float. Um estorno maior que o gasto do mês (HU-36) é 0%.
        $porcentagem = intdiv(200 * max(0, $gasto) + $limite, 2 * $limite);

        return [
            'gasto' => $gasto,
            'limite' => $limite,
            'resta' => $limite - $gasto,
            'porcentagem' => $porcentagem,
            'faixa' => FaixaDoOrcamento::daPorcentagem($porcentagem),
        ];
    }
}
