<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\I18n\Date;
use Financeiro\Enum\TipoConta;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;

/**
 * Movimentações do perfil Pessoal (HU-11): a lista por dia com os filtros e o resumo do topo.
 * A lista longa aparece por partes ("Carregar mais").
 */
class MovimentacoesController extends AppController
{
    public const POR_PAGINA = 50;

    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        $consulta = $this->request->getQueryParams();
        $numero = fn(string $campo): ?int => is_string($consulta[$campo] ?? null) && ctype_digit($consulta[$campo]) ? (int)$consulta[$campo] : null;
        $filtros = [
            'periodo' => is_string($consulta['periodo'] ?? null) ? $consulta['periodo'] : '',
            'categoria' => $numero('categoria'),
            'conta' => $numero('conta'),
            'busca' => is_string($consulta['busca'] ?? null) ? mb_substr(trim($consulta['busca']), 0, 100) : '',
        ];
        $resultado = (new ListaDeMovimentacoes($hoje))->listar($filtros);
        $pagina = max(1, min($numero('pagina') ?? 1, 1000));
        $mostrar = $pagina * self::POR_PAGINA;

        $subtitulo = $resultado['periodo']['rotulo'];
        if ($resultado['categoria'] !== null) {
            $subtitulo = 'Só ' . $resultado['categoria']['nome'] . ', ' . mb_strtolower($subtitulo);
        }

        $this->set([
            'titulo' => 'Movimentações',
            'subtitulo' => $subtitulo,
            'secao' => 'movimentacoes',
            'resultado' => $resultado,
            'itens' => array_slice($resultado['itens'], 0, $mostrar),
            'proxima' => count($resultado['itens']) > $mostrar
                ? ['?' => array_filter(['pagina' => $pagina + 1, 'periodo' => $resultado['periodo']['valor']] + $filtros, fn($valor): bool => $valor !== null && $valor !== '')]
                : null,
            'filtros' => ['periodo' => $resultado['periodo']['valor']] + $filtros,
            'filtrando' => $filtros['categoria'] !== null || $filtros['conta'] !== null || $filtros['busca'] !== '',
            'periodos' => ListaDeMovimentacoes::periodos($hoje),
            'categorias' => $this->opcoesDeCategoria(),
            'contas' => $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
                ->where(['Contas.tipo IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo())])
                ->orderBy(['Contas.id' => 'ASC'])
                ->toArray(),
            'pessoas' => $this->fetchTable('Financeiro.Contas')->find('list', valueField: 'nome')
                ->where(['Contas.tipo' => TipoConta::Pessoa->value, 'Contas.arquivada_em IS' => null])
                ->toArray(),
        ]);
    }

    /**
     * Gastos (principais e, embaixo, as subcategorias) e entradas, para o filtro.
     *
     * @return array<string, array<int, string>>
     */
    private function opcoesDeCategoria(): array
    {
        $resumo = (new ListaDeCategorias())->resumo();
        $gastos = [];
        foreach ($resumo['gastos'] as $item) {
            $gastos[$item['categoria']->id] = $item['categoria']->nome;
            foreach ($item['subcategorias'] as $subcategoria) {
                $gastos[$subcategoria->id] = '— ' . $subcategoria->nome;
            }
        }
        $entradas = [];
        foreach ($resumo['entradas'] as $categoria) {
            $entradas[$categoria->id] = $categoria->nome;
        }

        return array_filter(['Gastos' => $gastos, 'Entradas' => $entradas]);
    }
}
