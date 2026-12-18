<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\Google;
use League\OAuth2\Client\Provider\GoogleUser;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Token\AccessTokenInterface;

/**
 * Ida e volta ao Google, com um Google falso. Dados fictícios.
 */
class EntradaGoogleTest extends TestCase
{
    use IntegrationTestTrait;

    private const STATE = 'estado-de-teste';

    private Connection $conexao;

    /**
     * O que o Google falso devolve como dono da conta. Null faz o Google falhar.
     *
     * @var array<string, mixed>|null
     */
    private ?array $contaGoogle = ['sub' => 'g-1', 'email' => 'pessoa@exemplo.invalido', 'email_verified' => true];

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        Configure::write('Google', ['clientId' => 'id-de-teste', 'clientSecret' => 'segredo-de-teste']);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $teste = $this;
        $this->mockService(Google::class, fn() => new class (['clientId' => 'id-de-teste'], $teste) extends Google {
            public function __construct(array $opcoes, private EntradaGoogleTest $teste)
            {
                parent::__construct($opcoes);
            }

            public function getAuthorizationUrl(array $options = []): string
            {
                $this->state = 'estado-de-teste';

                return 'https://accounts.google.com/o/oauth2/v2/auth?state=estado-de-teste';
            }

            public function getAccessToken($grant, array $options = []): AccessTokenInterface
            {
                if ($this->teste->contaGoogle() === null) {
                    throw new IdentityProviderException('falhou', 500, '');
                }

                return new AccessToken(['access_token' => 'token-de-teste']);
            }

            public function getResourceOwner(AccessToken $token): ResourceOwnerInterface
            {
                return new GoogleUser((array)$this->teste->contaGoogle());
            }
        });
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function contaGoogle(): ?array
    {
        return $this->contaGoogle;
    }

    private function voltarDoGoogle(string $state = self::STATE, string $voltar = '/'): void
    {
        $this->session(['Entrada' => ['state' => self::STATE, 'voltar' => $voltar]]);
        $this->get('/entrar/google/retorno?state=' . urlencode($state) . '&code=codigo-de-teste');
    }

    private function assertNaoFoiPossivelEntrar(): void
    {
        $this->assertResponseOk();
        $this->assertResponseContains('<p class="aviso-fixo__titulo">Não foi possível entrar</p>');
        $this->assertResponseContains('<span>Tente de novo</span>');
        $this->assertSession(null, 'Auth');
    }

    public function testBotaoGuardaOStateEVaiParaOGoogle(): void
    {
        $this->post('/entrar/google');

        $this->assertRedirectContains('https://accounts.google.com/');
        $this->assertSession(self::STATE, 'Entrada.state');
        $this->assertSession('/', 'Entrada.voltar');
    }

    public function testPrimeiraEntradaAbreOUltimoPerfil(): void
    {
        $this->voltarDoGoogle();

        $this->assertRedirect('/');
        $id = (int)$this->conexao->execute("SELECT id FROM users WHERE google_id = 'g-1'")->fetchColumn(0);
        $this->assertGreaterThan(0, $id);
        $this->assertSession($id, 'Auth.id');
    }

    public function testEntrarGravaOCookieDeSessaoAberta(): void
    {
        $this->voltarDoGoogle();

        $this->assertCookie('1', 'sessao_aberta');
        $cookie = $this->_response->getCookie('sessao_aberta');
        $this->assertTrue($cookie['httponly'] ?? false);
        $this->assertSame('Lax', $cookie['samesite'] ?? null);
        $this->assertGreaterThan(time() + 300 * 86400, $cookie['expires'] ?? 0);
    }

    public function testCookieDeSessaoAbertaSoESeguroEmHttps(): void
    {
        $this->voltarDoGoogle();
        $this->assertFalse($this->_response->getCookie('sessao_aberta')['secure'] ?? null);

        $this->configRequest(['environment' => ['HTTPS' => 'on']]);
        $this->voltarDoGoogle();
        $this->assertTrue($this->_response->getCookie('sessao_aberta')['secure'] ?? null);
    }

