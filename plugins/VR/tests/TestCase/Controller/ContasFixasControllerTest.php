<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Contas fixas da empresa (HU-33 F6): o cadastro, igual ao do Pessoal, aparece nos Pagamentos
 * do mês. Valores fictícios.
 */
class ContasFixasControllerTest extends TestCase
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

    public function testCadastraAContaFixaQueApareceNosPagamentos(): void
    {
        $this->get('/vr/contas-fixas/nova');
        $this->assertResponseOk();
        $this->assertStringNotContainsString('Categoria refeicao', (string)$this->_response->getBody());

        $this->post('/vr/contas-fixas/nova', [
            'tipo' => 'conta_fixa',
            'nome' => 'Contabilidade',
            'valor' => '180,00',
            'dia_vencimento' => '17',
            'categoria_id' => (string)$this->ids['contabilidade'],
            'conta_id' => (string)$this->ids['conta_vr'],
        ]);

        $this->assertRedirect('/vr/contas-fixas');
        $this->get('/vr/pagamentos');
        $this->assertStringContainsString('A pagar, R$ 180,00', (string)$this->_response->getBody());
    }

    public function testNomeVazioMostraErro(): void
    {
        $this->post('/vr/contas-fixas/nova', [
            'tipo' => 'conta_fixa',
            'nome' => '',
            'valor' => '180,00',
            'dia_vencimento' => '17',
            'categoria_id' => (string)$this->ids['contabilidade'],
            'conta_id' => (string)$this->ids['conta_vr'],
        ]);

        $this->assertResponseOk();
        $this->assertSame(0, $this->contar('recorrencias'));
    }
}
