<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use App\Apoio\Formatador;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\PagarFatura;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarConta;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\SaldosDasContas;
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
        // Entrada sobe, saída desce.
        $this->assertSame('arrow-up', $salario['icone']);

        $retirada = $itens[$this->lancamentos['retirada']];
        $this->assertSame(['Retirada. Compras do mês dela', 'Conta bradesco', -28735, 'Mãe'], [$retirada['detalhe'], $retirada['conta'], $retirada['valor'], $retirada['marca']]);
        $this->assertSame('Mãe', $itens[$this->lancamentos['deposito']]['marca']);
        $this->assertSame(['arrow-up', 'arrow-down'], [$itens[$this->lancamentos['deposito']]['icone'], $retirada['icone']]);
    }

    public function testRendimentoDeInvestimentoNaoEReceita(): void
    {
        $antes = $this->listar()['resumo'];
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação de exemplo']);
        $outra = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Outra aplicação']);
        $categoria = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos']);
        $id = $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'rendimento',
            'data' => '2027-05-13',
            'valor_total_centavos' => 2300,
            'linhas' => [
                ['conta_id' => $conta, 'valor_centavos' => -2000],
                ['conta_id' => $outra, 'valor_centavos' => -300],
                ['categoria_id' => $categoria, 'valor_centavos' => 2300, 'competencia' => '2027-05-01'],
            ],
        ])->id;

        $resultado = $this->listar();
        $rendimento = array_column($resultado['itens'], null, 'id')[$id];

        $this->assertSame(
            ['Rendimento', 'Saldo atualizado', 'Aplicação de exemplo, Outra aplicação', -2300, 'trend-up', 'verde'],
            [$rendimento['titulo'], $rendimento['detalhe'], $rendimento['conta'], $rendimento['valor'], $rendimento['icone'], $rendimento['cor']],
        );
        $this->assertSame($antes, $resultado['resumo']);
    }

    public function testAplicacaoEResgateSaoNeutrosESaemDaSobra(): void
    {
        $antes = $this->listar()['resumo'];
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação de exemplo']);
        $conta = $this->conexao->execute('SELECT nome FROM contas WHERE id = ?', [$this->ids['conta_inter']])->fetchColumn(0);
        $criar = fn(string $tipo, int $total, array $linhas): int => $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => $tipo,
            'data' => '2027-05-13',
            'valor_total_centavos' => $total,
            'linhas' => $linhas,
        ])->id;
        $aporte = $criar('aporte', 50000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -50000],
            ['conta_id' => $aplicacao, 'valor_centavos' => 50000],
        ]);
        $resgate = $criar('resgate', 30000, [
            ['conta_id' => $aplicacao, 'valor_centavos' => -30000],
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 30000],
        ]);

        $resultado = $this->listar();
        $itens = array_column($resultado['itens'], null, 'id');

        $this->assertSame(['Aplicação', 'Investimento', "$conta para Aplicação de exemplo", 50000, true], [
            $itens[$aporte]['titulo'], $itens[$aporte]['detalhe'], $itens[$aporte]['conta'], $itens[$aporte]['valor'], $itens[$aporte]['neutro'],
        ]);
        $this->assertSame(
            ['Resgate', 'Investimento', "Aplicação de exemplo para $conta", 30000, true],
            [$itens[$resgate]['titulo'], $itens[$resgate]['detalhe'], $itens[$resgate]['conta'], $itens[$resgate]['valor'], $itens[$resgate]['neutro']],
        );
        // O investido (aplicou menos resgatou) sai da sobra, mas não é despesa.
        $this->assertSame(['investido' => 20000, 'sobra' => $antes['sobra'] - 20000] + $antes, array_replace(['investido' => 0, 'sobra' => 0], $resultado['resumo']));
        $this->assertTrue($resultado['temSobra']);
        // Numa conta de investimento a sobra não diz nada.
        $this->assertFalse($this->listar(['conta' => $aplicacao])['temSobra']);
        $this->assertSame(20000, $this->listar(['conta' => $aplicacao])['resumo']['investido']);
    }

    /**
     * A aplicação dividida com a Mãe: só a sua parte é investimento seu. E a fatura paga não é
     * despesa de novo.
     */
    public function testInvestidoSoComASuaParteEFaturaNaoContaDuasVezes(): void
    {
        $antes = $this->listar()['resumo'];
        $perfil = $this->ids['perfil_pessoal'];
        $aplicacao = $this->inserir('contas', ['perfil_id' => $perfil, 'tipo' => 'investimento', 'nome' => 'Aplicação de exemplo']);
        $cartao = $this->inserir('contas', ['perfil_id' => $perfil, 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $criar = fn(string $tipo, int $total, array $linhas) => $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++), 'tipo' => $tipo, 'data' => '2027-05-13', 'valor_total_centavos' => $total, 'linhas' => $linhas,
        ]);
        $criar('aporte', 50000, [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -50000],
            ['conta_id' => $aplicacao, 'valor_centavos' => 50000],
            ['conta_id' => $this->ids['conta_mae'], 'guardado_em_conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => 20000],
            ['conta_id' => $this->ids['conta_mae'], 'guardado_em_conta_id' => $aplicacao, 'valor_centavos' => -20000],
        ]);
        $criar('pagamento_fatura', 40000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -40000],
            ['conta_id' => $cartao, 'valor_centavos' => 40000],
        ]);

        $resumo = $this->listar()['resumo'];

        $this->assertSame([30000, 40000], [$resumo['investido'], $resumo['faturas']]);
        $this->assertSame($antes['despesas'], $resumo['despesas']);
        $this->assertSame($antes['sobra'] - 30000, $resumo['sobra']);
    }

    public function testResumoSeparaRetiradaDeGasto(): void
    {
        $this->assertSame(
            ['receitas' => 500000, 'despesas' => 17840, 'retiradas' => 28735, 'investido' => 0, 'faturas' => 0, 'sobra' => 482160],
            $this->listar()['resumo'],
        );
    }

    /**
     * Compra no cartão em 3x de R$ 100,00, em 20 de abril (HU-16).
     */
    private function compraParcelada(): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $cartao = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'limite_centavos' => 900000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);

        return (new LancarCompraNoCartao($this->gravar))->executar([
            'valor_centavos' => 30000,
            'categoria_id' => $this->ids['padaria'],
            'cartao_id' => $cartao,
            'parcelas' => 3,
            'data' => new Date('2027-04-20'),
            'descricao' => 'Forno',
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    public function testCompraNoCartaoApareceNoMesDaCompraComAsParcelas(): void
    {
        $id = $this->compraParcelada();

        $abril = $this->listar(['periodo' => '2027-04']);
        $item = array_column($abril['itens'], null, 'id')[$id];
        $this->assertSame(
            ['Padaria', 'Mercado, em 3x. Forno', 'Cartão de exemplo', -30000, 'shopping-cart'],
            [$item['titulo'], $item['detalhe'], $item['conta'], $item['valor'], $item['icone']],
        );
        $this->assertNotContains($id, array_column($this->listar()['itens'], 'id'));
    }

    public function testPagamentoDaFaturaAparecePeloQueEhENaoContaComoGasto(): void
    {
        $this->compraParcelada();
        $cartao = (int)$this->conexao->execute("SELECT id FROM cartoes ORDER BY id DESC LIMIT 1")->fetchColumn(0);
        $antes = $this->listar()['resumo']['despesas'];

        $pagamento = (new PagarFatura($this->gravar))->executar($cartao, new Date('2027-05-01'), [
            'valor_centavos' => 4000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-14'),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);

        $itens = array_column($this->listar()['itens'], null, 'id');
        $item = $itens[$pagamento['pagamento']->id];
        $this->assertSame(
            ['Pagamento da fatura', 'Fatura de maio', 'Conta inter para Cartão de exemplo', 4000, true],
            [$item['titulo'], $item['detalhe'], $item['conta'], $item['valor'], $item['neutro']],
        );
        $this->assertSame($antes, $this->listar()['resumo']['despesas']);
    }

    public function testCadaParcelaContaNoGastoDoMesDela(): void
    {
        $this->compraParcelada();

        $this->assertSame(1000 + 10000, $this->listar(['periodo' => '2027-04'])['resumo']['despesas']);
        $this->assertSame(17840 + 10000, $this->listar()['resumo']['despesas']);
        $this->assertSame(17840 + 10000, $this->listar(['busca' => ''])['resumo']['despesas']);
        $mercado = $this->listar(['periodo' => '2027', 'categoria' => $this->ids['mercado']])['categoria'];
        $this->assertSame([5 => 9640 + 10000, 4 => 1000 + 10000, 3 => 0, 2 => 0, 1 => 0], $mercado['meses']);
        $this->assertSame(0, $this->listar(['conta' => $this->ids['conta_bradesco']])['resumo']['despesas']);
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
        $this->assertSame(['receitas' => 0, 'despesas' => 0, 'retiradas' => 0, 'investido' => 0, 'faturas' => 0, 'sobra' => 0], $resultado['resumo']);
    }

    /**
     * Um movimento de R$ 500,00 na aplicação, R$ 100,00 dela (HU-25).
     */
    private function movimentoDividido(string $tipo): int
    {
        $aplicacao = $this->ids['aplicacao'] ??= $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação de exemplo']);
        $sinal = $tipo === 'aporte' ? 1 : -1;
        $linhas = [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -50000 * $sinal],
            ['conta_id' => $aplicacao, 'valor_centavos' => 50000 * $sinal],
            ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => 10000 * $sinal, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
            ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -10000 * $sinal, 'guardado_em_conta_id' => $aplicacao],
        ];
        if ($tipo === 'rendimento') {
            $categoria = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos']);
            $linhas = [
                ['conta_id' => $aplicacao, 'valor_centavos' => 50000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -10000, 'guardado_em_conta_id' => $aplicacao],
                ['categoria_id' => $categoria, 'valor_centavos' => -40000, 'competencia' => '2027-05-01'],
            ];
        }

        return $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => $tipo,
            'data' => '2027-05-13',
            'descricao' => 'Exemplo',
            'valor_total_centavos' => 50000,
            'linhas' => $linhas,
        ])->id;
    }

    public function testMovimentoDivididoDizQuantoEDaPessoaSemParecerTodoDela(): void
    {
        $lista = new ListaDeMovimentacoes(new Date('2027-05-14'));
        foreach (['aporte' => 'Investimento', 'resgate' => 'Investimento', 'rendimento' => 'Saldo atualizado'] as $tipo => $detalhe) {
            $id = $this->movimentoDividido($tipo);
            $item = array_column($this->listar()['itens'], null, 'id')[$id];

            $parte = Formatador::formatarMoeda(10000) . ' de Mãe';
            $this->assertSame(["$detalhe, com $parte. Exemplo", 50000, null, $parte], [$item['detalhe'], $item['valor'], $item['marca'], $item['parte']], $tipo);
            $this->assertSame($parte, $lista->detalhe($id)['item']['parte']);
        }
        $this->assertNull(array_column($this->listar()['itens'], null, 'id')[$this->lancamentos['deposito']]['parte']);
    }

    public function testRendimentoDeDuasPessoasDizAParteDeCadaUma(): void
    {
        $perfil = ['perfil_id' => $this->ids['perfil_pessoal']];
        $outra = $this->inserir('contas', $perfil + ['tipo' => 'pessoa', 'nome' => 'Outra pessoa']);
        $dela = $this->inserir('contas', $perfil + ['tipo' => 'investimento', 'nome' => 'Primeira']);
        $daOutra = $this->inserir('contas', $perfil + ['tipo' => 'investimento', 'nome' => 'Segunda']);
        $categoria = $this->inserir('categorias', $perfil + ['grupo' => 'rendimento', 'nome' => 'Rendimentos']);
        $id = $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'rendimento',
            'data' => '2027-05-13',
            'valor_total_centavos' => 10000,
            'linhas' => [
                ['conta_id' => $dela, 'valor_centavos' => 5000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -1000, 'guardado_em_conta_id' => $dela],
                ['conta_id' => $daOutra, 'valor_centavos' => 5000],
                ['conta_id' => $outra, 'valor_centavos' => -1500, 'guardado_em_conta_id' => $daOutra],
                ['categoria_id' => $categoria, 'valor_centavos' => -7500, 'competencia' => '2027-05-01'],
            ],
        ])->id;

        $item = array_column($this->listar()['itens'], null, 'id')[$id];
        $this->assertSame(
            [Formatador::formatarMoeda(1000) . ' de Mãe e ' . Formatador::formatarMoeda(1500) . ' de Outra pessoa', null],
            [$item['parte'], $item['marca']],
        );
    }

    public function testExtratoDivideOMovimentoEntreVoceEAPessoa(): void
    {
        $aporte = $this->movimentoDividido('aporte');

        $extrato = $this->extrato('conta_bradesco');
        $linha = array_column($extrato['retiradas'], null, 'id')[$aporte];

        $this->assertSame(
            ['13 de maio, ' . Formatador::formatarMoeda(40000) . ' seus e ' . Formatador::formatarMoeda(10000) . ' dela. Exemplo', -50000, null],
            [$linha['detalhe'], $linha['valor'], $linha['marca']],
        );
        $this->assertSame([
            ['nome' => null, 'entrou' => 50000, 'saiu' => 40000, 'saldo' => 10000],
            ['nome' => 'Mãe', 'entrou' => 30000, 'saiu' => 38735, 'saldo' => -8735],
        ], $extrato['donos']);
        $this->assertSame($extrato['saldoFim'], array_sum(array_column($extrato['donos'], 'saldo')));
    }

    /**
     * @return array<string, mixed>
     */
    private function extrato(string $conta, string $mes = '2027-05'): array
    {
        return (new ListaDeMovimentacoes(new Date('2027-05-14')))->extrato($this->ids[$conta], $mes);
    }

    public function testExtratoSeparaEntradasERetiradasComOTotalDeCada(): void
    {
        $extrato = $this->extrato('conta_bradesco');

        $this->assertSame(['Depósito de Mãe', 'Entre suas contas'], array_column($extrato['entradas'], 'titulo'));
        $this->assertSame(['Retirada de Mãe'], array_column($extrato['retiradas'], 'titulo'));
        $this->assertSame([30000, 50000], array_column($extrato['entradas'], 'valor'));
        $this->assertSame([-28735], array_column($extrato['retiradas'], 'valor'));
        $this->assertSame(80000, $extrato['totalEntradas']);
        $this->assertSame(28735, $extrato['totalRetiradas']);
        $this->assertSame('Conta bradesco', $extrato['conta']->nome);
    }

    public function testCadaLinhaDoExtratoDizADataEDeQuemE(): void
    {
        $extrato = $this->extrato('conta_bradesco');
        $entradas = array_column($extrato['entradas'], null, 'id');

        $this->assertSame('11 de maio, dela', $entradas[$this->lancamentos['deposito']]['detalhe']);
        $this->assertSame('Mãe', $entradas[$this->lancamentos['deposito']]['marca']);
        $this->assertSame('7 de maio, seu', $entradas[$this->lancamentos['transferencia']]['detalhe']);
        $this->assertNull($entradas[$this->lancamentos['transferencia']]['marca']);
        $this->assertSame('12 de maio, dela. Compras do mês dela', $extrato['retiradas'][0]['detalhe']);
        $this->assertFalse($extrato['retiradas'][0]['neutro']);
    }

    public function testTotaisDoExtratoBatemComOSaldoDaConta(): void
    {
        foreach (['conta_inter', 'conta_bradesco'] as $conta) {
            $extrato = $this->extrato($conta);

            $this->assertSame($extrato['saldoInicio'] + $extrato['totalEntradas'] - $extrato['totalRetiradas'], $extrato['saldoFim'], $conta);
            $this->assertSame((new SaldosDasContas())->saldoDe($this->ids[$conta]), $extrato['saldoFim'], $conta);
        }
        $this->assertSame(-1000, $this->extrato('conta_inter')['saldoInicio']);
    }

    public function testExtratoTrocaDeMes(): void
    {
        $abril = $this->extrato('conta_inter', '2027-04');

        $this->assertSame([], $abril['entradas']);
        $this->assertSame(['Padaria'], array_column($abril['retiradas'], 'titulo'));
        $this->assertSame(['valor' => '2027-04', 'rotulo' => 'Abril de 2027', 'anterior' => '2027-03', 'proximo' => '2027-05'], $abril['periodo']);
        $this->assertSame(0, $abril['saldoInicio']);
        $this->assertSame(-1000, $abril['saldoFim']);

        $this->assertNull($this->extrato('conta_inter')['periodo']['proximo']);
        $this->assertNull($this->extrato('conta_inter', '2027-01')['periodo']['anterior']);
        foreach (['', '2027', '2027-13', '2026-12'] as $invalido) {
            $this->assertSame('2027-05', $this->extrato('conta_inter', $invalido)['periodo']['valor'], $invalido);
        }
    }

    public function testExtratoDizDeQuemEOSaldo(): void
    {
        $this->assertSame([
            ['nome' => null, 'entrou' => 50000, 'saiu' => 0, 'saldo' => 50000],
            ['nome' => 'Mãe', 'entrou' => 30000, 'saiu' => 28735, 'saldo' => 1265],
        ], $this->extrato('conta_bradesco')['donos']);
    }

    public function testSoContaComSaldoTemExtrato(): void
    {
        foreach (['conta_mae', 'conta_vr', 'conta_inexistente'] as $conta) {
            $this->ids['conta_inexistente'] = 999999;
            try {
                $this->extrato($conta);
                $this->fail("$conta não devia ter extrato");
            } catch (RecordNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPeriodosParaEscolher(): void
    {
        $periodos = ListaDeMovimentacoes::periodos(new Date('2027-03-10'));

        $this->assertSame(['2027' => 'Ano de 2027', '2027-03' => 'Março de 2027', '2027-02' => 'Fevereiro de 2027', '2027-01' => 'Janeiro de 2027'], $periodos);
    }

    public function testInvestimentoQueJaEstavaNaContaApareceComoTrocaDeLugar(): void
    {
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Aplicação de exemplo']);
        $id = $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'abertura',
            'data' => '2026-12-31',
            'valor_total_centavos' => 3000,
            'linhas' => [
                ['conta_id' => $aplicacao, 'valor_centavos' => 3000],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -3000],
            ],
        ])->id;

        $itens = array_column($this->listar(['periodo' => '2026-12'])['itens'], null, 'id');

        $this->assertSame(
            ['Investido em Aplicação de exemplo', 'Conta inter para Aplicação de exemplo', 3000, true],
            [$itens[$id]['titulo'], $itens[$id]['conta'], $itens[$id]['valor'], $itens[$id]['neutro']],
        );
        $this->assertTrue($itens[$id]['aplicacao']);
    }
}
