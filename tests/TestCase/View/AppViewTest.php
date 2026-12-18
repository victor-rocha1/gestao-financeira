<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\View\AppView;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Cake\View\Exception\MissingElementException;

/**
 * O AppView lê as telas em .ctp e ainda acha as páginas do próprio CakePHP, que são .php.
 */
class AppViewTest extends TestCase
{
    use IntegrationTestTrait;

    public function testLeElementoEmCtp(): void
    {
        $this->assertTrue((new AppView())->elementExists('botao'));
    }

    public function testAchaElementoDoCakephpEmPhp(): void
    {
        $this->assertTrue((new AppView())->elementExists('auto_table_warning'));
    }

    public function testElementoQueNaoExisteContinuaComErro(): void
    {
        $this->expectException(MissingElementException::class);

        (new AppView())->element('nao_existe');
    }

    public function testPaginaDeErroDoDebugAbre(): void
    {
        Configure::write('debug', true);

        $this->get('/endereco-que-nao-existe');

        $this->assertResponseCode(404);
        $this->assertResponseContains('Missing Route');
    }
}
