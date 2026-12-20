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
        return (new AppView())->element('Financeiro.arte_cartao', ['banco' => $banco, 'marca' => $marca, 'tamanho' => $tamanho]);
    }

    public function testCorDoBancoETamanho(): void
    {
        $classes = fn(string $html): string => $this->nos($html, '//span[@aria-hidden="true"]')[0]->getAttribute('class');

        $this->assertSame('arte-cartao arte-cartao--inter arte-cartao--grande', $classes($this->arte('inter', 'Inter', 'grande')));
        $this->assertSame('arte-cartao arte-cartao--principal arte-cartao--pequena', $classes($this->arte(null, 'Outro')));
        $this->assertSame(['inter'], $this->textos($this->arte('inter', 'Inter'), "//*[@class='arte-cartao__marca']"));
    }

    public function testEscapaAMarcaERecusaTamanhoDesconhecido(): void
    {
        $this->assertStringNotContainsString('<b>', $this->arte(null, '<b>x</b>'));

        $this->expectException(InvalidArgumentException::class);
        $this->arte('inter', 'inter', 'media');
    }
}
