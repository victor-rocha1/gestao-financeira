<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Botão com as variações do Figma (Componentes).
 */
class BotaoTest extends TestCase
{
    /**
     * @param array<string, mixed> $dados
     */
    private function botao(array $dados): string
    {
        return (new AppView())->element('botao', $dados + ['texto' => 'Salvar']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function variacoes(): array
    {
        $lista = ['principal', 'secundario', 'perigo', 'discreto', 'pequeno'];

        return array_combine($lista, array_map(fn(string $v): array => [$v], $lista));
    }

    #[DataProvider('variacoes')]
    public function testCadaVariacaoTemSuaClasse(string $variacao): void
    {
        $this->assertStringContainsString("botao botao--$variacao", $this->botao(['variacao' => $variacao]));
    }

    public function testPadraoEPrincipalEButton(): void
    {
        $html = $this->botao([]);

        $this->assertStringContainsString('botao--principal', $html);
        $this->assertStringContainsString('type="button"', $html);
        $this->assertStringContainsString('Salvar', $html);
    }

    public function testEnviaFormulario(): void
    {
        $this->assertStringContainsString('type="submit"', $this->botao(['tipo' => 'submit']));
    }

    public function testComUrlViraLink(): void
    {
        $html = $this->botao(['url' => '/x']);

        $this->assertStringStartsWith('<a', trim($html));
        $this->assertStringContainsString('href="/x"', $html);
        $this->assertStringNotContainsString('type=', $html);
    }

    public function testComIcone(): void
    {
        $html = $this->botao(['icone' => 'plus']);

        $this->assertLessThan(strpos($html, 'Salvar'), strpos($html, 'ph-plus'));
    }

    public function testDesativado(): void
    {
        $this->assertMatchesRegularExpression('/<button[^>]*\sdisabled/', $this->botao(['desativado' => true]));
    }

    public function testCarregando(): void
    {
        $html = $this->botao(['carregando' => true]);

        $this->assertMatchesRegularExpression('/<button[^>]*\sdisabled/', $html);
        $this->assertStringContainsString('aria-busy="true"', $html);
        $this->assertStringContainsString('ph-circle-notch', $html);
    }

    public function testEscapaOTexto(): void
    {
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $this->botao(['texto' => '<b>x</b>']));
    }

    public function testRecusaVariacaoDesconhecida(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->botao(['variacao' => 'gigante']);
    }

    public function testAceitaAtributosExtrasEscapados(): void
    {
        $html = $this->botao(['atributos' => ['x-data' => 'modal', 'data-modal' => 'a"b']]);

        $this->assertStringContainsString('x-data="modal"', $html);
        $this->assertStringContainsString('data-modal="a&quot;b"', $html);
    }

    public function testAtributosNaoTrocamAClasseNemOTipo(): void
    {
        $html = $this->botao(['atributos' => ['class' => 'outra', 'type' => 'submit']]);

        $this->assertStringContainsString('class="botao botao--principal"', $html);
        $this->assertStringContainsString('type="button"', $html);
        $this->assertStringNotContainsString('outra', $html);
    }

    public function testComImagemAntesDoTexto(): void
    {
        $html = $this->botao(['variacao' => 'secundario', 'imagem' => 'img/google.svg', 'texto' => 'Entrar com o Google']);

        $this->assertMatchesRegularExpression('#<img src="/img/google\.svg" alt="" width="20" height="20"[^>]*><span>Entrar com o Google</span>#', $html);
    }
}
