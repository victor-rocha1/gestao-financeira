<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Abertura (HU-14): os 7 passos, com o 1 e o 2 funcionando no MVP 1. Dados fictícios.
 */
class AberturaControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ABERTURA = '/pessoal/abertura';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2026-12-20 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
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

    private function passo(): int
    {
        return (int)$this->conexao->execute('SELECT abertura_passo FROM perfis WHERE id = ?', [$this->ids['perfil_pessoal']])->fetchColumn(0);
    }

    public function testInicioLevaParaAAbertura(): void
    {
        $this->get('/pessoal');

        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::ABERTURA . "']"));
    }

    public function testMostraOsSetePassos(): void
    {
        $this->get(self::ABERTURA);

        $this->assertResponseOk();
        $this->assertSame(
            ['Contas e saldos', 'Reservas e terceiros', 'Cartões', 'Parcelas em andamento', 'Investimentos', 'Contas fixas', 'Conferir e começar'],
            $this->textos($this->pagina(), "//*[contains(@class,'passos')]//*[contains(@class,'passos__titulo')]"),
        );
        $this->assertSame(
            ['A preencher', 'A preencher', 'Chega no MVP 2', 'Chega no MVP 2', 'Chega no MVP 2', 'Chega no MVP 2', 'Depois'],
            $this->textos($this->pagina(), "//*[contains(@class,'passos')]//*[contains(@class,'passos__descricao')]"),
        );
        // Só o 1 e o 2 abrem.
        $this->assertCount(2, $this->nos($this->pagina(), "//*[contains(@class,'passos')]//a"));
        $this->assertSame(['Passo 1 de 7: contas e saldos'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        // Um campo por banco e carteira.
        $this->assertCount(3, $this->nos($this->pagina(), "//input[starts-with(@name,'saldos[')]"));
    }

    public function testSalvarOsSaldosSomaOPatrimonioEVaiParaOPasso2(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [
            $this->ids['conta_inter'] => '5.000,00',
            $this->ids['conta_bradesco'] => '',
            $this->ids['conta_carteira'] => '100,00',
        ]]);

        $this->assertRedirect(self::ABERTURA . '/2');
        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertSame(10000, $this->saldo('carteira'));
        $this->assertSame(-510000, $this->saldo('patrimonio'));

        $this->get(self::ABERTURA . '/2');
        $this->assertSame(['R$ 5.100,00'], $this->textos($this->pagina(), "//*[contains(@class,'abertura__patrimonio')]"));
        // O valor guardado volta no passo 1.
        $this->get(self::ABERTURA . '/1');
        $this->assertSame('5.000,00', $this->nos($this->pagina(), "//input[@name='saldos[{$this->ids['conta_inter']}]']")[0]->getAttribute('value'));
    }

    public function testContinuarDepoisGuardaEVoltaAoInicio(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00'], 'depois' => '1']);

        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Abertura guardada. Continue quando quiser.');
        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertSame(2, $this->passo());
        // Voltar à Abertura abre no passo onde parou.
        $this->get(self::ABERTURA);
        $this->assertSame(['Passo 2 de 7: reservas e terceiros'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
    }

    public function testValorInvalidoMostraOErroENaoGrava(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => 'abc', $this->ids['conta_carteira'] => '100,00']]);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor como 1.234,56.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(0, $this->saldo('carteira'));
        $this->assertSame(1, $this->passo());
    }

    public function testDinheiroDaPessoaNoPasso2(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00']]);

        $this->get(self::ABERTURA . '/2');
        $campo = "terceiros[{$this->ids['conta_mae']}][{$this->ids['conta_inter']}]";
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='$campo']"));

        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [$this->ids['conta_inter'] => '300,00']]]);

        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Passos 1 e 2 prontos. Os outros chegam no MVP 2.');
        $this->assertSame(-30000, $this->saldo('mae'));
        $this->assertSame(-470000, $this->saldo('patrimonio'));
        $this->assertSame(3, $this->passo());
    }

    public function testGuardadoMaiorQueOSaldoERecusado(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '100,00']]);

        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [$this->ids['conta_inter'] => '300,00']]]);

        $this->assertResponseOk();
        $this->assertFlashMessage('O que é de Conta mae em Conta inter passa do saldo dela em 31/12/2026.');
        $this->assertSame(0, $this->saldo('mae'));
    }

    public function testPassoQueNaoFuncionaDa404(): void
    {
        $this->get(self::ABERTURA . '/3');

        $this->assertResponseCode(404);
    }
}
