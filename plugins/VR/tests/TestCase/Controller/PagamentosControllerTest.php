<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Pagamentos da empresa (HU-33 F6; Figma: Co-vr-pagamentos e Co-vr-pagar-contabilidade).
 * Valores fictícios.
 */
class PagamentosControllerTest extends TestCase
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
        $vr = $this->ids['perfil_vr'];
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $vr]);
        $this->ids['contabilidade'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Contabilidade']);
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

    private function contaFixa(): int
    {
        return $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'],
            'nome' => 'Contabilidade',
            'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['contabilidade'],
            'conta_id' => $this->ids['conta_vr'],
            'valor_centavos' => 18000,
            'dia_vencimento' => 17,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);
    }

    public function testSemContaFixaMostraOEstadoVazioEOCartaoNaoDefinido(): void
    {
        $this->get('/vr/pagamentos');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertStringContainsString('A pagar, R$ 0,00', $html);
        $this->assertStringContainsString('Nada a pagar neste mês', $html);
        $this->assertStringContainsString('Ainda não definido. Quando houver um, a fatura aparece aqui para pagar.', $html);
        $this->assertStringContainsString('Cartão da ' . Configure::read('identidade.empresa.nome'), $html);
        $this->assertStringNotContainsString('Em breve', $html);
    }

    public function testListaAContaFixaComOVencimento(): void
    {
        $id = $this->contaFixa();

        $this->get('/vr/pagamentos');

        $this->assertResponseOk();
        $this->assertStringContainsString('A pagar, R$ 180,00', $this->pagina());
        $this->assertStringContainsString('17 de maio, em 3 dias', $this->pagina());
        $this->assertNotSame([], $this->nos($this->pagina(), "//a[@href='/vr/pagamentos/$id/pagar']"));
    }

    public function testJaPagueiGravaEVoltaComDesfazer(): void
    {
        $id = $this->contaFixa();
        $this->get("/vr/pagamentos/$id/pagar");
        $this->assertResponseOk();
        $this->assertStringContainsString('Contabilidade já foi paga?', $this->pagina());

        $this->post("/vr/pagamentos/$id/pagar", [
            'chave_envio' => self::chave(5),
            'conta_id' => (string)$this->ids['conta_vr'],
            'data' => '2027-05-14',
        ]);

        $this->assertRedirect('/vr/pagamentos');
        $this->assertFlashMessage('Contabilidade, R$ 180,00, pago');
        $this->assertSame(-18000, $this->saldo('vr'));
        $this->assertStringStartsWith('/vr/lancamentos/', (string)$this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->get('/vr/pagamentos');
        $this->assertStringContainsString('Pagos, R$ 180,00', $this->pagina());
        $this->assertStringContainsString('Pago em 14 de maio', $this->pagina());
    }

    public function testDuploToqueNoJaPagueiGravaUmaVez(): void
    {
        $id = $this->contaFixa();
        $envio = ['chave_envio' => self::chave(5), 'conta_id' => (string)$this->ids['conta_vr'], 'data' => '2027-05-14'];

        $this->post("/vr/pagamentos/$id/pagar", $envio);
        $this->post("/vr/pagamentos/$id/pagar", $envio);

        $this->assertRedirect('/vr/pagamentos');
        $this->assertFlashMessage('Este lançamento já foi gravado.');
        $this->assertSame(-18000, $this->saldo('vr'));
    }

    public function testPagarSemDataMostraErroNoCampo(): void
    {
        $id = $this->contaFixa();

        $this->post("/vr/pagamentos/$id/pagar", ['chave_envio' => self::chave(5), 'conta_id' => (string)$this->ids['conta_vr'], 'data' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Informe a data do pagamento.');
        $this->assertSame(0, $this->saldo('vr'));
    }

    public function testContaQueNaoExisteDa404(): void
    {
        $this->get('/vr/pagamentos/999999/pagar');

        $this->assertResponseCode(404);
    }

    public function testSepararSemValorAvisaENaoGrava(): void
    {
        $this->post('/vr/pagamentos/impostos', ['valor' => '']);

        $this->assertRedirect('/vr/pagamentos');
        $this->assertFlashMessage('Informe um valor como 1.234,56.');
        $this->assertSame(0, $this->contar('reservas'));
    }

    public function testTiraDosImpostosOQueFoiSeparadoAMais(): void
    {
        $this->inserir('reservas', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $this->ids['conta_vr'], 'nome' => 'Impostos', 'valor_centavos' => 50000]);

        $this->post('/vr/pagamentos/impostos', ['valor' => '450,00', 'operacao' => 'tirar']);
        $this->assertFlashMessage('R$ 450,00 de volta ao livre');
        $this->post('/vr/pagamentos/impostos', ['valor' => '50,01', 'operacao' => 'tirar']);
        $this->assertFlashMessage('Maior que o separado para impostos: R$ 50,00.');

        $this->assertSame(5000, (int)$this->conexao->execute('SELECT valor_centavos FROM reservas')->fetchColumn(0));
    }
}
