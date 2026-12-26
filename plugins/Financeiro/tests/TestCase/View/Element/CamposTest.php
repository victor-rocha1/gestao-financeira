<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View\Element;

use App\View\AppView;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Os campos de data e de descrição, os mesmos em todos os formulários de dinheiro.
 */
class CamposTest extends TestCase
{
    use LerHtmlTrait;

    private AppView $tela;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadPlugins(['Financeiro']);
        $this->tela = new AppView();
        $this->tela->Form->create(null);
    }

    public function testDataVaiDoComecoDoSistemaAteHoje(): void
    {
        $html = $this->tela->element('Financeiro.campos/campo_data', ['hoje' => new Date('2027-03-31')]);
        $campo = $this->nos($html, "//input[@type='date'][@name='data']")[0];

        $this->assertSame('2027-01-01', $campo->getAttribute('min'));
        $this->assertSame('2027-03-31', $campo->getAttribute('max'));
        $this->assertSame(['Data'], $this->textos($html, '//label'));
        $this->assertSame(['Aplicado em'], $this->textos($this->tela->element('Financeiro.campos/campo_data', ['hoje' => new Date('2027-03-31'), 'rotulo' => 'Aplicado em']), '//label'));
    }

    public function testDescricaoAceitaRotuloEExemploENaoHerdaDaTela(): void
    {
        $this->tela->set(['rotulo' => 'Da tela', 'exemplo' => 'Da tela']);
        $html = $this->tela->element('Financeiro.campos/campo_descricao');
        $campo = $this->nos($html, "//input[@name='descricao']")[0];

        $this->assertSame(['Descrição (opcional)'], $this->textos($html, '//label'));
        $this->assertSame('160', $campo->getAttribute('maxlength'));
        $this->assertFalse($campo->hasAttribute('placeholder'));

        $html = $this->tela->element('Financeiro.campos/campo_descricao', ['rotulo' => 'Motivo', 'exemplo' => 'Algo']);
        $this->assertSame(['Motivo'], $this->textos($html, '//label'));
        $this->assertSame('Algo', $this->nos($html, "//input[@name='descricao']")[0]->getAttribute('placeholder'));
    }
}
