<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use App\Copia\CopiaDeSeguranca;
use App\Test\TestCase\Copia\PastaDeCopiasTrait;
use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Restaurar uma cópia, em Configurações > Dados, e o aviso da cópia diária no Início (HT-08),
 * nos dois perfis. Dados fictícios.
 */
class RestaurarCopiaControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;
    use PastaDeCopiasTrait;

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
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
        Configure::write('debug', true);
        $this->apagarDados();
        $this->fecharPastaDeCopias();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function gerar(): string
    {
        return (new CopiaDeSeguranca())->gerar(new DateTime('2027-05-10 03:00:00', 'America/Sao_Paulo'), 'diaria');
    }

    private function nomeDaConta(): string
    {
        return (string)$this->conexao->execute('SELECT nome FROM contas WHERE id = ?', [$this->ids['conta_inter']])->fetchColumn(0);
    }

    #[TestWith(['/pessoal'])]
    #[TestWith(['/vr'])]
    public function testEscolheConfereERestaura(string $perfil): void
    {
        $nome = basename($this->gerar());
        $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'banco', 'nome' => 'Conta nova']);
        $this->conexao->update('contas', ['nome' => 'Nome trocado'], ['id' => $this->ids['conta_inter']]);
        $endereco = "$perfil/configuracoes/restaurar/$nome";

        $this->get("$perfil/configuracoes");
        $this->assertResponseContains('href="' . $perfil . '/configuracoes/restaurar"');
        $this->get("$perfil/configuracoes/restaurar");
        $this->assertResponseContains('10 de maio de 2027, 03:00');
        $this->assertResponseContains('href="' . $endereco . '"');

        $this->get($endereco);
        $this->assertResponseOk();
        $this->assertResponseContains('Cópia de 10 de maio de 2027, 03:00.');
        $linha = $this->nos((string)$this->_response->getBody(), "//tr[contains(@class,'restaurar__muda')][th[starts-with(.,'Conta nova')]]")[0];
        $this->assertStringContainsString('Não existe', (string)$linha->textContent);
        $this->assertSame('Nome trocado', $this->nomeDaConta(), 'Conferir não muda nada.');

        $this->post($endereco);
        $this->assertRedirect($perfil);
        $this->assertSame('Conta inter', $this->nomeDaConta());
        $this->assertCount(2, $this->arquivosDeCopia());
        $this->get($perfil);
        $this->assertResponseOk();
    }

    public function testEnviaUmArquivoEVaiParaAConferencia(): void
    {
        $caminho = $this->gerar();
        $arquivo = TMP . 'envio-' . bin2hex(random_bytes(4));
        copy($caminho, $arquivo);
        unlink($caminho);

        $this->post('/pessoal/configuracoes/restaurar', ['arquivo' => new UploadedFile($arquivo, (int)filesize($arquivo), UPLOAD_ERR_OK, 'baixada.copia')]);
        @unlink($arquivo);

        $this->assertRedirect('/pessoal/configuracoes/restaurar/copia-2027-05-10-030000-enviada.copia');
        $this->assertSame(['copia-2027-05-10-030000-enviada.copia'], $this->arquivosDeCopia());
    }

    public function testRecusaOQueNaoECopiaESemArquivo(): void
    {
        $this->post('/pessoal/configuracoes/restaurar', ['arquivo' => new UploadedFile(ROOT . DS . 'composer.json', 10, UPLOAD_ERR_OK, 'x.copia')]);
        $this->assertRedirect('/pessoal/configuracoes/restaurar');
        $this->assertFlashMessage('Este arquivo não é uma cópia de segurança do sistema.');

        $this->post('/pessoal/configuracoes/restaurar', []);
        $this->assertFlashMessage('Escolha o arquivo da cópia.');
        $this->assertSame([], $this->arquivosDeCopia());
    }

    #[TestWith(['copia-2027-01-01-000000-diaria.copia'])]
    #[TestWith(['..%2F..%2Fcomposer.json'])]
    public function testSoAbreAsCopiasDaPasta(string $nome): void
    {
        $this->get('/pessoal/configuracoes/restaurar/' . $nome);

        $this->assertResponseCode(404);
    }

    #[TestWith(['/pessoal'])]
    #[TestWith(['/vr'])]
    public function testOInicioAvisaQuandoADiariaFalha(string $perfil): void
    {
        $this->get($perfil);
        $this->assertResponseNotContains('sem cópia de segurança em dia');

        (new CopiaDeSeguranca())->registrarFalha('Disco cheio.', DateTime::now());
        $this->get($perfil);

        $aviso = $this->nos((string)$this->_response->getBody(), "//*[@role='alert']");
        $this->assertCount(1, $aviso);
        $this->assertStringContainsString('A cópia de 14 de maio falhou. Disco cheio.', (string)$aviso[0]->textContent);
        $this->assertResponseContains('href="' . $perfil . '/configuracoes"');
    }
}
