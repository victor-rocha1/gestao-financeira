<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarConta;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Extrato de uma conta em /pessoal/contas-bancarias/{id}/extrato (HU-13; Figma:
 * Co-extrato-bradesco e Ce-extrato-bradesco). Dados fictícios.
 */
class ExtratoControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private ?Chronos $antes = null;

    private int $envio = 900;

    /**
     * @var array<string, int>
     */
    private array $lancamentos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->conexao->update('contas', ['nome' => 'Mãe'], ['id' => $this->ids['conta_mae']]);
        $this->conexao->update('contas', ['nome' => 'Bradesco', 'banco' => 'bradesco'], ['id' => $this->ids['conta_bradesco']]);
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);

        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $movimentar = new MovimentarConta(new GravarLancamento(new Date('2027-05-14')));
        $base = ['descricao' => null, 'categoria_id' => null, 'pessoa_id' => null];
        $this->lancamentos['transferencia'] = $movimentar->transferir(['valor_centavos' => 50000, 'data' => new Date('2027-05-06'), 'origem_id' => $this->ids['conta_inter'], 'destino_id' => $this->ids['conta_bradesco'], 'chave_envio' => self::chave($this->envio++)] + $base)->id;
        $this->lancamentos['deposito'] = $movimentar->entrada(['valor_centavos' => 30000, 'data' => new Date('2027-05-12'), 'conta_id' => $this->ids['conta_bradesco'], 'pessoa_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave($this->envio++)] + $base)->id;
        $this->lancamentos['retirada'] = $movimentar->retirada(['valor_centavos' => 10000, 'data' => new Date('2027-05-11'), 'conta_id' => $this->ids['conta_bradesco'], 'destino_id' => $this->ids['conta_mae'], 'pessoa_id' => $this->ids['conta_mae'], 'descricao' => 'Compras do mês', 'chave_envio' => self::chave($this->envio++)] + $base)->id;
        $movimentar->transferir(['valor_centavos' => 2000, 'data' => new Date('2027-04-20'), 'origem_id' => $this->ids['conta_inter'], 'destino_id' => $this->ids['conta_bradesco'], 'chave_envio' => self::chave($this->envio++)] + $base);
        PerfilAberto::limpar();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function endereco(string $conta = 'conta_bradesco'): string
    {
        return '/pessoal/contas-bancarias/' . $this->ids[$conta] . '/extrato';
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    public function testAbrePorVerEntradasERetiradasEmContasBancarias(): void
    {
        $this->get('/pessoal/contas-bancarias');

        $links = $this->nos($this->pagina(), "//a[normalize-space(.)='Ver entradas e retiradas']");
        $enderecos = array_map(fn($no): string => $no->getAttribute('href'), $links);
        $this->assertContains($this->endereco(), $enderecos);
        $this->assertContains($this->endereco('conta_inter'), $enderecos);
    }

    public function testRegistrarMovimentoLevaAContaDoExtrato(): void
    {
        $this->get($this->endereco());

        $this->assertSame(
            '/pessoal/contas-bancarias/movimentar?conta=' . $this->ids['conta_bradesco'],
            $this->nos($this->pagina(), "//a[normalize-space(.)='Registrar movimento']")[0]->getAttribute('href'),
        );
    }

    public function testEntradasERetiradasSeparadasComOTotalDeCada(): void
    {
        $this->get($this->endereco());

        $this->assertResponseOk();
        $this->assertSame(['Bradesco'], $this->textos($this->pagina(), '//h1'));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__voltar')][@href='/pessoal/contas-bancarias']"));
        $this->assertSame(['Entradas e retiradas, maio de 2027'], $this->textos($this->pagina(), "//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Entradas, R$ 800,00', 'Retiradas, R$ 100,00'], $this->textos($this->pagina(), "//section[contains(@class,'extrato__bloco')]//h2"));
        $this->assertSame(
            ['Depósito de Mãe', 'Entre suas contas', 'Retirada de Mãe'],
            $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__titulo')]"),
        );
        $this->assertSame(['+ R$ 300,00', '+ R$ 500,00', '− R$ 100,00'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__valor')]"));
    }

    public function testCadaLinhaDizADataEDeQuemE(): void
    {
        $this->get($this->endereco());

        $this->assertSame(
            ['12 de maio, dela', '6 de maio, seu', '11 de maio, dela. Compras do mês'],
            $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__detalhe')]"),
        );
    }

    public function testTocarNumaLinhaAbreODetalhe(): void
    {
        $this->get($this->endereco());

        $enderecos = array_map(fn($no): string => $no->getAttribute('href'), $this->nos($this->pagina(), "//a[contains(@class,'movimentacao--link')]"));
        $this->assertSame([
            '/pessoal/movimentacoes/' . $this->lancamentos['deposito'],
            '/pessoal/movimentacoes/' . $this->lancamentos['transferencia'],
            '/pessoal/movimentacoes/' . $this->lancamentos['retirada'],
        ], $enderecos);
    }

    public function testSaldoBateComOsTotaisEDizDeQuemE(): void
    {
        $this->get($this->endereco());

        $this->assertSame(['R$ 720,00'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__saldo')]"));
        $this->assertSame(['Saldo hoje. Em 1º de maio eram R$ 20,00.'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__nota')]"));
        $this->assertSame(['Seu', 'Da sua mãe'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__donos')]//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(
            ['Entrou R$ 500,00, saiu R$ 0,00', 'Entrou R$ 300,00, saiu R$ 100,00'],
            $this->textos($this->pagina(), "//*[contains(@class,'extrato__donos')]//*[contains(@class,'linha__descricao')]"),
        );
        $this->assertSame(['R$ 520,00', 'R$ 200,00'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__donos')]//*[contains(@class,'linha__valor')]"));
    }

    public function testTrocaDeMes(): void
    {
        $this->get($this->endereco() . '?mes=2027-04');

        $this->assertSame(['Entradas e retiradas, abril de 2027'], $this->textos($this->pagina(), "//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Entradas, R$ 20,00', 'Retiradas, R$ 0,00'], $this->textos($this->pagina(), "//section[contains(@class,'extrato__bloco')]//h2"));
        $this->assertSame(['Nenhuma retirada em abril de 2027.'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__nada')]"));
        $this->assertSame(['Saldo em 30 de abril. Em 1º de abril eram R$ 0,00.'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__nota')]"));
        $valor = fn(string $xpath): array => array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), $xpath));
        $this->assertSame(['2027-04'], $valor("//select[@name='mes']/option[@selected]"));
        $this->assertSame(['2027-05', '2027-04', '2027-03', '2027-02', '2027-01'], $valor("//select[@name='mes']/option"));
    }

    public function testContaSemSaldoOuDeOutroPerfilNaoTemExtrato(): void
    {
        foreach (['conta_mae', 'conta_vr'] as $conta) {
            $this->get($this->endereco($conta));
            $this->assertResponseCode(404, $conta);
        }
    }

    public function testNoMesAtualSomaOInvestidoNoMesmoBanco(): void
    {
        $quadro = "//section[@aria-labelledby='no-banco-titulo']//*[contains(@class,'linha__valor')]";
        $this->get($this->endereco());
        $this->assertSame([], $this->nos($this->pagina(), $quadro), 'Sem nada investido, sem o quadro.');

        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Guardado de exemplo', 'banco' => 'bradesco']);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => '2027-05-13',
            'valor_total_centavos' => 12000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -12000],
                ['conta_id' => $aplicacao, 'valor_centavos' => 12000],
            ],
        ]);
        PerfilAberto::limpar();

        $this->get($this->endereco());
        $this->assertSame(['R$ 600,00', 'R$ 120,00', 'R$ 720,00'], $this->textos($this->pagina(), $quadro));
        $this->get($this->endereco() . '?mes=2027-04');
        $this->assertSame([], $this->nos($this->pagina(), $quadro));
    }
}