    public function testVoltaParaOLinkPedido(): void
    {
        $this->post('/entrar/google', ['redirect' => '/vr']);
        $this->assertSession('/vr', 'Entrada.voltar');

        $this->voltarDoGoogle(voltar: '/vr');

        $this->assertRedirect('/vr');
    }

    public function testLinkDeForaVaiParaOInicio(): void
    {
        $links = [
            'https://fora.invalido',
            '//fora.invalido',
            '/\\fora.invalido',
            "/\t/fora.invalido/://",
            "/\n/fora.invalido/://",
            "/\r/fora.invalido/://",
            "/\t\\fora.invalido/://",
            '/vr\\..\\//fora.invalido',
        ];
        foreach ($links as $link) {
            $this->post('/entrar/google', ['redirect' => $link]);

            $this->assertSession('/', 'Entrada.voltar');
        }
    }

    public function testRetornoNaoLevaParaForaComCaractereDeControle(): void
    {
        $this->voltarDoGoogle(voltar: "/\t/fora.invalido/://");

        $this->assertRedirect('/');
    }

    public function testRetornoSemStateNaoEntra(): void
    {
        $this->get('/entrar/google/retorno?state=' . self::STATE . '&code=codigo-de-teste');

        $this->assertNaoFoiPossivelEntrar();
    }

    public function testStateDiferenteNaoEntra(): void
    {
        $this->voltarDoGoogle('outro-estado');

        $this->assertNaoFoiPossivelEntrar();
    }

    public function testStateValeUmaVez(): void
    {
        $this->voltarDoGoogle();

        $this->assertSession(null, 'Entrada.state');
    }

    public function testContaRecusadaVoltaParaAEntrada(): void
    {
        $this->contaGoogle = ['sub' => 'g-9', 'email' => 'outra@exemplo.invalido', 'email_verified' => true];

        $this->voltarDoGoogle();

        $this->assertRedirect('/entrar');
        $this->assertSession('conta_recusada', 'Entrada.aviso');
        $this->assertSession(null, 'Auth');
    }

    public function testDepoisDeRecusarNadaAbre(): void
    {
        $this->contaGoogle = ['sub' => 'g-9', 'email' => 'outra@exemplo.invalido', 'email_verified' => true];
        $this->voltarDoGoogle();
        // Os próximos pedidos levam a sessão que a recusa deixou.
        $this->session((array)$this->_requestSession->read());

        foreach (['/pessoal', '/vr', '/'] as $rota) {
            $this->get($rota);

            $this->assertRedirectContains('/entrar', $rota);
        }
    }

    public function testFalhaDoGoogleMostraNaoFoiPossivelEntrar(): void
    {
        $this->contaGoogle = null;

        $this->voltarDoGoogle();

        $this->assertNaoFoiPossivelEntrar();
    }

    public function testFalhaDoGoogleFicaNoLogSemOCodigo(): void
    {
        $this->contaGoogle = null;
        Log::setConfig('entrada_teste', ['className' => ArrayLog::class, 'levels' => ['warning']]);

        try {
            $this->voltarDoGoogle();
            /** @var \Cake\Log\Engine\ArrayLog $log */
            $log = Log::engine('entrada_teste');
            $linhas = implode("\n", $log->read());
        } finally {
            Log::drop('entrada_teste');
        }

        $this->assertStringContainsString('Entrada com o Google falhou', $linhas);
        $this->assertStringContainsString('IdentityProviderException', $linhas);
        $this->assertStringNotContainsString('codigo-de-teste', $linhas);
    }

    public function testGoogleDevolveErroNaUrl(): void
    {
        $this->session(['Entrada' => ['state' => self::STATE, 'voltar' => '/']]);
        $this->get('/entrar/google/retorno?error=access_denied&state=' . self::STATE);

        $this->assertNaoFoiPossivelEntrar();
    }

    public function testSemChavesDoGoogleMostraErro(): void
    {
        Configure::write('Google', ['clientId' => '', 'clientSecret' => '']);

        $this->post('/entrar/google');

        $this->assertNaoFoiPossivelEntrar();
    }
}
