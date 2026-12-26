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
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Investimentos em /pessoal/investimentos (HU-21): a lista, o cadastro com a aplicação
 * inicial, a edição, arquivar, reativar, excluir e o Desfazer. Hoje é 14 de maio de 2027.
 * Dados fictícios.
 */
class InvestimentosControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/investimentos';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->ids['objetivo'] = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'objetivo',
            'nome' => 'Objetivo de exemplo',
        ]);
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    /**
     * @return list<string>
     */
    private function textos(string $xpath): array
    {
        return array_map(
            fn($no): string => trim((string)preg_replace('/\s+/u', ' ', $no->textContent)),
            $this->nos($this->pagina(), $xpath),
        );
    }

    /**
     * @return array<string, string>
     */
    private function formulario(array $troca = []): array
    {
        return $troca + [
            'chave_envio' => self::chave(5),
            'nome' => 'Aplicação de exemplo',
            'banco' => 'inter',
            'tipo' => 'cdb',
            'objetivo_id' => (string)$this->ids['objetivo'],
            'resgate' => 'no_dia',
            'vence_em' => '',
            'valor' => '500,00',
            'conta_origem_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-10',
        ];
    }

    private function cadastrar(array $troca = []): int
    {
        $this->post(self::ENDERECO . '/novo', $this->formulario($troca));

        return (int)$this->conexao->execute('SELECT MAX(id) FROM investimentos')->fetchColumn(0);
    }

    public function testSemInvestimentoConvidaACadastrar(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Investimentos'], $this->textos('//h1'));
        $this->assertSame(['Nenhum investimento ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]//a[@href='/pessoal/investimentos/novo']"));
        $this->assertSame(['Investimentos'], $this->textos(MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertResponseNotContains('Em breve');
    }

    public function testFormularioNovoTemOsCamposEAChave(): void
    {
        $this->get(self::ENDERECO . '/novo');

        $this->assertResponseOk();
        $this->assertSame(['Novo investimento'], $this->textos('//h1'));
        foreach (['nome', 'banco', 'tipo', 'objetivo_id', 'resgate', 'vence_em', 'valor', 'conta_origem_id', 'data', 'chave_envio'] as $campo) {
            $this->assertCount(1, $this->nos($this->pagina(), "//form//*[@name='$campo']"), $campo);
        }
        $this->assertSame(['Objetivo de exemplo'], $this->textos("//select[@name='objetivo_id']/option[@value!='']"));
        $this->assertSame(['Conta inter', 'Conta bradesco', 'Conta carteira'], $this->textos("//select[@name='conta_origem_id']/option[@value!='']"));
        $this->assertSame(['2027-05-14'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='data']")));
    }

    public function testCadastraEMostraNaListaComOSaldo(): void
    {
        $id = $this->cadastrar();

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Investimento cadastrado.');
        $this->assertSame(-50000, $this->saldo('inter'));
        $this->get(self::ENDERECO);
        $this->assertSame(
            ['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 500,00 + R$ 0,00'],
            $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"),
        );
        $this->assertCount(1, $this->nos($this->pagina(), "//section[@aria-labelledby='banco-inter-titulo']//a[@href='/pessoal/investimentos/$id']"));

        // Sem objetivo, a descrição começa com maiúscula.
        $this->conexao->update('investimentos', ['objetivo_id' => null], ['id' => $id]);
        $this->get(self::ENDERECO);
        $this->assertSame(
            ['Aplicação de exemplo Sai no mesmo dia R$ 500,00 + R$ 0,00'],
            $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"),
        );
    }

    /**
     * Uma aplicação de R$ 500,00 no Bradesco, 20% da Conta mae (HU-25).
     */
    private function cadastrarDividida(array $troca = []): int
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new MovimentarConta(new GravarLancamento(new Date('2027-05-14'))))->entrada([
            'valor_centavos' => 20000,
            'data' => new Date('2027-05-02'),
            'descricao' => null,
            'chave_envio' => self::chave(90),
            'conta_id' => $this->ids['conta_bradesco'],
            'pessoa_id' => $this->ids['conta_mae'],
        ]);

        return $this->cadastrar($troca + [
            'banco' => 'bradesco',
            'objetivo_id' => '',
            'conta_origem_id' => (string)$this->ids['conta_bradesco'],
            'pessoa_conta_id' => (string)$this->ids['conta_mae'],
            'parte_pessoa' => '20',
        ]);
    }

    public function testParteDaPessoaApareceAParteEForaDoSeuPatrimonio(): void
    {
        $id = $this->cadastrarDividida();
        $this->assertRedirect(self::ENDERECO);
        $this->atualizarSaldo($id, ['saldo' => '520,00']);

        $this->get(self::ENDERECO);

        $this->assertSame(['R$ 416,00', 'R$ 400,00', '+ R$ 16,00'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $banco = "//section[@aria-labelledby='banco-bradesco-titulo']";
        $this->assertSame(['No Bradesco, R$ 520,00'], $this->textos("$banco//h2"));
        $this->assertSame([
            'Aplicação de exemplo, sua parte 80% da aplicação R$ 416,00 + R$ 16,00',
            'Aplicação de exemplo, da sua mãe 20%, fora do seu patrimônio R$ 104,00 + R$ 4,00',
        ], $this->textos("$banco//a[contains(@class,'linha')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$banco//*[contains(@class,'barra-dividida__parte--investimento')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$banco//*[contains(@class,'barra-dividida__parte--mae')]"));

        $this->get(self::ENDERECO . "/$id");
        $this->assertSame(['Seu saldo', 'Você aplicou', 'Rendeu para você'], $this->textos("//*[contains(@class,'investimentos__painel')]//dt"));
        $this->assertSame(['R$ 416,00', 'R$ 400,00', '+ R$ 16,00 (4,0%)'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $this->assertSame(['A aplicação toda tem R$ 520,00: R$ 104,00 (20%) são da sua mãe.'], $this->textos("//*[contains(@class,'investimentos__painel')]//*[contains(@class,'investimentos__nota')]"));
        $this->assertSame(['20% da aplicação, rendeu + R$ 4,00'], $this->textos("//dl[contains(@class,'detalhe__dados')]/div[dt='Da sua mãe']/dd"));

        $this->get(self::ENDERECO . "/movimentar/resgatar?investimento=$id");
        $this->assertSame(['Aplicação de exemplo, R$ 520,00 (20% da sua mãe)'], $this->textos("//select[@name='investimento_id']/option[@value='$id']"));

        $this->get('/pessoal/contas-bancarias');
        $this->assertResponseContains('Na aplicação Aplicação de exemplo');
    }

    public function testSemParteABarraNaoAparece(): void
    {
        $this->cadastrar();
        $this->get(self::ENDERECO);
        $this->assertCount(0, $this->nos($this->pagina(), "//*[contains(@class,'barra-dividida')]"));
    }

    public function testComMaisDeUmaPessoaDizONomeDela(): void
    {
        $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'pessoa', 'nome' => 'Outra pessoa']);
        $this->cadastrarDividida();
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação de exemplo, sua parte', 'Aplicação de exemplo, de Conta mae'], $this->textos("//section[@aria-labelledby='banco-bradesco-titulo']//*[contains(@class,'linha__titulo')]"));
    }

    public function testFormularioTemAParteEATravaComRegistros(): void
    {
        $this->get(self::ENDERECO . '/novo');
        $this->assertSame(['Ninguém', 'Conta mae'], $this->textos("//select[@name='pessoa_conta_id']/option"));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='parte_pessoa']"));

        $id = $this->cadastrarDividida(['valor' => '']);
        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertSame(['Conta mae'], $this->textos("//select[@name='pessoa_conta_id']/option[@selected]"));

        $outra = $this->cadastrar(['chave_envio' => self::chave(8), 'nome' => 'Com registro', 'pessoa_conta_id' => (string)$this->ids['conta_mae'], 'parte_pessoa' => '20', 'banco' => 'bradesco', 'conta_origem_id' => (string)$this->ids['conta_bradesco']]);
        $this->get(self::ENDERECO . "/$outra/editar");
        $this->assertCount(0, $this->nos($this->pagina(), "//form//*[@name='pessoa_conta_id' or @name='parte_pessoa']"));
        $this->assertResponseContains('20% desta aplicação é da sua mãe.');
    }

    public function testSemPessoaCadastradaOFormularioNaoFalaDeParte(): void
    {
        $this->conexao->delete('contas', ['id' => $this->ids['conta_mae']]);
        $this->get(self::ENDERECO . '/novo');
        $this->assertCount(0, $this->nos($this->pagina(), "//form//*[@name='pessoa_conta_id' or @name='parte_pessoa']"));
    }

    public function testParteSemPorcentagemMostraOErroNoCampo(): void
    {
        $this->cadastrarDividida(['parte_pessoa' => '']);
        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 1 campo.');
        $this->assertResponseContains('Informe a parte dela, de 1 a 99.');
    }

    public function testSemDinheiroDelaNaContaDizOQueFazer(): void
    {
        $this->cadastrar(['pessoa_conta_id' => (string)$this->ids['conta_mae'], 'parte_pessoa' => '20']);
        $this->assertResponseOk();
        $this->assertResponseContains('Lance o dinheiro dela em Movimentar conta antes.');
        $this->assertSame('0', (string)$this->conexao->execute('SELECT COUNT(*) FROM investimentos')->fetchColumn(0));
    }

    public function testEnvioRepetidoNaoDuplica(): void
    {
        $this->cadastrar();
        $this->post(self::ENDERECO . '/novo', $this->formulario(['nome' => 'Aplicação repetida']));

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Este investimento já foi cadastrado.');
        $this->assertSame(1, $this->contar('investimentos'));
    }

    public function testComErroVoltaAoFormularioComODigitado(): void
    {
        $this->post(self::ENDERECO . '/novo', $this->formulario(['nome' => '', 'valor' => 'dez']));

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 2 campos.');
        $this->assertSame(['dez'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='valor']")));
        $this->assertSame(self::chave(5), $this->nos($this->pagina(), "//input[@name='chave_envio']")[0]->getAttribute('value'));
        $this->assertSame(0, $this->contar('investimentos'));
    }

    public function testEditaSemMexerNoSaldo(): void
    {
        $id = $this->cadastrar();

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseOk();
        $this->assertSame(['Aplicação de exemplo'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='nome']")));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='valor']"));

        $this->post(self::ENDERECO . "/$id/editar", ['nome' => 'Aplicação renomeada', 'banco' => '', 'tipo' => 'acao', 'objetivo_id' => '', 'resgate' => 'outro', 'vence_em' => '']);

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Investimento salvo.');
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação renomeada Ação R$ 500,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-outros-titulo']//a[contains(@class,'linha')]"));
    }

    public function testObjetivoArquivadoNaoSePerdeAoSalvar(): void
    {
        $id = $this->cadastrar();
        $this->conexao->execute('UPDATE categorias SET arquivada_em = ? WHERE id = ?', ['2027-05-12 10:00:00', $this->ids['objetivo']]);

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertSame(['Objetivo de exemplo (arquivado)'], $this->textos("//select[@name='objetivo_id']/option[@selected]"));

        $this->post(self::ENDERECO . "/$id/editar", ['nome' => 'Aplicação renomeada', 'banco' => 'inter', 'tipo' => 'cdb', 'objetivo_id' => (string)$this->ids['objetivo'], 'resgate' => 'no_dia', 'vence_em' => '']);

        $this->assertRedirect(self::ENDERECO);
        $this->assertSame($this->ids['objetivo'], (int)$this->conexao->execute('SELECT objetivo_id FROM investimentos WHERE id = ?', [$id])->fetchColumn(0));
    }

    public function testTipoQueSaiuDaListaApareceComoOutro(): void
    {
        $this->cadastrar(['valor' => '']);
        $this->conexao->execute("UPDATE investimentos SET tipo = 'tipo_antigo'");

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 0,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"));
        $id = (int)$this->conexao->execute('SELECT MAX(id) FROM investimentos')->fetchColumn(0);
        $this->get(self::ENDERECO . "/$id");
        $this->assertResponseOk();
        $this->assertSame(['Outro'], $this->textos("//dl[contains(@class,'detalhe__dados')]/div[dt='Tipo']/dd"));
    }

    private function rendimento(int $investimento, int $centavos, string $data): void
    {
        // A requisição anterior fecha o perfil: a gravação direta precisa dele aberto.
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $conta = (int)$this->conexao->execute('SELECT conta_id FROM investimentos WHERE id = ?', [$investimento])->fetchColumn(0);
        $categoria = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos ' . $data]);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(60 + (int)substr($data, -2)),
            'tipo' => 'rendimento',
            'data' => $data,
            'valor_total_centavos' => abs($centavos),
            'linhas' => [
                ['conta_id' => $conta, 'valor_centavos' => $centavos],
                ['categoria_id' => $categoria, 'valor_centavos' => -$centavos, 'competencia' => substr($data, 0, 8) . '01'],
            ],
        ]);
    }

    public function testRendimentoDoMesEDoAno(): void
    {
        $quadro = "//section[@aria-labelledby='rendimento-titulo']";
        $id = $this->cadastrar(['data' => '2027-03-10']);
        $this->rendimento($id, 800, '2027-04-30');
        $this->rendimento($id, 1250, '2027-05-12');

        // Sem escolher, o mês de hoje.
        $this->get(self::ENDERECO);
        $this->assertSame(['Maio', 'Ano todo'], $this->textos("$quadro//nav[contains(@class,'abas')]/a"));
        $this->assertSame(['Maio'], $this->textos("$quadro//nav[contains(@class,'abas')]/a[@aria-current='page']"));
        $this->assertSame(['Rendeu + R$ 12,50', 'Aplicou R$ 0,00', 'Resgatou R$ 0,00'], $this->numeros($quadro));
        $this->assertSame(['Aplicação de exemplo Nada aplicado nem resgatado + R$ 12,50'], $this->textos("$quadro//a[contains(@class,'linha')]"));

        $this->get(self::ENDERECO . '?mes=2027-04');
        $this->assertSame(['Abril'], $this->textos("$quadro//nav[contains(@class,'abas')]/a[@aria-current='page']"));
        $this->assertSame(['Rendeu + R$ 8,00', 'Aplicou R$ 0,00', 'Resgatou R$ 0,00'], $this->numeros($quadro));

        $this->get(self::ENDERECO . '?mes=2027-03');
        $this->assertSame(['Rendeu + R$ 0,00', 'Aplicou R$ 500,00', 'Resgatou R$ 0,00'], $this->numeros($quadro));

        $this->get(self::ENDERECO . '/ano?ano=2027');
        $this->assertResponseOk();
        $this->assertSame(['Ano todo'], $this->textos("$quadro//nav[contains(@class,'abas')]/a[@aria-current='page']"));
        $this->assertSame(['Rendeu + R$ 20,50', 'Aplicou R$ 500,00', 'Resgatou R$ 0,00'], $this->numeros($quadro));
        $this->assertSame(['Aplicação de exemplo Aplicou R$ 500,00 + R$ 20,50'], $this->textos("$quadro//a[contains(@class,'linha')][contains(@href,'/investimentos/$id')]"));
        $this->assertSame(
            ['Janeiro Nada aplicado nem resgatado + R$ 0,00', 'Fevereiro Nada aplicado nem resgatado + R$ 0,00', 'Março Aplicou R$ 500,00 + R$ 0,00', 'Abril Nada aplicado nem resgatado + R$ 8,00', 'Maio Nada aplicado nem resgatado + R$ 12,50'],
            $this->textos("$quadro//a[contains(@class,'linha')][contains(@href,'?mes=')]"),
        );
    }

    public function testResgateNaoViraRendimentoNegativo(): void
    {
        $quadro = "//section[@aria-labelledby='rendimento-titulo']";
        $id = $this->cadastrar(['data' => '2027-03-10']);
        $this->rendimento($id, 5000, '2027-04-30');
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(99),
            'tipo' => 'resgate',
            'data' => '2027-05-10',
            'valor_total_centavos' => 11000,
            'linhas' => [
                ['conta_id' => $this->contaDo($id), 'valor_centavos' => -11000],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 11000],
            ],
        ]);

        $this->get(self::ENDERECO);
        $this->assertSame(['Rendeu + R$ 0,00', 'Aplicou R$ 0,00', 'Resgatou R$ 110,00'], $this->numeros($quadro));
    }

    public function testMesOuAnoInvalidoAbreODeHoje(): void
    {
        $quadro = "//section[@aria-labelledby='rendimento-titulo']";
        $this->cadastrar(['data' => '2027-03-10']);
        foreach (['?mes=2030-01', '?mes[]=x', '/ano?ano=1999', '/ano?ano[]=x'] as $endereco) {
            $this->get(self::ENDERECO . $endereco);
            $this->assertResponseOk();
            $this->assertSame(['Maio'], $this->textos("$quadro//nav[contains(@class,'abas')]/a[1]"), $endereco);
        }
    }

    /**
     * @return list<string> "Rótulo valor" de cada número do quadro.
     */
    private function numeros(string $quadro): array
    {
        return array_map(fn(string $rotulo, string $valor): string => "$rotulo $valor", $this->textos("$quadro//dt"), $this->textos("$quadro//dd"));
    }

    public function testTopoBancosEEvolucao(): void
    {
        $inter = $this->cadastrar(['data' => '2027-03-10']);
        $this->rendimento($inter, 1250, '2027-05-12');
        $this->cadastrar(['chave_envio' => self::chave(6), 'nome' => 'Aplicação no Bradesco', 'banco' => 'bradesco', 'tipo' => 'fundo_imobiliario', 'objetivo_id' => '', 'resgate' => 'outro', 'valor' => '300,00', 'conta_origem_id' => (string)$this->ids['conta_bradesco'], 'data' => '2027-04-01']);

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Saldos informados por você em 12 de maio'], $this->textos("//p[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Seu saldo', 'Você aplicou', 'Rendeu até agora'], $this->textos("//*[contains(@class,'investimentos__painel')]//dt"));
        $this->assertSame(['R$ 812,50', 'R$ 800,00', '+ R$ 12,50'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $this->assertSame(['Quanto rendeu', 'No Inter, R$ 512,50', 'No Bradesco, R$ 300,00', 'Evolução do seu saldo'], $this->textos("//h2[contains(@class,'secao__titulo')]"));
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 512,50 + R$ 12,50'], $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"));
        $this->assertSame(['Aplicação no Bradesco Fundo imobiliário R$ 300,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-bradesco-titulo']//a[contains(@class,'linha')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[@aria-labelledby='banco-bradesco-titulo']//span[contains(@class,'linha__icone--investimento')]/i[contains(@class,'ph-trend-up')]"));
        $this->assertSame(['jan', 'fev', 'mar', 'abr', 'mai'], $this->textos("//*[contains(@class,'grafico-linha__meses')]/li"));
        $this->assertSame(
            'Seu saldo no fim de cada mês: jan R$ 0,00, fev R$ 0,00, mar R$ 500,00, abr R$ 800,00, mai R$ 812,50.',
            $this->nos($this->pagina(), "//svg[contains(@class,'grafico-linha__plano')]")[0]->getAttribute('aria-label'),
        );
    }

    public function testDetalheComRegistrosESobre(): void
    {
        $id = $this->cadastrar(['vence_em' => '2029-01-02', 'resgate' => 'no_vencimento']);
        $this->rendimento($id, 2300, '2027-05-12');

        $this->get(self::ENDERECO . "/$id");

        $this->assertResponseOk();
        $this->assertSame(['Aplicação de exemplo'], $this->textos('//h1'));
        $this->assertSame(['Banco Inter, CDB'], $this->textos("//p[contains(@class,'topo__subtitulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__voltar')][@href='/pessoal/investimentos']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/investimentos/$id/editar']"));
        $this->assertSame(['R$ 523,00', 'R$ 500,00', '+ R$ 23,00 (4,6%)'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $this->assertSame(
            ['Saldo atualizado 12 de maio R$ 523,00 + R$ 23,00', 'Aporte 10 de maio, da Conta inter R$ 500,00'],
            $this->textos("//section[@aria-labelledby='registros-titulo']//*[contains(@class,'linha')][not(ancestor::*[contains(@class,'linha')])]"),
        );
        $this->assertSame(
            ['Objetivo Objetivo de exemplo', 'Tipo CDB', 'Resgate No vencimento', 'Vence em 2 de janeiro de 2029', 'Rendimento Bruto, informado por você'],
            $this->textos("//dl[contains(@class,'detalhe__dados')]/div"),
        );
        $this->assertSame(['Investimentos'], $this->textos(MenuTest::LATERAL . "[@aria-current='page']"));
    }

    public function testDetalheSemRegistro(): void
    {
        $id = $this->cadastrar(['valor' => '']);

        $this->get(self::ENDERECO . "/$id");

        $this->assertResponseOk();
        $this->assertSame(['Nenhum registro ainda.'], $this->textos("//*[contains(@class,'investimentos__nada')]"));
    }

    public function testComSaldoNaoArquiva(): void
    {
        $id = $this->cadastrar();

        $this->post(self::ENDERECO . "/$id/arquivar");

        $this->assertRedirect(self::ENDERECO . "/$id/editar");
        $this->assertFlashMessage('Esta aplicação ainda tem saldo: resgate tudo antes de arquivar.');
    }

    public function testSemSaldoArquivaEReativa(): void
    {
        $id = $this->cadastrar(['valor' => '']);

        $this->post(self::ENDERECO . "/$id/arquivar");
        $this->assertRedirect(self::ENDERECO);
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia, arquivado'], $this->textos("//section[@aria-labelledby='arquivados-titulo']//a[contains(@class,'linha')]"));
        $this->assertSame(['Nenhum investimento ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));

        $this->post(self::ENDERECO . "/$id/reativar");
        $this->assertFlashMessage('Investimento reativado.');
        $this->get(self::ENDERECO);
        $this->assertCount(0, $this->nos($this->pagina(), "//section[@aria-labelledby='arquivados-titulo']"));
    }

    public function testExcluirPedeConfirmacao(): void
    {
        $id = $this->cadastrar();

        $this->get(self::ENDERECO . "/$id/editar");

        $this->assertCount(1, $this->nos($this->pagina(), "//button[@data-modal='confirmar-excluir']"));
        $this->assertSame(
            ['Manter investimento', 'Excluir investimento'],
            $this->textos("//dialog[@id='confirmar-excluir']//form[@action='/pessoal/investimentos/$id/excluir']//button"),
        );
    }

    public function testExcluiDevolveODinheiroEDesfazVoltaComoEstava(): void
    {
        $id = $this->cadastrar();

        $this->post(self::ENDERECO . "/$id/excluir");

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Investimento excluído.');
        $this->assertSame("/pessoal/investimentos/$id/restaurar", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(0, $this->saldo('inter'));
        $this->get(self::ENDERECO);
        $this->assertSame(['Nenhum investimento ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//section[@aria-labelledby='arquivados-titulo']"));
        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseCode(404);

        $this->post(self::ENDERECO . "/$id/restaurar");

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Exclusão desfeita.');
        $this->assertSame(-50000, $this->saldo('inter'));
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 500,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"));
    }

    public function testAcoesSoPorPost(): void
    {
        $id = $this->cadastrar();

        foreach (['arquivar', 'reativar', 'excluir', 'restaurar', 'saldo', 'saldo/1/excluir'] as $acao) {
            $this->get(self::ENDERECO . "/$id/$acao");
            $this->assertResponseCode(404, $acao);
        }
    }

    public function testInvestimentoDeOutroPerfilDa404(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'investimento', 'nome' => 'Aplicação da empresa']);
        $id = $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia']);

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseCode(404);
        $this->get(self::ENDERECO . "/$id");
        $this->assertResponseCode(404);
        $this->post(self::ENDERECO . "/$id/excluir");
        $this->assertResponseCode(404);
        $this->post(self::ENDERECO . "/$id/saldo", ['saldo' => '100,00', 'aporte_ou_resgate' => 'nao']);
        $this->assertResponseCode(404);
    }

    /**
     * @param array<string, string> $troca
     */
    private function atualizarSaldo(int $id, array $troca = []): void
    {
        $this->post(self::ENDERECO . "/$id/saldo", $troca + [
            'chave_envio' => self::chave(30),
            'saldo' => '523,00',
            'aporte_ou_resgate' => 'nao',
        ]);
    }

    private function contaDo(int $investimento): int
    {
        return (int)$this->conexao->execute('SELECT conta_id FROM investimentos WHERE id = ?', [$investimento])->fetchColumn(0);
    }

    private function saldoDaAplicacao(int $investimento): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(l.valor_centavos), 0) FROM linhas_lancamento l
             JOIN lancamentos x ON x.id = l.lancamento_id AND x.deleted_at IS NULL
             WHERE l.conta_id = ?',
            [$this->contaDo($investimento)],
        )->fetchColumn(0);
    }

    public function testDetalheTemOBotaoEOModalAtualizarSaldo(): void
    {
        $id = $this->cadastrar();

        $this->get(self::ENDERECO . "/$id");

        $this->assertResponseOk();
        // No topo, no lugar do Lançar.
        $this->assertSame(['Atualizar saldo'], $this->textos("//*[contains(@class,'topo')]//button[@data-modal='atualizar-saldo']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//*[contains(@class,'topo__lancar')]"));
        $modal = "//dialog[@id='atualizar-saldo']";
        $this->assertSame(['Atualizar saldo'], $this->textos("$modal//h2"));
        $this->assertSame(['Copie o saldo que aparece no aplicativo do banco.'], $this->textos("$modal//p[contains(@class,'modal__texto')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//form[@action='/pessoal/investimentos/$id/saldo']"));
        $this->assertSame(
            ['cdb.inter' => ['saldo' => 50000, 'desde' => '10 de maio', 'repartido' => '']],
            json_decode($this->nos($this->pagina(), "$modal//form")[0]->getAttribute('data-categorias'), true),
        );
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//input[@type='hidden'][@name='categoria'][@value='cdb.inter']"));
        $this->assertCount(0, $this->nos($this->pagina(), "$modal//select[@name='categoria']"));
        $this->assertSame(['Saldo de CDB em 14 de maio'], $this->textos("$modal//label[@for='saldo']"));
        $this->assertSame(
            ['Digite o saldo para ver quanto rendeu desde 10 de maio Entra como rendimento, não como receita.'],
            $this->textos("$modal//*[@data-rendeu]"),
        );
        $this->assertSame(['Teve aporte ou resgate desde 10 de maio que você não lançou?'], $this->textos("$modal//legend"));
        $this->assertSame(['Não', 'Sim'], $this->textos("$modal//label[contains(@class,'chip')]"));
        $this->assertSame(['Cancelar', 'Salvar saldo'], $this->textos("$modal//*[contains(@class,'modal__acoes')]/button"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//input[@name='chave_envio']"));
        $this->assertCount(0, $this->nos($this->pagina(), "{$modal}[@data-abrir]"));
        // Ainda sem saldo informado, não há o que excluir.
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='excluir-saldo']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[@aria-labelledby='sobre-titulo']//a[@href='/pessoal/investimentos/$id/editar']"));
    }

    public function testSalvaADiferencaComoRendimentoComDesfazer(): void
    {
        $id = $this->cadastrar();

        $this->atualizarSaldo($id);

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Saldo atualizado');
        $lancamento = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);
        $this->assertSame("/pessoal/lancamentos/$lancamento/desfazer", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(52300, $this->saldoDaAplicacao($id));
        $this->assertSame(-50000, $this->saldo('inter'));
        $this->get(self::ENDERECO . "/$id");
        $this->assertSame(['R$ 523,00', 'R$ 500,00', '+ R$ 23,00 (4,6%)'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $this->assertSame(
            ['Saldo atualizado 14 de maio R$ 523,00 + R$ 23,00', 'Aporte 10 de maio, da Conta inter R$ 500,00'],
            $this->textos("//section[@aria-labelledby='registros-titulo']//*[contains(@class,'linha')][not(ancestor::*[contains(@class,'linha')])]"),
        );

        $this->post("/pessoal/lancamentos/$lancamento/desfazer");

        $this->assertFlashMessage('Lançamento desfeito.');
        $this->assertSame(50000, $this->saldoDaAplicacao($id));
    }

    public function testSaldoMenorEntraComoRendimentoNegativo(): void
    {
        $id = $this->cadastrar();

        $this->atualizarSaldo($id, ['saldo' => '480,00']);

        $this->assertFlashMessage('Saldo atualizado');
        $this->assertSame(48000, $this->saldoDaAplicacao($id));
        $this->get(self::ENDERECO . "/$id");
        $this->assertSame(
            ['Saldo atualizado 14 de maio R$ 480,00 − R$ 20,00'],
            array_slice($this->textos("//section[@aria-labelledby='registros-titulo']//*[contains(@class,'linha')][not(ancestor::*[contains(@class,'linha')])]"), 0, 1),
        );
    }

    public function testComAporteOuResgateSemLancarNaoSalvaEOModalVoltaAberto(): void
    {
        $id = $this->cadastrar();

        $this->atualizarSaldo($id, ['aporte_ou_resgate' => 'sim']);

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 1 campo.');
        $this->assertSame(50000, $this->saldoDaAplicacao($id));
        $modal = "//dialog[@id='atualizar-saldo'][@data-abrir]";
        $this->assertCount(1, $this->nos($this->pagina(), $modal));
        $this->assertSame(['Lance o aporte ou o resgate antes: senão ele entra como rendimento.'], $this->textos("$modal//*[contains(@class,'campo__erro')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//input[@name='saldo'][@value='523,00']"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//input[@name='aporte_ou_resgate'][@value='sim'][@checked]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//input[@name='chave_envio'][@value='" . self::chave(30) . "']"));
        $this->assertSame(['Rendeu R$ 23,00 desde 10 de maio'], $this->textos("$modal//*[@data-rendeu]//*[contains(@class,'aviso-fixo__titulo')]"));
    }

    public function testSemRespostaOuMesmoSaldoMostraOsErros(): void
    {
        $id = $this->cadastrar();

        $this->atualizarSaldo($id, ['saldo' => '500,00', 'aporte_ou_resgate' => '']);

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 2 campos.');
        $this->assertSame(
            ['É o mesmo saldo de agora: não rendeu nada desde 10 de maio.', 'Responda se teve aporte ou resgate que você não lançou.'],
            $this->textos("//dialog[@id='atualizar-saldo']//*[contains(@class,'campo__erro')]"),
        );
        $this->assertSame(0, (int)$this->conexao->execute("SELECT COUNT(*) FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0));
    }

    public function testEnvioRepetidoNaoGravaDuasVezes(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);

        $this->atualizarSaldo($id, ['saldo' => '530,00']);

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Este saldo já foi salvo.');
        $this->assertSame(52300, $this->saldoDaAplicacao($id));
    }

    public function testSemDinheiroAplicadoNaoAtualiza(): void
    {
        $id = $this->cadastrar(['valor' => '']);

        $this->get(self::ENDERECO . "/$id");
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='atualizar-saldo']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//button[@data-modal='atualizar-saldo']"));

        $this->atualizarSaldo($id);

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Esta aplicação não tem dinheiro: lance a aplicação antes de atualizar o saldo.');
        $this->assertSame(0, $this->saldoDaAplicacao($id));
    }

    public function testExcluiOUltimoSaldoComDesfazer(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        $this->atualizarSaldo($id, ['chave_envio' => self::chave(31), 'saldo' => '530,00']);
        $ultimo = (int)$this->conexao->execute("SELECT MAX(id) FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);

        $this->get(self::ENDERECO . "/$id");
        $this->assertSame(
            ['Saldo atualizado 14 de maio R$ 530,00 + R$ 7,00'],
            $this->textos("//section[@aria-labelledby='registros-titulo']//button[@data-modal='excluir-saldo']"),
        );
        $modal = "//dialog[@id='excluir-saldo']";
        $this->assertSame(['Excluir este saldo?'], $this->textos("$modal//h2"));
        $this->assertSame(['O saldo volta para R$ 523,00'], $this->textos("$modal//*[contains(@class,'aviso-fixo__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//form[@action='/pessoal/investimentos/$id/saldo/$ultimo/excluir']"));
        $this->assertSame(['Manter saldo', 'Excluir saldo'], $this->textos("$modal//button[not(contains(@class,'modal__fechar'))]"));

        $this->post(self::ENDERECO . "/$id/saldo/$ultimo/excluir");

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Saldo excluído.');
        $this->assertSame("/pessoal/lancamentos/$ultimo/restaurar", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(52300, $this->saldoDaAplicacao($id));

        $this->post("/pessoal/lancamentos/$ultimo/restaurar");

        $this->assertFlashMessage('Exclusão desfeita.');
        $this->assertSame(53000, $this->saldoDaAplicacao($id));
    }

    public function testVoltaParaContaOQueEntrouDepoisDoUltimoSaldo(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(40),
            'tipo' => 'aporte',
            'data' => '2027-05-14',
            'valor_total_centavos' => 10000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -10000],
                ['conta_id' => $this->contaDo($id), 'valor_centavos' => 10000],
            ],
        ]);

        $this->get(self::ENDERECO . "/$id");

        $this->assertSame(['O saldo volta para R$ 600,00'], $this->textos("//dialog[@id='excluir-saldo']//*[contains(@class,'aviso-fixo__titulo')]"));
    }

    public function testArquivadaNaoAtualizaNemExcluiSaldo(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        $ultimo = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-14 10:00:00'], ['id' => $this->contaDo($id)]);

        $this->get(self::ENDERECO . "/$id");

        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='atualizar-saldo']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='excluir-saldo']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//button[@data-modal='excluir-saldo']"));

        $this->post(self::ENDERECO . "/$id/saldo/$ultimo/excluir");

        $this->assertFlashMessage('Reative a aplicação antes de excluir um saldo.');
        $this->assertSame(52300, $this->saldoDaAplicacao($id));
    }

    public function testEmMovimentacoesOSaldoNaoSeExcluiELevaAoInvestimento(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        $lancamento = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);

        $this->get("/pessoal/movimentacoes/$lancamento");

        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@id='detalhe-movimentacao']//a[@href='/pessoal/investimentos/$id']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//button[@data-modal='confirmar-excluir']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='confirmar-excluir']"));

        $this->post("/pessoal/movimentacoes/$lancamento/excluir", ['versao' => '1']);

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Saldo de investimento se exclui na tela do investimento.');
        $this->assertSame(52300, $this->saldoDaAplicacao($id));
    }

    public function testNaListaOAtualizarSaldoFicaNoLugarDoLancarEEscolheACategoria(): void
    {
        $primeira = $this->cadastrar();
        $this->cadastrar(['chave_envio' => self::chave(6), 'nome' => 'Sem dinheiro', 'valor' => '']);
        $segunda = $this->cadastrar(['chave_envio' => self::chave(7), 'nome' => 'Outra aplicação', 'tipo' => 'viagens', 'valor' => '200,00']);

        $this->get(self::ENDERECO);

        $this->assertSame(['Novo investimento', 'Aplicar ou resgatar', 'Atualizar saldo'], $this->textos("//*[contains(@class,'topo')]//*[contains(@class,'botao')][not(ancestor::*[contains(@class,'botao')])]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//*[contains(@class,'topo__lancar')]"));
        $modal = "//dialog[@id='atualizar-saldo']";
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//form[@action='/pessoal/investimentos/saldo']"));
        $this->assertSame(['Escolha a categoria', 'CDB', 'Viagens'], $this->textos("$modal//select[@name='categoria']/option"));
        $this->assertSame(['Escolha a categoria e digite o saldo Entra como rendimento, não como receita.'], $this->textos("$modal//*[@data-rendeu]"));
        $this->assertSame(['Teve aporte ou resgate desde o último saldo que você não lançou?'], $this->textos("$modal//legend"));

        $this->post(self::ENDERECO . '/saldo', [
            'chave_envio' => self::chave(30),
            'categoria' => 'viagens.inter',
            'saldo' => '203,00',
            'aporte_ou_resgate' => 'nao',
        ]);

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Saldo atualizado');
        $this->assertSame(20300, $this->saldoDaAplicacao($segunda));
        $this->assertSame(50000, $this->saldoDaAplicacao($primeira));
    }

    public function testNaListaSemEscolherACategoriaVoltaComOModalAberto(): void
    {
        $this->cadastrar();

        $this->post(self::ENDERECO . '/saldo', [
            'chave_envio' => self::chave(30),
            'categoria' => '',
            'saldo' => '503,00',
            'aporte_ou_resgate' => 'nao',
        ]);

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 1 campo.');
        $this->assertSame(['Investimentos'], $this->textos('//h1'));
        $modal = "//dialog[@id='atualizar-saldo'][@data-abrir]";
        $this->assertSame(['Escolha a categoria.'], $this->textos("$modal//*[contains(@class,'campo__erro')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "$modal//input[@name='saldo'][@value='503,00']"));
        $this->assertSame(0, (int)$this->conexao->execute("SELECT COUNT(*) FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0));
    }

    public function testAplicacaoSemDinheiroNaoAtualizaPelaOutraDaCategoria(): void
    {
        $vazia = $this->cadastrar(['valor' => '']);
        $outra = $this->cadastrar(['chave_envio' => self::chave(7), 'nome' => 'Outra aplicação']);

        $this->get(self::ENDERECO . "/$vazia");
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='atualizar-saldo']"));

        $this->atualizarSaldo($vazia);

        $this->assertFlashMessage('Esta aplicação não tem dinheiro: lance a aplicação antes de atualizar o saldo.');
        $this->assertSame(50000, $this->saldoDaAplicacao($outra));
    }

    public function testToqueDuploNoSalvarDizQueJaFoiSalvo(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        $this->atualizarSaldo($id);

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Este saldo já foi salvo.');
        $this->assertSame(52300, $this->saldoDaAplicacao($id));
    }

    public function testDesfazerAntigoNaoMexeQuandoJaTemOutroSaldo(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        $primeiro = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);
        $recusa = 'Já tem um saldo informado depois deste: não dá mais para desfazer.';

        // O Desfazer do aviso de excluir, com outro saldo informado no meio.
        $this->post(self::ENDERECO . "/$id/saldo/$primeiro/excluir");
        $this->atualizarSaldo($id, ['chave_envio' => self::chave(31), 'saldo' => '530,00']);
        $this->post("/pessoal/lancamentos/$primeiro/restaurar");
        $this->assertFlashMessage($recusa);
        $this->assertSame(53000, $this->saldoDaAplicacao($id));

        // O Desfazer do aviso de salvar, idem.
        $segundo = (int)$this->conexao->execute("SELECT MAX(id) FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);
        $this->atualizarSaldo($id, ['chave_envio' => self::chave(32), 'saldo' => '540,00']);
        $this->post("/pessoal/lancamentos/$segundo/desfazer");
        $this->assertFlashMessage($recusa);
        $this->assertSame(54000, $this->saldoDaAplicacao($id));
    }

    public function testCategoriaComDuasAplicacoesReparteEOsDetalhesAvisam(): void
    {
        $primeira = $this->cadastrar();
        $segunda = $this->cadastrar(['chave_envio' => self::chave(7), 'nome' => 'Outra aplicação', 'valor' => '1.500,00']);

        $this->get(self::ENDERECO . "/$primeira");

        $modal = "//dialog[@id='atualizar-saldo']";
        $this->assertSame(['Saldo de CDB em 14 de maio'], $this->textos("$modal//label[@for='saldo']"));
        $this->assertSame(
            ['Some as aplicações desta categoria: Aplicação de exemplo e Outra aplicação. O que rendeu é repartido entre elas pelo saldo de cada uma.'],
            $this->textos("$modal//*[@data-repartido][not(@hidden)]"),
        );

        // De 2.000,00 para 2.040,00: 10,00 para a de 500,00 e 30,00 para a de 1.500,00.
        $this->atualizarSaldo($primeira, ['saldo' => '2.040,00']);

        $this->assertFlashMessage('Saldo atualizado');
        $this->assertSame([51000, 153000], [$this->saldoDaAplicacao($primeira), $this->saldoDaAplicacao($segunda)]);

        $this->get(self::ENDERECO . "/$primeira");
        $this->assertSame(
            ['O rendimento de 14 de maio deixa de contar aqui e nas outras aplicações da categoria. Dá para desfazer logo depois.'],
            $this->textos("//dialog[@id='excluir-saldo']//*[contains(@class,'aviso-fixo__texto')]"),
        );
        $this->get(self::ENDERECO);
        $this->assertSame(
            ['Some as aplicações desta categoria: Aplicação de exemplo e Outra aplicação. O que rendeu é repartido entre elas pelo saldo de cada uma.'],
            $this->textos("$modal//*[@data-repartido][not(@hidden)]"),
        );
    }

    public function testSemAplicacaoComDinheiroOLancarContinuaNoTopo(): void
    {
        $this->cadastrar(['valor' => '']);

        $this->get(self::ENDERECO);

        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'topo__lancar')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='atualizar-saldo']"));
    }

    public function testSoOUltimoSaldoSeExclui(): void
    {
        $id = $this->cadastrar();
        $this->atualizarSaldo($id);
        $primeiro = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'rendimento'")->fetchColumn(0);
        $this->atualizarSaldo($id, ['chave_envio' => self::chave(31), 'saldo' => '530,00']);

        $this->post(self::ENDERECO . "/$id/saldo/$primeiro/excluir");

        $this->assertRedirect(self::ENDERECO . "/$id");
        $this->assertFlashMessage('Só dá para excluir o último saldo informado desta aplicação.');
        $this->assertSame(53000, $this->saldoDaAplicacao($id));
    }
}
