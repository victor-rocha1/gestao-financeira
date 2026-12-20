<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\Controller\Controller;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Avisos pelo Flash do CakePHP: $this->Flash->sucesso(), erro(), atencao() e info().
 */
class AvisoTest extends TestCase
{
    /**
     * Renderiza um aviso como o layout faz: mensagem na sessão e FlashHelper.
     *
     * @param array<string, mixed> $params
     */
    private function aviso(string $tipo, string $mensagem = 'Lanches salvo', array $params = []): string
    {
        $request = (new ServerRequest())->withAttribute('csrfToken', 'token-de-exemplo');
        $request->getSession()->write('Flash.flash', [[
            'message' => $mensagem,
            'key' => 'flash',
            'element' => "flash/$tipo",
            'params' => $params,
        ]]);

        return (string)(new AppView($request))->Flash->render();
    }

    public function testSucessoSomeEm5Segundos(): void
    {
        $html = $this->aviso('sucesso');

        $this->assertStringContainsString('aviso--sucesso', $html);
        $this->assertStringContainsString('data-duracao="5000"', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('ph-check-circle', $html);
        $this->assertStringContainsString('Lanches salvo', $html);
    }

    public function testInfoSomeEm5Segundos(): void
    {
        $html = $this->aviso('info');

        $this->assertStringContainsString('aviso--info', $html);
        $this->assertStringContainsString('data-duracao="5000"', $html);
        $this->assertStringContainsString('ph-info', $html);
    }

    public function testAtencaoSomeEm8Segundos(): void
    {
        $html = $this->aviso('atencao');

        $this->assertStringContainsString('aviso--atencao', $html);
        $this->assertStringContainsString('data-duracao="8000"', $html);
        $this->assertStringContainsString('ph-warning', $html);
    }

    public function testErroSoSomeAoFechar(): void
    {
        $html = $this->aviso('erro');

        $this->assertStringContainsString('aviso--erro', $html);
        $this->assertStringContainsString('data-duracao="0"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('ph-x-circle', $html);
    }

    public function testComDesfazer(): void
    {
        $html = $this->aviso('sucesso', 'Lanches salvo', ['desfazer' => '/desfazer/1']);

        // Desfazer muda dados: vai por POST, com o token do formulário (nunca por link).
        $this->assertMatchesRegularExpression('#<form [^>]*method="post"[^>]*action="/desfazer/1"#', $html);
        $this->assertMatchesRegularExpression('#<button [^>]*type="submit"[^>]*class="aviso__desfazer"[^>]*>\s*Desfazer\s*</button>#', $html);
        $this->assertStringContainsString('name="_csrfToken"', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('data-duracao="8000"', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tipos(): array
    {
        return ['sucesso' => ['sucesso'], 'erro' => ['erro'], 'atencao' => ['atencao'], 'info' => ['info']];
    }

    #[DataProvider('tipos')]
    public function testTodoAvisoPodeSerFechado(string $tipo): void
    {
        $this->assertStringContainsString('aria-label="Fechar aviso"', $this->aviso($tipo));
    }

    public function testEscapaAMensagem(): void
    {
        $html = $this->aviso('erro', '<script>x</script>');

        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    #[DataProvider('tipos')]
    public function testApareceSemJavascript(string $tipo): void
    {
        $html = $this->aviso($tipo);

        $this->assertStringNotContainsString('x-cloak', $html);
        $this->assertDoesNotMatchRegularExpression('/\shidden[\s>=]/', $html);
    }

    #[DataProvider('tipos')]
    public function testOComponenteUsaOsElementosDoAviso(string $tipo): void
    {
        $controller = new Controller(new ServerRequest());
        $controller->loadComponent('Flash');

        $controller->Flash->{$tipo}('x');

        $this->assertSame("flash/$tipo", $controller->getRequest()->getSession()->read('Flash.flash.0.element'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function enderecosPerigosos(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'maiúsculas' => ['JavaScript:alert(1)'],
            'outro site' => ['//exemplo.invalido/x'],
            'endereço completo' => ['https://exemplo.invalido/x'],
            'barra invertida' => ['/\\exemplo.invalido'],
        ];
    }

    /**
     * Desfazer só aceita endereço do próprio sistema (rota ou caminho com /).
     */
    #[DataProvider('enderecosPerigosos')]
    public function testDesfazerRecusaEnderecoDeFora(string $endereco): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->aviso('sucesso', 'Excluída', ['desfazer' => $endereco]);
    }
}
