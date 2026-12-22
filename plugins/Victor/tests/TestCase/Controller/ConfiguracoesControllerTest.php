<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Configurações em /pessoal (HU-05): os quatro blocos, com a Segurança funcionando. Dados fictícios.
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

    public function testAbreComOsBlocosEAsContasDoMesPrimeiro(): void
    {
        $this->get('/pessoal/configuracoes');

        $this->assertResponseOk();
        $this->assertSame(['Configurações'], $this->textos($this->pagina(), '//h1'));
        // As contas do mês (HU-31) só existem no Pessoal; o VR continua com os quatro blocos.
        $this->assertSame(
            ['Contas do mês', 'Preferências', 'Pessoas', 'Dados', 'Segurança'],
            $this->textos($this->pagina(), "//section[contains(@class,'secao')]/h2"),
        );
    }

    public function testItemAcesoNoMenu(): void
    {
        $this->get('/pessoal/configuracoes');

        $this->assertSame(['Configurações'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        // No celular, Configurações fica no Menu: a aba Menu acende.
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }

    public function testFormulariosLevamOToken(): void
    {
        $this->get('/pessoal/configuracoes');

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
        $this->get('/pessoal/configuracoes');

        $this->assertResponseNotContains('Pessoa de teste');
        $this->assertResponseNotContains('pessoa@exemplo.invalido');
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);

        $this->get('/pessoal/configuracoes');

        $this->assertRedirectContains('/entrar');
    }
}
