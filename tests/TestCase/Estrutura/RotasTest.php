<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Application;
use Cake\Routing\RouteBuilder;
use Cake\Routing\RouteCollection;
use Cake\TestSuite\TestCase;

/**
 * Nenhuma rota existe antes das histórias: sem página inicial do CakePHP
 * e sem fallbacks(), que abririam qualquer controller pelo endereço.
 */
class RotasTest extends TestCase
{
    public function testNaoHaRotasAntesDasHistorias(): void
    {
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $colecao = new RouteCollection();
        $rotas = new RouteBuilder($colecao, '/');
        $app->routes($rotas);
        $app->pluginRoutes($rotas);

        $this->assertSame([], array_map(fn ($rota) => $rota->template, $colecao->routes()));
    }
}
