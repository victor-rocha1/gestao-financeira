<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Middleware;

use Authentication\Authenticator\UnauthenticatedException;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;
use Financeiro\Model\PerfilAberto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

/**
 * O perfil do endereço só abre para o usuário que o tem, e fica aberto só durante a tela.
 * Dois usuários fictícios, cada um com um perfil. Tudo numa transação desfeita.
 */
class PerfilDoEnderecoMiddlewareTest extends TestCase
{
    private Connection $conexao;

    private int $usuario;

    private int $outroUsuario;

    private int $perfil;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();

        $this->usuario = $this->gravar('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $this->outroUsuario = $this->gravar('users', ['name' => 'Outra pessoa', 'email' => 'outra@exemplo.invalido']);
        $this->perfil = $this->gravar('perfis', ['user_id' => $this->usuario, 'codigo' => 'pessoal', 'livre_ate' => 'quinto_dia_util']);
        $this->gravar('perfis', ['user_id' => $this->outroUsuario, 'codigo' => 'vr', 'livre_ate' => 'fim_do_mes']);
    }

    protected function tearDown(): void
    {
        PerfilAberto::limpar();
        $this->conexao->rollback();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function gravar(string $tabela, array $dados): int
    {
        $this->conexao->insert($tabela, $dados);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    private function requisicao(?string $codigo, ?int $usuario): ServerRequest
    {
        $requisicao = new ServerRequest(['url' => '/qualquer']);
        if ($codigo !== null) {
            $requisicao = $requisicao->withParam('perfil', $codigo);
        }
        if ($usuario !== null) {
            $requisicao = $requisicao->withAttribute('identity', new class ($usuario) {
                public function __construct(private int $id)
                {
                }

                public function getIdentifier(): int
                {
                    return $this->id;
                }
            });
        }

        return $requisicao;
    }

    /**
     * Tela falsa que anota o perfil aberto enquanto roda.
     */
    private function tela(?callable $durante = null): RequestHandlerInterface
    {
        return new class ($durante) implements RequestHandlerInterface {
            public ?int $perfilAberto = null;

            public mixed $atributo = null;

            /**
             * @param callable|null $durante
             */
            public function __construct(private $durante)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->perfilAberto = PerfilAberto::id();
                $this->atributo = $request->getAttribute('perfil');
                if ($this->durante !== null) {
                    ($this->durante)();
                }

                return new Response();
            }
        };
    }

    private function middleware(): PerfilDoEnderecoMiddleware
    {
        return new PerfilDoEnderecoMiddleware();
    }

    public function testRotaSemPerfilPassaDireto(): void
    {
        $tela = new class implements RequestHandlerInterface {
            public bool $abriu = false;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->abriu = PerfilAberto::definido() === false;

                return new Response();
            }
        };

        $this->middleware()->process($this->requisicao(null, null), $tela);

        $this->assertTrue($tela->abriu);
    }

    public function testSemUsuarioPedeLogin(): void
    {
        $this->expectException(UnauthenticatedException::class);

        $this->middleware()->process($this->requisicao('pessoal', null), $this->tela());
    }

    public function testPerfilDeOutroUsuarioNaoExiste(): void
    {
        $this->expectException(NotFoundException::class);

        $this->middleware()->process($this->requisicao('vr', $this->usuario), $this->tela());
    }

    public function testDefineOPerfilDuranteATela(): void
    {
        $tela = $this->tela();

        $this->middleware()->process($this->requisicao('pessoal', $this->usuario), $tela);

        $this->assertSame($this->perfil, $tela->perfilAberto);
        $this->assertSame('pessoal', $tela->atributo->codigo);
    }

    public function testLimpaOPerfilAoTerminar(): void
    {
        $this->middleware()->process($this->requisicao('pessoal', $this->usuario), $this->tela());

        $this->assertFalse(PerfilAberto::definido());
    }

    public function testLimpaOPerfilMesmoComErro(): void
    {
        $tela = $this->tela(function (): void {
            throw new RuntimeException('falha na tela');
        });

        try {
            $this->middleware()->process($this->requisicao('pessoal', $this->usuario), $tela);
            $this->fail('A falha da tela devia chegar até aqui.');
        } catch (RuntimeException) {
        }

        $this->assertFalse(PerfilAberto::definido());
    }

    public function testLembraOUltimoPerfil(): void
    {
        /** @var \Cake\Http\Response $resposta */
        $resposta = $this->middleware()->process($this->requisicao('pessoal', $this->usuario), $this->tela());
        $cookie = $resposta->getCookieCollection()->get('ultimo_perfil');

        $this->assertSame('pessoal', $cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('Lax', $cookie->getSameSite()?->value);
        $this->assertSame('/', $cookie->getPath());
        $this->assertGreaterThan(time() + 300 * 86400, $cookie->getExpiresTimestamp());
    }
}
