<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\Copia\CopiaDeSeguranca;
use App\Test\TestCase\Copia\PastaDeCopiasTrait;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Baixar cópia de segurança, em Configurações > Dados (HU-37), nos dois perfis. Dados fictícios.
 */
class BaixarCopiaTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;
    use PastaDeCopiasTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->abrirPastaDeCopias();
        $this->criarDados();
        foreach (['pessoal', 'vr'] as $perfil) {
            $this->conexao->update('perfis', ['abertura_passo' => 8, 'abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids["perfil_$perfil"]]);
        }
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        // Solta o arquivo da resposta: no Windows, aberto, ele não sai da pasta.
        $this->_response?->getBody()->close();
        $this->fecharPastaDeCopias();
        parent::tearDown();
    }

    #[TestWith(['/pessoal'])]
    #[TestWith(['/vr'])]
    public function testBaixaOArquivoEFicaComUmaCopiaNaPasta(string $perfil): void
    {
        $this->post($perfil . '/configuracoes/copia');

        $this->assertResponseOk();
        $arquivos = $this->arquivosDeCopia();
        $this->assertCount(1, $arquivos);
        $this->assertHeaderContains('Content-Disposition', 'attachment; filename="' . $arquivos[0] . '"');
        $this->assertHeader('Cache-Control', 'no-store');
        $dados = (new CopiaDeSeguranca())->ler($this->pastaDeCopias . DS . $arquivos[0]);
        $this->assertCount(2, $dados['tabelas']['perfis']['linhas']);
    }

    #[TestWith(['/pessoal'])]
    #[TestWith(['/vr'])]
    public function testALinhaDizQuandoFoiAUltima(string $perfil): void
    {
        $this->get($perfil . '/configuracoes');
        $this->assertResponseContains('Os dois perfis, num arquivo criptografado');

        (new CopiaDeSeguranca())->gerar(new DateTime('2027-05-10 23:30:00', 'America/Sao_Paulo'), 'baixada');
        $this->get($perfil . '/configuracoes');

        $formulario = $this->nos((string)$this->_response->getBody(), "//form[@action='$perfil/configuracoes/copia']//button[@type='submit']");
        $this->assertCount(1, $formulario);
        $this->assertStringContainsString('Última em 10 de maio', (string)$formulario[0]->textContent);
    }

    public function testSemChaveDizOQueFaltaENaoGera(): void
    {
        Configure::write('Copia.chave', '');
        $this->get('/pessoal/configuracoes');
        $this->assertResponseContains('Falta a chave: preencha COPIA_CHAVE no .env');
        $this->assertResponseNotContains('/configuracoes/copia');

        $this->post('/pessoal/configuracoes/copia');
        $this->assertRedirect('/pessoal/configuracoes');
        $this->assertSame([], $this->arquivosDeCopia());
    }

    public function testSoPorPostEComASessaoAberta(): void
    {
        $this->get('/pessoal/configuracoes/copia');
        $this->assertResponseCode(404);

        $this->session(['Auth' => null]);
        $this->post('/pessoal/configuracoes/copia');
        $this->assertRedirectContains('/entrar');
        $this->assertSame([], $this->arquivosDeCopia());
    }
}
