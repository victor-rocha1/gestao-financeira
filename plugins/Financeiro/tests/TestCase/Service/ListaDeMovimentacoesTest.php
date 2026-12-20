<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarConta;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Movimentações (HU-11): todos os tipos na mesma lista, filtros e o resumo do topo.
 * Valores fictícios.
 */
class ListaDeMovimentacoesTest extends TestCase
{
    use DadosDoPerfilTrait;

    private GravarLancamento $gravar;

    private int $envio = 300;

    /**
     * @var array<string, int>
     */
    private array $lancamentos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        $this->conexao->update('contas', ['nome' => 'Mãe'], ['id' => $this->ids['conta_mae']]);
        $this->conexao->update('categorias', ['nome' => 'Salário'], ['id' => $this->ids['categoria_salario']]);
        $this->ids['mercado'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'nome' => 'Mercado', 'icone' => 'shopping-cart', 'cor' => 'verde']);
        $this->ids['padaria'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['mercado'], 'nome' => 'Padaria']);
        $this->gravar = new GravarLancamento(new Date('2027-05-14'));
        $movimentar = new MovimentarConta($this->gravar);

        $this->lancamentos['salario'] = $movimentar->entrada($this->base(500000, '2027-05-05', ['conta_id' => $this->ids['conta_inter'], 'categoria_id' => $this->ids['categoria_salario']]))->id;
        $this->lancamentos['transferencia'] = $movimentar->transferir($this->base(50000, '2027-05-07', ['origem_id' => $this->ids['conta_inter'], 'destino_id' => $this->ids['conta_bradesco']]))->id;
        $this->lancamentos['padaria'] = $this->gasto('padaria', 9640, '2027-05-07', 'Pão de queijo');
        $this->lancamentos['refeicao'] = $this->gasto('categoria_refeicao', 8200, '2027-05-10', 'Jantar');
        $this->lancamentos['deposito'] = $movimentar->entrada($this->base(30000, '2027-05-11', ['conta_id' => $this->ids['conta_bradesco'], 'pessoa_id' => $this->ids['conta_mae']]))->id;
        $this->lancamentos['retirada'] = $movimentar->retirada($this->base(28735, '2027-05-12', ['conta_id' => $this->ids['conta_bradesco'], 'destino_id' => $this->ids['conta_mae'], 'pessoa_id' => $this->ids['conta_mae'], 'descricao' => 'Compras do mês dela']))->id;
        $this->lancamentos['abril'] = $this->gasto('padaria', 1000, '2027-04-20', null);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function base(int $centavos, string $data, array $dados): array
    {
        return $dados + [
            'valor_centavos' => $centavos,
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
            'pessoa_id' => null,
            'categoria_id' => null,
        ];
    }

    private function gasto(string $categoria, int $centavos, string $data, ?string $descricao): int
    {
        return (new LancarGasto($this->gravar))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $this->ids[$categoria],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date($data),
            'descricao' => $descricao,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    private function listar(array $filtros = []): array
    {
        return (new ListaDeMovimentacoes(new Date('2027-05-14')))->listar($filtros + ['periodo' => '2027-05', 'categoria' => null, 'conta' => null, 'busca' => '']);
    }

    /**
     * @param array<string, mixed> $resultado
     * @return list<string>
     */
    private function titulos(array $resultado): array
    {
        return array_column($resultado['itens'], 'titulo');
    }

    public function testTodosOsTiposNaMesmaListaDoMaisNovoParaOMaisAntigo(): void
    {
        $resultado = $this->listar();

        $this->assertSame(
            ['Retirada de Mãe', 'Depósito de Mãe', 'Categoria refeicao', 'Padaria', 'Entre suas contas', 'Salário'],
            $this->titulos($resultado),
        );
        $this->assertSame('Maio de 2027', $resultado['periodo']['rotulo']);
        $this->assertTrue($resultado['temAlguma']);
    }

    public function testCadaLinhaDizOQueFoi(): void
    {
        $itens = array_column($this->listar()['itens'], null, 'id');

        $padaria = $itens[$this->lancamentos['padaria']];
        $this->assertSame(['Padaria', 'Mercado. Pão de queijo', 'Conta inter', -9640, false, null], [$padaria['titulo'], $padaria['detalhe'], $padaria['conta'], $padaria['valor'], $padaria['neutro'], $padaria['marca']]);
        $this->assertSame(['shopping-cart', 'verde'], [$padaria['icone'], $padaria['cor']]);

        $transferencia = $itens[$this->lancamentos['transferencia']];
        $this->assertSame(['Transferência', 'Conta inter para Conta bradesco', 50000, true], [$transferencia['detalhe'], $transferencia['conta'], $transferencia['valor'], $transferencia['neutro']]);

        $salario = $itens[$this->lancamentos['salario']];
        $this->assertSame(['Salário', 'Entrada', 500000], [$salario['titulo'], $salario['detalhe'], $salario['valor']]);

        $retirada = $itens[$this->lancamentos['retirada']];
        $this->assertSame(['Retirada. Compras do mês dela', 'Conta bradesco', -28735, 'Mãe'], [$retirada['detalhe'], $retirada['conta'], $retirada['valor'], $retirada['marca']]);
        $this->assertSame('Mãe', $itens[$this->lancamentos['deposito']]['marca']);
    }

    public function testResumoSeparaRetiradaDeGasto(): void
    {
        $this->assertSame(
            ['receitas' => 500000, 'despesas' => 17840, 'retiradas' => 28735, 'sobra' => 482160],
            $this->listar()['resumo'],
        );
    }

    public function testExcluidoNaoApareceNemEntraNosTotais(): void
    {
        $this->gravar->excluir($this->lancamentos['refeicao'], 1);

        $resultado = $this->listar();

        $this->assertNotContains('Categoria refeicao', $this->titulos($resultado));
        $this->assertSame(9640, $resultado['resumo']['despesas']);
    }

    public function testBuscaPelaDescricao(): void
    {
        $this->assertSame(['Padaria'], $this->titulos($this->listar(['busca' => 'pão de'])));
        $this->assertSame(['Categoria refeicao'], $this->titulos($this->listar(['busca' => 'JANTAR'])));
        $this->assertSame(['Padaria'], $this->titulos($this->listar(['busca' => '96,40'])));
        $this->assertSame([], $this->titulos($this->listar(['busca' => 'nada disso'])));
    }

    public function testAnoTodoComACategoriaPrincipal(): void
    {
        $resultado = $this->listar(['periodo' => '2027', 'categoria' => $this->ids['mercado']]);

        $this->assertSame(['Padaria', 'Padaria'], $this->titulos($resultado));
        $this->assertSame('Ano de 2027', $resultado['periodo']['rotulo']);
        $this->assertSame(['nome' => 'Mercado', 'total' => 10640, 'media' => 2128, 'meses' => [5 => 9640, 4 => 1000, 3 => 0, 2 => 0, 1 => 0]], $resultado['categoria']);
    }

    public function testFiltroPorConta(): void
    {
        $this->assertSame(
            ['Retirada de Mãe', 'Depósito de Mãe', 'Entre suas contas'],
            $this->titulos($this->listar(['conta' => $this->ids['conta_bradesco']])),
        );
    }

    public function testPeriodoInvalidoVaiParaOMesDeHoje(): void
    {
        foreach (['', 'maio', '2027-13', '1999-01'] as $periodo) {
            $this->assertSame('2027-05', $this->listar(['periodo' => $periodo])['periodo']['valor'], $periodo);
        }
    }

    public function testMesSemNadaETemAlguma(): void
    {
        $resultado = $this->listar(['periodo' => '2027-02']);

        $this->assertSame([], $resultado['itens']);
        $this->assertTrue($resultado['temAlguma']);
        $this->assertSame(['receitas' => 0, 'despesas' => 0, 'retiradas' => 0, 'sobra' => 0], $resultado['resumo']);
    }

    public function testPeriodosParaEscolher(): void
    {
        $periodos = ListaDeMovimentacoes::periodos(new Date('2027-03-10'));

        $this->assertSame(['2027' => 'Ano de 2027', '2027-03' => 'Março de 2027', '2027-02' => 'Fevereiro de 2027', '2027-01' => 'Janeiro de 2027'], $periodos);
    }
}
