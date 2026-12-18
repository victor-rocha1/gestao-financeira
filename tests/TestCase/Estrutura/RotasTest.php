<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Application;
use Cake\Core\Configure;
use Cake\Routing\RouteBuilder;
use Cake\Routing\RouteCollection;
use Cake\TestSuite\TestCase;

/**
 * Nenhuma rota existe antes das histórias: sem página inicial do CakePHP
 * e sem fallbacks(), que abririam qualquer controller pelo endereço.
 * A conferência dos componentes só existe com debug ligado.
 */
class RotasTest extends TestCase
{
    /**
     * @return array<string>
     */
    private function rotas(bool $debug): array
    {
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        Configure::write('debug', $debug);
        $colecao = new RouteCollection();
        $rotas = new RouteBuilder($colecao, '/');
        $app->routes($rotas);
        $app->pluginRoutes($rotas);

        return array_map(fn($rota) => $rota->template, $colecao->routes());
    }

    public function testSemDebugNaoHaRotasAntesDasHistorias(): void
    {
        $this->assertSame([], $this->rotas(false));
    }

    public function testComDebugSoHaAConferencia(): void
    {
        $this->assertSame(['/conferencia'], $this->rotas(true));
    }
}
