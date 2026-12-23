<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Configurações em /vr (HU-05): os quatro blocos, com a Segurança funcionando. Dados fictícios.
 */
class ConfiguracoesControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use LerHtmlTrait;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $usuario = (int)$conexao->getDriver()->lastInsertId();
        $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
        $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'vr', 'abertura_concluida_em' => '2026-12-31 12:00:00']);
        $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->rollback();
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    public function testAbreComOsQuatroBlocos(): void
    {
        $this->get('/vr/configuracoes');

        $this->assertResponseOk();
        $this->assertSame(['Configurações'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(
            ['Preferências', 'Pessoas', 'Dados', 'Segurança'],
            $this->textos($this->pagina(), "//section[contains(@class,'secao')]/h2"),
        );
    }

    public function testDadosPessoasESemPrazoDoLivre(): void
    {
        $this->get('/vr/configuracoes');

        $dados = "//section[.//h2[.='Dados']]";
        $this->assertContains('Saldo inicial de janeiro de 2027', $this->textos($this->pagina(), $dados . "//*[contains(@class,'linha__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), $dados . "//a[@href='/vr/categorias']"));
        $this->assertStringContainsString('Ninguém guarda dinheiro nas suas contas.', $this->pagina());
        // Na empresa, o livre vai sempre até o fim do mês (Arquitetura).
        $this->assertCount(0, $this->nos($this->pagina(), "//select[@name='livre_ate']"));
        $this->assertCount(4, $this->nos($this->pagina(), "//form[@action='/vr/configuracoes/preferencias']"));
    }

    public function testItemAcesoNoMenu(): void
    {
        $this->get('/vr/configuracoes');

        $this->assertSame(['Configurações'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        // No celular, Configurações fica no Menu: a aba Menu acende.
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testFormulariosLevamOToken(): void
    {
        $this->get('/vr/configuracoes');

        foreach (['/sair', '/sair-de-todos'] as $endereco) {
            $this->assertCount(
                1,
                $this->nos($this->pagina(), "//form[@method='post'][@action='$endereco']//input[@name='_csrfToken'][@value!='']"),
                $endereco,
            );
        }
    }

    public function testNaoMostraNomeNemEmail(): void
    {
        $this->get('/vr/configuracoes');

        $this->assertResponseNotContains('Pessoa de teste');
        $this->assertResponseNotContains('pessoa@exemplo.invalido');
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);

        $this->get('/vr/configuracoes');

        $this->assertRedirectContains('/entrar');
    }
}
