<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Saldo inicial da VR (HU-33 F1; Figma: Co-vr-saldo-inicial e Ce-vr-saldo-inicial). Na primeira
 * vez, o perfil só mostra esta tela, sem menu e sem Lançar. Valores fictícios.
 */
class SaldoInicialControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const TELA = '/vr/saldo-inicial';

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->ids['conta_patrimonio_vr'] = $this->inserir('contas', [
            'perfil_id' => $this->ids['perfil_vr'],
            'tipo' => 'patrimonio_inicial',
            'nome' => 'Patrimônio inicial',
        ]);
        PerfilAberto::limpar();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    private function comecada(): bool
    {
        return $this->conexao->execute('SELECT abertura_concluida_em FROM perfis WHERE id = ?', [$this->ids['perfil_vr']])
            ->fetch('assoc')['abertura_concluida_em'] !== null;
    }

    public function testSemSaldoInicialQualquerTelaLevaAEle(): void
    {
        foreach (['/vr', '/vr/movimentacoes', '/vr/configuracoes'] as $endereco) {
            $this->get($endereco);
            $this->assertRedirect(self::TELA, $endereco);
        }
    }

    public function testMostraATelaSemMenuESemLancarComABolinha(): void
    {
        $this->get(self::TELA);

        $this->assertResponseOk();
        $html = $this->pagina();
        $empresa = Configure::read('identidade.empresa.nome');
        $this->assertSame(['Saldo inicial da ' . $empresa], $this->textos($html, '//h1'));
        $this->assertSame(['Com quanto a empresa começa?'], $this->textos($html, "//h2[@id='saldo-titulo']"));
        $this->assertSame([], $this->nos($html, "//a[contains(@href,'/vr/lancar')]"));
        $this->assertSame([], $this->nos($html, "//nav//a[contains(@href,'/vr/movimentacoes')]"));
        $this->assertNotSame([], $this->nos($html, "//*[contains(@class,'topo__perfil') or contains(@class,'menu-lateral__perfil')]"));
        $this->assertCount(1, $this->nos($html, "//input[@name='saldo']"));
        $this->assertCount(1, $this->nos($html, "//input[@name='impostos']"));
    }

    public function testComecarGravaEAbreOInicio(): void
    {
        $this->post(self::TELA, ['saldo' => '1.500,00', 'impostos' => '300,00']);

        $this->assertRedirect('/vr');
        $this->assertTrue($this->comecada());
        $this->assertSame(150000, $this->saldo('vr'));
        $this->assertSame(30000, (int)$this->conexao->execute(
            'SELECT valor_centavos FROM reservas WHERE perfil_id = ?',
            [$this->ids['perfil_vr']],
        )->fetchColumn(0));

        $this->get('/vr');
        $this->assertResponseOk();
    }

    public function testImpostosMaiorQueOSaldoMostraOErroENaoGrava(): void
    {
        $this->post(self::TELA, ['saldo' => '100,00', 'impostos' => '300,00']);

        $this->assertResponseOk();
        $this->assertSame(['Não pode passar do saldo.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertFalse($this->comecada());
        $this->assertSame(0, $this->saldo('vr'));
    }

    public function testValorInvalidoMostraOErroNoCampo(): void
    {
        $this->post(self::TELA, ['saldo' => 'abc', 'impostos' => '']);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor como 1.234,56.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertResponseContains('value="abc"');
        $this->assertFalse($this->comecada());
    }

    public function testDepoisDeComecarATelaVoltaAoInicio(): void
    {
        $this->post(self::TELA, ['saldo' => '0', 'impostos' => '0']);

        $this->get(self::TELA);
        $this->assertRedirect('/vr');
        $this->post(self::TELA, ['saldo' => '999,00', 'impostos' => '0']);
        $this->assertRedirect('/vr');
        $this->assertSame(0, $this->saldo('vr'));
    }

    public function testCorrigeOSaldoDepoisDeComecar(): void
    {
        $this->get(self::TELA . '/corrigir');
        $this->assertRedirect(self::TELA);
        $this->post(self::TELA, ['saldo' => '1.500,00', 'impostos' => '0']);

        $this->get(self::TELA . '/corrigir');
        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='saldo'][@value='1.500,00']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='impostos']"));
        $this->post(self::TELA . '/corrigir', ['saldo' => '1.50,00']);
        $this->assertResponseOk();
        $this->assertSame(150000, $this->saldo('vr'));

        $this->post(self::TELA . '/corrigir', ['saldo' => '150,00']);

        $this->assertRedirect('/vr/configuracoes');
        $this->assertSame(15000, $this->saldo('vr'));
        $this->assertTrue($this->comecada());
    }
}
