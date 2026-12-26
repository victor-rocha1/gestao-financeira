<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use InvalidArgumentException;

/**
 * Arte do cartão (HU-17): a cor vem do banco pela classe, o nome é escapado e a arte é
 * decorativa (escondida do leitor de tela).
 */
class ArteCartaoTest extends TestCase
{
    use LerHtmlTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
    }

    private function arte(?string $banco, string $marca = 'inter', string $tamanho = 'pequena'): string
    {
        return (new AppView())->element('Financeiro.cartoes/arte_cartao', ['banco' => $banco, 'marca' => $marca, 'tamanho' => $tamanho]);
    }

    public function testCorDoBancoETamanho(): void
    {
        $classes = fn(string $html): string => $this->nos($html, '//span[@aria-hidden="true"]')[0]->getAttribute('class');

        $this->assertSame('arte-cartao arte-cartao--inter arte-cartao--grande', $classes($this->arte('inter', 'Inter', 'grande')));
        $this->assertSame('arte-cartao arte-cartao--neutro arte-cartao--pequena', $classes($this->arte(null, 'Outro')));
        $this->assertSame(['outro'], $this->textos($this->arte(null, 'Outro'), "//*[@class='arte-cartao__marca']"));
    }

    /**
     * O banco com imagem mostra o cartão de verdade, sem desenho por cima. Outro banco fica com a
     * arte desenhada, sem bandeira, em vez de uma errada.
     */
    public function testImagemDoCartaoDoBanco(): void
    {
        foreach (['inter', 'bradesco'] as $banco) {
            $html = $this->arte($banco, $banco);
            $imagens = $this->nos($html, '//img');

            $this->assertCount(1, $imagens, $banco);
            $this->assertSame("/img/cartoes/$banco.webp", $imagens[0]->getAttribute('src'));
            $this->assertSame('', $imagens[0]->getAttribute('alt'));
            $this->assertFileExists(WWW_ROOT . "img/cartoes/$banco.webp");
            $this->assertCount(0, $this->nos($html, "//*[@class='arte-cartao__chip']"), $banco);
        }
        $this->assertCount(0, $this->nos($this->arte(null, 'Outro'), '//img'));
    }

    public function testEscapaAMarcaERecusaTamanhoDesconhecido(): void
    {
        $this->assertStringNotContainsString('<b>', $this->arte(null, '<b>x</b>'));

        $this->expectException(InvalidArgumentException::class);
        $this->arte('inter', 'inter', 'media');
    }
}
