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
 * Categorias da empresa (HU-33 F8; Figma: Co-vr-categorias): a tela do Pessoal com as
 * categorias da empresa. Dados fictícios.
 */
class CategoriasControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $vr = $this->ids['perfil_vr'];
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $vr]);
        $this->ids['categoria_contabilidade'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Contabilidade']);
        $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Contador', 'categoria_pai_id' => $this->ids['categoria_contabilidade']]);
        $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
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

    public function testListaAsCategoriasDaEmpresaSemAsDoPessoal(): void
    {
        $this->get('/vr/categorias');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertSame(['Categorias da ' . Configure::read('identidade.empresa.nome')], $this->textos($html, '//h1'));
        $this->assertSame(['Contabilidade', 'Projetos'], $this->textos($html, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Contador'], $this->textos($html, "//*[contains(@class,'linha__descricao')]"));
        $this->assertStringNotContainsString('Categoria refeicao', $html);
        $this->assertSame([], $this->nos($html, "//main//a[contains(@href,'/pessoal/categorias/')]"));
        $this->assertStringNotContainsString('Sem limite', $html);
        $this->assertNotSame([], $this->nos($html, "//a[@href='/vr/categorias/{$this->ids['categoria_contabilidade']}']"));
    }

    public function testRenomeiaPelaPagina(): void
    {
        $endereco = '/vr/categorias/' . $this->ids['categoria_contabilidade'];
        $this->get($endereco);
        $this->assertResponseOk();

        $this->post($endereco, ['nome' => 'Contabilidade e contador']);

        $this->assertRedirect('/vr/categorias');
        $this->assertSame('Contabilidade e contador', $this->conexao->execute(
            'SELECT nome FROM categorias WHERE id = ?',
            [$this->ids['categoria_contabilidade']],
        )->fetchColumn(0));
    }

    public function testCriaSubcategoria(): void
    {
        $this->post('/vr/categorias/' . $this->ids['categoria_contabilidade'] . '/subcategorias', ['nome' => 'Certificado']);

        $this->assertRedirect('/vr/categorias/' . $this->ids['categoria_contabilidade']);
        $this->assertSame(1, (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM categorias WHERE nome = 'Certificado' AND perfil_id = ?",
            [$this->ids['perfil_vr']],
        )->fetchColumn(0));
    }

    public function testCategoriaDoPessoalNaoAbreNaEmpresa(): void
    {
        $this->get('/vr/categorias/' . $this->ids['categoria_refeicao']);

        $this->assertResponseCode(404);
    }

    public function testNomeVazioMostraOErro(): void
    {
        $this->post('/vr/categorias/' . $this->ids['categoria_contabilidade'], ['nome' => '']);

        $this->assertResponseOk();
        $this->assertSame('Contabilidade', $this->conexao->execute(
            'SELECT nome FROM categorias WHERE id = ?',
            [$this->ids['categoria_contabilidade']],
        )->fetchColumn(0));
    }
}
