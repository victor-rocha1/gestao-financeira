<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Test\TestCase;

use App\Application;
use App\Middleware\CabecalhosDeSegurancaMiddleware;
use App\Middleware\HostHeaderMiddleware;
use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Core\Configure;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\Middleware\HttpsEnforcerMiddleware;
use Cake\Http\Middleware\RateLimitMiddleware;
use Cake\Http\Middleware\SecurityHeadersMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Middleware\PerfilDoEnderecoMiddleware;

/**
 * ApplicationTest class
 */
class ApplicationTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * Test bootstrap in production.
     *
     * @return void
     */
    public function testBootstrap()
    {
        Configure::write('debug', false);
        $app = new Application(dirname(__DIR__, 2) . '/config');
        $app->bootstrap();
        $plugins = $app->getPlugins();

        $this->assertTrue($plugins->has('Bake'), 'plugins has Bake?');
        $this->assertFalse($plugins->has('DebugKit'), 'plugins has DebugKit?');
        $this->assertTrue($plugins->has('Migrations'), 'plugins has Migrations?');
    }

    /**
     * O DebugKit não é usado: ele guarda dados em SQLite.
     *
     * @return void
     */
    public function testNaoCarregaODebugKitMesmoEmDebug()
    {
        Configure::write('debug', true);
        $app = new Application(dirname(__DIR__, 2) . '/config');
        $app->bootstrap();
        $plugins = $app->getPlugins();

        $this->assertFalse($plugins->has('DebugKit'), 'plugins has DebugKit?');
    }

    /**
     * testMiddleware
     *
     * @return void
     */
    public function testMiddleware()
    {
        $app = new Application(dirname(__DIR__, 2) . '/config');
        $middleware = new MiddlewareQueue();

        $middleware = $app->middleware($middleware);

        // Cabeçalhos de segurança antes do tratamento de erro, para valer também nas páginas de erro (HT-05).
        $ordem = [
            SecurityHeadersMiddleware::class,
            CabecalhosDeSegurancaMiddleware::class,
            ErrorHandlerMiddleware::class,
            HttpsEnforcerMiddleware::class,
            HostHeaderMiddleware::class,
            RateLimitMiddleware::class,
            AssetMiddleware::class,
            RoutingMiddleware::class,
        ];
        foreach ($ordem as $posicao => $classe) {
            $middleware->seek($posicao);
            $this->assertInstanceOf($classe, $middleware->current());
        }
    }

    /**
     * O perfil do endereço é conferido por último: depois do roteamento e do login.
     *
     * @return void
     */
    public function testPerfilDoEnderecoNoFimDaFila()
    {
        $app = new Application(dirname(__DIR__, 2) . '/config');
        $app->bootstrap();
        $app->pluginBootstrap();
        $fila = $app->pluginMiddleware($app->middleware(new MiddlewareQueue()));

        $fila->seek($fila->count() - 1);
        $this->assertInstanceOf(PerfilDoEnderecoMiddleware::class, $fila->current());
    }

    public function testAutenticacaoAntesDoPerfil(): void
    {
        $app = new Application(dirname(__DIR__, 2) . '/config');
        $app->bootstrap();
        $app->pluginBootstrap();
        $classes = [];
        foreach ($app->pluginMiddleware($app->middleware(new MiddlewareQueue())) as $middleware) {
            $classes[] = $middleware::class;
        }

        $autenticacao = array_search(AuthenticationMiddleware::class, $classes, true);
        $this->assertIsInt($autenticacao, 'Falta o AuthenticationMiddleware na fila.');
        $this->assertLessThan(array_search(PerfilDoEnderecoMiddleware::class, $classes, true), $autenticacao);
    }
}
