<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Apoio\LinkDeEntrada;
use App\Middleware\VersaoDaSessaoMiddleware;
use App\Model\Entity\Usuario;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Entrar pelo link de emergência (HU-06). Abrir o link só mostra a entrada com o botão
 * "Entrar"; quem entra é o POST, com o token do CSRF. Assim a prévia de link de um app de
 * mensagens não gasta o link nem ganha a sessão. Link usado, vencido ou alterado volta para a
 * entrada sem dizer o motivo. Dados fictícios.
 */
class EntradaLinkTest extends TestCase
{
    use IntegrationTestTrait;

    private Connection $conexao;

    private int $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $this->usuario = (int)$this->conexao->getDriver()->lastInsertId();
        DateTime::setTestNow(new DateTime('2027-01-10 08:00:00', 'America/Sao_Paulo'));
        $this->enableCsrfToken();
        Log::drop('teste');
        Log::setConfig('teste', ['className' => ArrayLog::class, 'levels' => ['warning']]);
    }

    protected function tearDown(): void
    {
        Log::drop('teste');
        DateTime::setTestNow(null);
        $this->conexao->rollback();
        parent::tearDown();
    }

    private function versao(): int
    {
        return (int)$this->conexao->execute('SELECT versao_sessao FROM users WHERE id = ?', [$this->usuario])->fetchColumn(0);
    }

    private function link(): string
    {
        $usuario = new Usuario(['id' => $this->usuario, 'versao_sessao' => $this->versao()], ['markClean' => true]);

        return LinkDeEntrada::endereco($usuario, DateTime::now());
    }

    private function assertVoltouParaAEntradaSemMotivo(): void
    {
        $this->assertRedirect('/entrar');
        $this->assertSession(null, 'Auth');
        $this->assertSession(null, 'Entrada.aviso');
    }

    /**
     * @return array<string, mixed>
     */
    private function campos(string $link): array
    {
        parse_str((string)parse_url($link, PHP_URL_QUERY), $campos);

        return $campos;
    }

    private function usar(string $link): void
    {
        $this->post('/entrar/link', $this->campos($link));
    }

    public function testAbrirOLinkSoPedeConfirmacao(): void
    {
        $link = $this->link();

        $this->get($link);

        $this->assertResponseOk();
        $this->assertResponseContains('action="/entrar/link"');
        foreach ($this->campos($link) as $nome => $valor) {
            $this->assertResponseContains('name="' . $nome . '" value="' . $valor . '"');
        }
        $this->assertResponseContains('<span>Entrar</span>');
        $this->assertResponseNotContains('Entrar com o Google');
        $this->assertSession(null, 'Auth');
        $this->assertSame(1, $this->versao());
    }

    /**
     * Prévia de link costuma pedir HEAD antes do GET: responde sem erro (erro gravaria o
     * endereço, com a assinatura, no log) e sem gastar o link.
     */
    public function testHeadNaoGastaOLink(): void
    {
        $this->head($this->link());

        $this->assertResponseOk();
        $this->assertSame(1, $this->versao());
    }

    public function testConfirmarEntraEAbreOUltimoPerfil(): void
    {
        $this->usar($this->link());

        $this->assertRedirect('/');
        $this->assertSession($this->usuario, 'Auth.id');
        $this->assertSession(2, 'Auth.versao_sessao');
        $this->assertCookie('1', VersaoDaSessaoMiddleware::COOKIE);
    }

    /**
     * Entrada de emergência fica no log, sem a assinatura: uso indevido não passa em branco.
     */
    public function testEntradaFicaNoLogSemAAssinatura(): void
    {
        $link = $this->link();

        $this->usar($link);

        /** @var \Cake\Log\Engine\ArrayLog $log */
        $log = Log::engine('teste');
        $linhas = implode("\n", $log->read());
        $this->assertStringContainsString('link de emergência', $linhas);
        $this->assertStringNotContainsString((string)$this->campos($link)['assinatura'], $linhas);
    }

    public function testConfirmarSemOTokenDoCsrfNaoEntra(): void
    {
        $link = $this->link();
        $this->_csrfToken = false;

        $this->usar($link);

        $this->assertResponseCode(403);
        $this->assertSession(null, 'Auth');
        $this->assertSame(1, $this->versao());
    }

    /**
     * Uso único: entrar sobe a versão da sessão. Isso também encerra as sessões abertas nos
     * outros aparelhos, o que numa emergência é o que se quer.
     */
    public function testLinkUsadoNaoValeDeNovo(): void
    {
        $link = $this->link();
        $this->usar($link);
        $this->assertSame(2, $this->versao());

        $this->session(['Auth' => null]);
        $this->get($link);
        $this->assertVoltouParaAEntradaSemMotivo();
        $this->usar($link);
        $this->assertVoltouParaAEntradaSemMotivo();
        $this->assertSame(2, $this->versao());
    }

    public function testLinkVencidoNaoVale(): void
    {
        $link = $this->link();
        DateTime::setTestNow(DateTime::now()->addMinutes(10));

        $this->get($link);
        $this->assertVoltouParaAEntradaSemMotivo();
        $this->usar($link);
        $this->assertVoltouParaAEntradaSemMotivo();
        $this->assertSame(1, $this->versao());
    }

    public function testLinkAlteradoNaoVale(): void
    {
        $partes = $this->campos($this->link());
        $alterados = [
            [],
            ['expira' => (int)$partes['expira'] + 3600] + $partes,
            ['assinatura' => strrev((string)$partes['assinatura'])] + $partes,
            ['usuario' => $this->usuario + 1] + $partes,
            ['usuario' => 'x'] + $partes,
            ['assinatura' => ['a']] + $partes,
        ];
        foreach ($alterados as $campos) {
            $this->get('/entrar/link?' . http_build_query($campos));
            $this->assertVoltouParaAEntradaSemMotivo();
            $this->post('/entrar/link', $campos);
            $this->assertVoltouParaAEntradaSemMotivo();
        }
        $this->assertSame(1, $this->versao());
    }
}
