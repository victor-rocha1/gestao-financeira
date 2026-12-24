<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MarcarRecorrencia;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\ChecklistDoMes;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Contas a pagar do perfil Pessoal (HU-34; Figma: Co-contas-a-pagar e
 * Co-contas-a-pagar-condomi-nio). Hoje é 14 de maio de 2027. Valores fictícios.
 */
class ContasAPagarControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_pessoal']]);
        PerfilAberto::limpar();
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

    private function conta(string $nome, int $dia, int $centavos, string $cadastro = '2027-05-01 09:00:00'): int
    {
        return $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => $nome,
            'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => $centavos,
            'dia_vencimento' => $dia,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
            'created_at' => $cadastro,
        ]);
    }

    public function testSemContaMostraOEstadoVazio(): void
    {
        $this->get('/pessoal/contas-a-pagar');

        $this->assertResponseOk();
        $this->assertSame(['Contas a pagar'], $this->textos($this->pagina(), '//h1'));
        $this->assertStringContainsString('Nada a pagar neste mês', $this->pagina());
        $this->assertStringNotContainsString('Em breve', $this->pagina());
    }

    public function testSeparaEmAtrasadaProximosSeteDiasEDepoisComOsTotais(): void
    {
        $this->conta('Condomínio', 10, 48000);
        $this->conta('Internet', 15, 11990);
        $this->conta('Academia', 21, 9990);
        $this->conta('Dízimo', 25, 15000);

        $this->get('/pessoal/contas-a-pagar');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertStringContainsString('Atrasada, R$ 480,00', $html);
        $this->assertStringContainsString('Venceu em 10 de maio, há 4 dias', $html);
        $this->assertStringContainsString('Próximos 7 dias, R$ 219,80', $html);
        $this->assertStringContainsString('Amanhã, 15 de maio', $html);
        $this->assertStringContainsString('Depois, R$ 150,00', $html);
        $this->assertStringContainsString('Falta pagar no mês', $html);
        $this->assertStringContainsString('R$ 849,80', $html);
        $this->assertStringContainsString('Tudo isso já está descontado do disponível no Início.', $html);
        $this->assertLessThan(strpos($html, 'Próximos 7 dias'), strpos($html, 'Atrasada'));
        $this->assertLessThan(strpos($html, 'Depois'), strpos($html, 'Próximos 7 dias'));
    }

    public function testJaPagueiGravaVoltaComDesfazerEVaiParaPagas(): void
    {
        $id = $this->conta('Condomínio', 10, 48000);
        $this->get("/pessoal/contas-a-pagar/$id/pagar");
        $this->assertResponseOk();
        $this->assertStringContainsString('Condomínio já foi paga?', $this->pagina());

        $this->post("/pessoal/contas-a-pagar/$id/pagar", [
            'chave_envio' => self::chave(5),
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
        ]);

        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertFlashMessage('Condomínio, R$ 480,00, pago');
        $this->assertSame(-48000, $this->saldo('inter'));
        $this->assertStringStartsWith('/pessoal/lancamentos/', (string)$this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringContainsString('Pagas, R$ 480,00', $this->pagina());
        $this->assertStringContainsString('Paga em 14 de maio', $this->pagina());
        $this->assertStringNotContainsString('Atrasada', $this->pagina());
    }

    public function testComACategoriaArquivadaAvisaENaoGrava(): void
    {
        $id = $this->conta('Condomínio', 10, 48000);
        $this->conexao->update('categorias', ['arquivada_em' => '2027-05-03 10:00:00'], ['id' => $this->ids['categoria_refeicao']]);

        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(6), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);

        $this->assertResponseOk();
        $this->assertStringContainsString('A categoria desta conta está arquivada', $this->pagina());
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    public function testDuploToqueGravaUmaVez(): void
    {
        $id = $this->conta('Internet', 15, 11990);
        $envio = ['chave_envio' => self::chave(6), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14'];

        $this->post("/pessoal/contas-a-pagar/$id/pagar", $envio);
        $this->post("/pessoal/contas-a-pagar/$id/pagar", $envio);

        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertSame(-11990, $this->saldo('inter'));
    }

    public function testSemDataNaoGravaEMostraOErro(): void
    {
        $id = $this->conta('Internet', 15, 11990);

        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(7), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '']);

        $this->assertResponseOk();
        $this->assertStringContainsString('Informe a data do pagamento.', $this->pagina());
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testContaDeMesAnteriorNaoPagaContinuaAtrasada(): void
    {
        $id = $this->conta('Condomínio', 10, 48000, '2027-03-20 09:00:00');

        $this->get('/pessoal/contas-a-pagar');

        $html = $this->pagina();
        $this->assertStringContainsString('Atrasada, R$ 1.440,00', $html);
        $this->assertStringContainsString('Venceu em 10 de março', $html);
        $this->assertStringContainsString('Venceu em 10 de abril', $html);
        $this->assertNotSame([], $this->nos($html, "//a[@href='/pessoal/contas-a-pagar/$id/pagar?mes=2027-04']"));
        $this->assertNotSame([], $this->nos($html, "//a[@href='/pessoal/contas-a-pagar/$id/pagar']"));
    }

    public function testCadastradaEsteMesNaoCriaAtrasosDeAntes(): void
    {
        $this->conta('Condomínio', 10, 48000);

        $this->get('/pessoal/contas-a-pagar');

        $this->assertStringContainsString('Atrasada, R$ 480,00', $this->pagina());
        $this->assertStringNotContainsString('de abril', $this->pagina());
    }

    public function testPagarOMesAtrasadoNaoMarcaODeste(): void
    {
        $id = $this->conta('Condomínio', 10, 48000, '2027-04-02 09:00:00');
        $this->get("/pessoal/contas-a-pagar/$id/pagar?mes=2027-04");
        $this->assertResponseOk();
        $this->assertStringContainsString('Condomínio já foi paga?', $this->pagina());

        $this->post("/pessoal/contas-a-pagar/$id/pagar?mes=2027-04", [
            'chave_envio' => self::chave(8),
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
        ]);

        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->get('/pessoal/contas-a-pagar');
        $html = $this->pagina();
        $this->assertStringContainsString('Atrasada, R$ 480,00', $html);
        $this->assertStringContainsString('Venceu em 10 de maio', $html);
        $this->assertStringNotContainsString('Venceu em 10 de abril', $html);
        $competencias = $this->conexao->execute('SELECT competencia FROM contas_a_pagar')->fetchAll('assoc');
        $this->assertSame([['competencia' => '2027-04-01']], $competencias);
    }

    public function testJaPagueiMarcaOChecklistDoInicio(): void
    {
        $id = $this->conta('Internet', 15, 11990);
        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(9), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);

        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $item = (new ChecklistDoMes(new Date('2027-05-14')))->ler(new Date('2027-05-01'))['contas'][0];
        PerfilAberto::limpar();

        $this->assertTrue($item['paga']);
        $this->assertSame('lancamento', $item['origem']);
    }

    public function testMarcadaAMaoNoChecklistApareceEmPagas(): void
    {
        $id = $this->conta('Internet', 15, 11990);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new MarcarRecorrencia(new Date('2027-05-14')))->marcar($id);
        PerfilAberto::limpar();

        $this->get('/pessoal/contas-a-pagar');

        $this->assertStringContainsString('Pagas, R$ 119,90', $this->pagina());
        $this->assertStringContainsString('Nada a pagar neste mês', $this->pagina());
    }

    public function testMudarARegraNaoMudaOQueJaFoiPago(): void
    {
        $id = $this->conta('Condomínio', 10, 48000);
        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(10), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);
        $this->conexao->update('recorrencias', ['valor_centavos' => 50000, 'nome' => 'Condomínio novo'], ['id' => $id]);

        $this->get('/pessoal/contas-a-pagar');

        $this->assertStringContainsString('Pagas, R$ 480,00', $this->pagina());
        $this->assertStringContainsString('Condomínio', $this->pagina());
        $this->assertStringNotContainsString('Condomínio novo', $this->pagina());
    }

    public function testNovaContaAvulsaPagarECancelar(): void
    {
        $this->get('/pessoal/contas-a-pagar/nova');
        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='vence_em'][@type='date']"));

        $this->post('/pessoal/contas-a-pagar/nova', [
            'nome' => 'IPVA', 'valor' => '900,00', 'vence_em' => '2027-05-20',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'conta_id' => '', 'descricao' => '',
        ]);
        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertFlashMessage('IPVA cadastrada.');
        $id = (int)$this->conexao->execute('SELECT id FROM contas_a_pagar')->fetchColumn(0);

        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringContainsString('Próximos 7 dias, R$ 900,00', $this->pagina());
        $this->assertNotSame([], $this->nos($this->pagina(), "//a[@href='/pessoal/contas-a-pagar/avulsas/$id/pagar']"));

        $this->get("/pessoal/contas-a-pagar/avulsas/$id/pagar");
        $this->assertStringContainsString('IPVA já foi paga?', $this->pagina());
        $this->assertStringContainsString('Cancelar esta conta', $this->pagina());

        $this->post("/pessoal/contas-a-pagar/avulsas/$id/cancelar");
        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertFlashMessage('IPVA cancelada.');
        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringContainsString('Nada a pagar neste mês', $this->pagina());
    }

    public function testNovaContaComErroMostraOsCampos(): void
    {
        $this->post('/pessoal/contas-a-pagar/nova', ['nome' => '', 'valor' => '0', 'vence_em' => '', 'categoria_id' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Dê um nome.');
        $this->assertResponseContains('Informe um valor maior que zero.');
        $this->assertResponseContains('Informe o vencimento.');
        $this->assertSame(0, $this->contar('contas_a_pagar'));
    }

    public function testPagarAvulsaEDepoisNaoCancela(): void
    {
        $this->post('/pessoal/contas-a-pagar/nova', [
            'nome' => 'Consulta', 'valor' => '250,00', 'vence_em' => '2027-05-10',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
        ]);
        $id = (int)$this->conexao->execute('SELECT id FROM contas_a_pagar')->fetchColumn(0);

        $this->post("/pessoal/contas-a-pagar/avulsas/$id/pagar", ['chave_envio' => self::chave(11), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);
        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertSame(-25000, $this->saldo('inter'));

        $this->post("/pessoal/contas-a-pagar/avulsas/$id/cancelar");
        $this->assertFlashMessage('Conta paga não se cancela.');
        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringContainsString('Pagas, R$ 250,00', $this->pagina());
    }

    public function testCancelarSoPorPost(): void
    {
        $this->get('/pessoal/contas-a-pagar/avulsas/1/cancelar');

        $this->assertResponseCode(404);
    }

    public function testLancarOMesmoGastoDeUmaContaJaPagaAvisa(): void
    {
        $id = $this->conta('Internet', 15, 11990);
        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(12), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);

        $this->post('/pessoal/lancar', [
            'chave_envio' => self::chave(13),
            'voltar' => '/pessoal',
            'valor' => '119,90',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
            'descricao' => '',
        ]);

        $this->assertRedirect('/pessoal');
        $this->assertSame('flash/atencao', $this->_requestSession->read('Flash.flash.1.element'));
        $this->assertSame(
            'Parece a conta Internet, já paga em 14 de maio. Se for a mesma, desfaça este lançamento.',
            $this->_requestSession->read('Flash.flash.1.message'),
        );
    }

    public function testGastoDiferenteNaoAvisa(): void
    {
        $id = $this->conta('Internet', 15, 11990);
        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(14), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);

        $this->post('/pessoal/lancar', [
            'chave_envio' => self::chave(15),
            'voltar' => '/pessoal',
            'valor' => '32,50',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
            'descricao' => '',
        ]);

        $this->assertRedirect('/pessoal');
        $this->assertNull($this->_requestSession->read('Flash.flash.1'));
    }

    public function testFaturaPagaVaiParaPagasEAProximaApareceForaDoTotal(): void
    {
        $pessoal = $this->ids['perfil_pessoal'];
        $conta = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => 'cartao', 'nome' => 'Cartão Inter', 'banco' => 'inter']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $pessoal, 'conta_id' => $conta, 'limite_centavos' => 500000,
            'dia_fechamento' => 8, 'dia_vencimento' => 16, 'conta_pagamento_id' => $this->ids['conta_inter'],
        ]);
        $faturas = [];
        foreach (['05', '06'] as $mes) {
            $faturas[$mes] = $this->inserir('faturas', ['perfil_id' => $pessoal, 'cartao_id' => $cartao, 'mes' => "2027-$mes-01", 'fecha_em' => "2027-$mes-08", 'vence_em' => "2027-$mes-16"]);
        }
        PerfilAberto::definir($pessoal);
        $gravar = new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']);
        foreach ([['2027-05-02', '05', 90000], ['2027-05-10', '06', 7000]] as $i => [$data, $mes, $valor]) {
            $gravar->criar([
                'chave_envio' => self::chave(60 + $i), 'tipo' => 'compra_cartao', 'data' => $data, 'parcelas' => 1, 'valor_total_centavos' => $valor,
                'linhas' => [
                    ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => $valor, 'competencia' => '2027-05-01'],
                    ['conta_id' => $conta, 'valor_centavos' => -$valor, 'fatura_id' => $faturas[$mes]],
                ],
            ]);
        }
        $gravar->criar([
            'chave_envio' => self::chave(62), 'tipo' => 'pagamento_fatura', 'data' => '2027-05-12', 'valor_total_centavos' => 90000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -90000],
                ['conta_id' => $conta, 'valor_centavos' => 90000, 'fatura_id' => $faturas['05']],
            ],
        ]);
        PerfilAberto::limpar();

        $this->get('/pessoal/contas-a-pagar');

        $html = $this->pagina();
        $linhas = fn(string $xpath): array => array_map(fn(string $texto): string => trim((string)preg_replace('/\s+/u', ' ', $texto)), $this->textos($html, $xpath));
        $this->assertStringContainsString('Nada a pagar neste mês', $html);
        $this->assertStringContainsString('Pagas, R$ 900,00', $html);
        $this->assertSame(
            ['Fatura Inter Paga em 12 de maio R$ 900,00'],
            $linhas("//section[@aria-labelledby='pagas-titulo']//a[@href='/pessoal/cartoes/$cartao/faturas/2027-05']"),
        );
        $this->assertSame(
            ['Fatura Inter Vence em 16 de junho, ainda recebe compras R$ 70,00'],
            $linhas("//section[@aria-labelledby='proxima-fatura-titulo']//a[@href='/pessoal/cartoes/$cartao/faturas/2027-06']"),
        );
    }

    public function testFaturaDoCartaoEntraNaListaEnoQueFaltaPagar(): void
    {
        $this->conta('Internet', 25, 11990);
        $pessoal = $this->ids['perfil_pessoal'];
        $conta = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => 'cartao', 'nome' => 'Cartão Inter', 'banco' => 'inter']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $pessoal, 'conta_id' => $conta, 'limite_centavos' => 500000,
            'dia_fechamento' => 13, 'dia_vencimento' => 20, 'conta_pagamento_id' => $this->ids['conta_inter'],
        ]);
        $fatura = $this->inserir('faturas', ['perfil_id' => $pessoal, 'cartao_id' => $cartao, 'mes' => '2027-05-01', 'fecha_em' => '2027-05-13', 'vence_em' => '2027-05-20']);
        PerfilAberto::definir($pessoal);
        (new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']))->criar([
            'chave_envio' => self::chave(30),
            'tipo' => 'compra_cartao',
            'data' => '2027-05-10',
            'descricao' => 'Compra de teste',
            'parcelas' => 1,
            'valor_total_centavos' => 132100,
            'linhas' => [
                ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 132100, 'competencia' => '2027-05-01'],
                ['conta_id' => $conta, 'valor_centavos' => -132100, 'fatura_id' => $fatura],
            ],
        ]);
        PerfilAberto::limpar();

        $this->get('/pessoal/contas-a-pagar');

        $html = $this->pagina();
        $this->assertStringContainsString('Próximos 7 dias, R$ 1.321,00', $html);
        $this->assertNotSame([], $this->nos($html, "//a[@href='/pessoal/cartoes/$cartao/faturas/2027-05/pagar']"));
        $this->assertSame(['Contas', 'Fatura Inter'], $this->textos($html, "//dl[contains(@class,'pagamentos__partes')]//dt"));
        $this->assertSame(['R$ 119,90', 'R$ 1.321,00'], $this->textos($html, "//dl[contains(@class,'pagamentos__partes')]//dd"));
        $this->assertStringContainsString('R$ 1.440,90', $html);
    }

    public function testJaEstavaPagaTiraOMesAtrasadoSemLancarDeNovo(): void
    {
        $id = $this->conta('Condomínio', 10, 48000, '2027-04-02 09:00:00');
        $this->get("/pessoal/contas-a-pagar/$id/pagar?mes=2027-04");
        $this->assertStringContainsString('Já estava paga', $this->pagina());

        $this->post("/pessoal/contas-a-pagar/$id/ja-estava-paga?mes=2027-04");

        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertFlashMessage('Condomínio de abril marcada como paga.');
        $this->assertSame(0, $this->saldo('inter'));
        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringNotContainsString('Venceu em 10 de abril', $this->pagina());
        $this->assertStringContainsString('Venceu em 10 de maio', $this->pagina());
    }

    public function testJaEstavaPagaSoParaMesQuePassouESoPorPost(): void
    {
        $id = $this->conta('Condomínio', 10, 48000);
        $this->get("/pessoal/contas-a-pagar/$id/pagar");
        $this->assertStringNotContainsString('Já estava paga', $this->pagina());

        $this->post("/pessoal/contas-a-pagar/$id/ja-estava-paga?mes=2027-05");
        $this->assertFlashMessage('Só um mês que já passou se marca assim.');

        $this->post("/pessoal/contas-a-pagar/$id/ja-estava-paga");
        $this->assertResponseCode(404);

        $this->get("/pessoal/contas-a-pagar/$id/ja-estava-paga?mes=2027-04");
        $this->assertResponseCode(404);
    }

    public function testJaPagueiComOValorQueVeioDiferente(): void
    {
        $id = $this->conta('Energia', 18, 18000);
        $this->get("/pessoal/contas-a-pagar/$id/pagar");
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='valor'][@value='180,00']"));

        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(16), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14', 'valor' => '213,40']);

        $this->assertFlashMessage('Energia, R$ 213,40, pago');
        $this->assertSame(-21340, $this->saldo('inter'));
        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringContainsString('Pagas, R$ 213,40', $this->pagina());
    }

    public function testValorEDataInvalidosNaoGravam(): void
    {
        $id = $this->conta('Energia', 18, 18000);

        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(17), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-13-01', 'valor' => '0']);

        $this->assertResponseOk();
        $this->assertStringContainsString('Informe a data do pagamento.', $this->pagina());
        $this->assertStringContainsString('Informe um valor como 1.234,56.', $this->pagina());
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testDesfeitoELancadoPeloLancarNaoContaDuasVezes(): void
    {
        $id = $this->conta('Condomínio', 10, 48000);
        $this->post("/pessoal/contas-a-pagar/$id/pagar", ['chave_envio' => self::chave(18), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);
        $pago = (int)$this->conexao->execute('SELECT lancamento_id FROM contas_a_pagar')->fetchColumn(0);
        $this->post("/pessoal/lancamentos/$pago/desfazer");
        $this->post('/pessoal/lancar', [
            'chave_envio' => self::chave(19), 'voltar' => '/pessoal', 'valor' => '480,00',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14', 'descricao' => '',
        ]);

        $this->get('/pessoal/contas-a-pagar');

        $this->assertStringContainsString('Pagas, R$ 480,00', $this->pagina());
        $this->assertStringContainsString('Nada a pagar neste mês', $this->pagina());
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $this->assertSame(0, (new \Financeiro\Service\LivreNoCaixa())->ler(new Date('2027-05-14'))['pagamentos']);
        PerfilAberto::limpar();
    }

    public function testGastoMenorNaCategoriaNaoPagaAConta(): void
    {
        $this->conta('Aluguel', 25, 180000);
        $this->post('/pessoal/lancar', [
            'chave_envio' => self::chave(20), 'voltar' => '/pessoal', 'valor' => '30,00',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14', 'descricao' => '',
        ]);

        $this->get('/pessoal/contas-a-pagar');

        $this->assertStringContainsString('Depois, R$ 1.800,00', $this->pagina());
    }

    public function testAvulsaDeMesQueVemAvisaQuandoAparece(): void
    {
        $this->post('/pessoal/contas-a-pagar/nova', [
            'nome' => 'IPVA', 'valor' => '900,00', 'vence_em' => '2027-07-20',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
        ]);

        $this->assertFlashMessage('IPVA cadastrada. Aparece em julho de 2027.');
    }

    public function testRecorrentesSemContaMostraOEstadoVazio(): void
    {
        $this->get('/pessoal/contas-a-pagar/recorrentes');

        $this->assertResponseOk();
        $this->assertStringContainsString('Nenhuma conta recorrente', $this->pagina());
        $this->assertSame(['Recorrentes'], $this->textos($this->pagina(), "//nav[contains(@class,'abas')]/a[@aria-current='page']"));
    }

    public function testRecorrentesSomamOCustoFixoPorMesEPorAno(): void
    {
        $this->conta('Aluguel', 5, 145000);
        $this->conexao->update('recorrencias', ['valor_varia' => true], ['id' => $this->conta('Energia', 18, 21430)]);
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => 'Filmes',
            'tipo' => 'assinatura',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => 3990,
            'dia_vencimento' => 2,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
        ]);
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => 'Encerrada',
            'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'valor_centavos' => 99900,
            'dia_vencimento' => 2,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
            'termina_em' => '2027-04-01',
        ]);

        $this->get('/pessoal/contas-a-pagar/recorrentes');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertStringContainsString('Contas fixas, R$ 1.664,30', $html);
        $this->assertStringContainsString('Todo dia 18, valor varia', $html);
        $this->assertStringContainsString('Assinaturas, R$ 39,90', $html);
        $this->assertStringContainsString('R$ 1.704,20', $html);
        $this->assertStringContainsString('São R$ 20.450,40 em um ano, se nada mudar.', $html);
        $this->assertStringContainsString('3 cobranças neste mês.', $html);
        $this->assertStringNotContainsString('Encerrada', $html);
    }

    public function testContaDeOutroPerfilNaoAbre(): void
    {
        $outra = $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'],
            'nome' => 'Da empresa',
            'tipo' => 'conta_fixa',
            'conta_id' => $this->ids['conta_vr'],
            'valor_centavos' => 1000,
            'dia_vencimento' => 20,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
        ]);

        $this->get("/pessoal/contas-a-pagar/$outra/pagar");

        $this->assertResponseCode(404);
    }

    public function testDoJaPagueiSeCorrigeOValorDaContaFixaEVolta(): void
    {
        $id = $this->conta('Doação', 25, 90000);
        $this->get("/pessoal/contas-a-pagar/$id/pagar");
        $corrigir = "/pessoal/contas-fixas/$id/editar?volta=/pessoal/contas-a-pagar";
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='$corrigir']"));

        $this->get($corrigir);
        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='volta'][@value='/pessoal/contas-a-pagar']"));
        $this->post("/pessoal/contas-fixas/$id/editar", [
            'volta' => '/pessoal/contas-a-pagar',
            'nome' => 'Doação',
            'valor' => '90,00',
            'dia_vencimento' => '25',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
            'conta_id' => (string)$this->ids['conta_inter'],
        ]);

        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertFlashMessage('Doação salva: R$ 90,00.');
        $this->assertSame(9000, (int)$this->conexao->execute('SELECT valor_centavos FROM recorrencias WHERE id = ?', [$id])->fetchColumn(0));
        // O valor novo aparece em todo lugar que mostra a conta.
        $this->conexao->update('perfis', ['abertura_passo' => 8], ['id' => $this->ids['perfil_pessoal']]);
        foreach (['/pessoal', '/pessoal/contas-a-pagar', '/pessoal/contas-a-pagar/recorrentes', '/pessoal/contas-fixas', "/pessoal/lancar?recorrencia=$id"] as $tela) {
            $this->get($tela);
            $this->assertStringContainsString('90,00', $this->pagina(), $tela);
            $this->assertStringNotContainsString('900,00', $this->pagina(), $tela);
        }
    }

    public function testVoltaSoParaTelaDoPerfil(): void
    {
        $id = $this->conta('Doação', 25, 90000);
        foreach (['https://exemplo.invalido', '//exemplo.invalido', '/vr', '/pessoalx', '/pessoal/../vr', "/pessoal\n"] as $volta) {
            $this->post("/pessoal/contas-fixas/$id/editar", [
                'volta' => $volta, 'nome' => 'Doação', 'valor' => '90,00', 'dia_vencimento' => '25',
                'categoria_id' => (string)$this->ids['categoria_refeicao'],
            ]);
            $this->assertRedirect('/pessoal/contas-fixas', $volta);
        }
    }

    public function testCorrigeAContaAvulsaAberta(): void
    {
        $this->post('/pessoal/contas-a-pagar/nova', [
            'nome' => 'Consulta', 'valor' => '2.500,00', 'vence_em' => '2027-05-20',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
        ]);
        $id = (int)$this->conexao->execute('SELECT id FROM contas_a_pagar')->fetchColumn(0);
        $editar = "/pessoal/contas-a-pagar/avulsas/$id/editar";
        $this->get("/pessoal/contas-a-pagar/avulsas/$id/pagar");
        $this->assertCount(1, $this->nos($this->pagina(), "//a[starts-with(@href,'$editar')]"));
        $this->get($editar);
        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//form[@action='$editar']//input[@name='valor'][@value='2.500,00']"));

        $dados = ['nome' => 'Consulta', 'vence_em' => '2027-05-21', 'categoria_id' => (string)$this->ids['categoria_refeicao']];
        $this->post($editar, $dados + ['valor' => '1.00,00']);
        $this->assertResponseOk();
        $this->assertStringContainsString('Informe um valor maior que zero.', $this->pagina());

        $this->post($editar, $dados + ['valor' => '250,00']);
        $this->assertRedirect('/pessoal/contas-a-pagar');
        $this->assertFlashMessage('Consulta salva: R$ 250,00.');
        $this->get('/pessoal/contas-a-pagar');
        $this->assertStringContainsString('Próximos 7 dias, R$ 250,00', $this->pagina());
        $this->assertSame(1, $this->contar('contas_a_pagar'));

        // Paga, o valor se corrige pelo lançamento: a linha das Pagas leva a ele.
        $this->post("/pessoal/contas-a-pagar/avulsas/$id/pagar", ['chave_envio' => self::chave(70), 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14']);
        $lancamento = (int)$this->conexao->execute('SELECT lancamento_id FROM contas_a_pagar')->fetchColumn(0);
        $this->get('/pessoal/contas-a-pagar');
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/movimentacoes/$lancamento']"));
        $this->post($editar, $dados + ['valor' => '1,00']);
        $this->assertFlashMessage('Esta conta já foi paga: corrija o valor em Movimentações.');
    }

    private function noCartao(string $nome, int $dia, int $centavos): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 500000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
        $id = $this->conta($nome, $dia, $centavos);
        $this->conexao->update('recorrencias', ['conta_id' => $conta], ['id' => $id]);

        return $id;
    }

    public function testContaNoCartaoEntraSozinhaNaFaturaQuandoOSistemaAbre(): void
    {
        $this->noCartao('Filmes', 5, 3000);

        $this->get('/pessoal');

        $this->assertSame(['compra_cartao'], $this->conexao->execute('SELECT tipo FROM lancamentos')->fetchAll('num')[0]);
        $this->assertStringContainsString('Filmes entrou sozinha na fatura do cartão.', $this->pagina());

        // Uma vez só, e nada a pagar à mão.
        $this->get('/pessoal/contas-a-pagar');
        $this->assertSame(1, $this->contar('lancamentos'));
        $this->assertStringNotContainsString('entrou sozinha', $this->pagina());
        $this->assertSame([], $this->nos($this->pagina(), "//section[@aria-labelledby='atrasadas-titulo']"));
    }

    public function testAntesDaAberturaNadaEntraSozinho(): void
    {
        $this->noCartao('Filmes', 5, 3000);
        $this->conexao->update('perfis', ['abertura_concluida_em' => null], ['id' => $this->ids['perfil_pessoal']]);

        $this->get('/pessoal');

        $this->assertSame(0, $this->contar('lancamentos'));
    }

    public function testContaNoCartaoDizQueEntraNaFaturaENaoPedeOBanco(): void
    {
        $id = $this->noCartao('Filmes', 20, 3000);

        $this->get('/pessoal/contas-a-pagar');
        $linha = "//section[@aria-labelledby='proximas-titulo']//*[contains(@class,'linha__descricao')]";
        $descricoes = array_map(fn($no): string => trim($no->textContent), $this->nos($this->pagina(), $linha));
        $this->assertContains('Entra sozinha na fatura do Cartão de exemplo em 20 de maio', $descricoes);

        // Tocando nela, dá para adiantar: o cartão já vem escolhido.
        $this->get("/pessoal/contas-a-pagar/$id/pagar");
        $this->assertStringContainsString('Filmes já foi cobrada?', $this->pagina());
        $escolhido = $this->nos($this->pagina(), "//select[@name='conta_id']/option[@selected]");
        $this->assertSame(['Cartão de exemplo'], array_map(fn($no): string => $no->textContent, $escolhido));
    }
}
