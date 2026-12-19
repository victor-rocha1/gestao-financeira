<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Application;
use App\Test\TestCase\ComoEmProducaoTrait;
use Cake\Routing\RouteBuilder;
use Cake\Routing\RouteCollection;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Percorre todas as rotas do servidor sem login (HT-05): fora da entrada, todas voltam para
 * /entrar. Rota nova que abra sem login reprova aqui.
 *
 * Públicas: a entrada, as duas do Google e o link de emergência (HU-06), que é a porta de quem
 * não consegue entrar. /conferencia só existe com debug, no computador.
 */
class RotasSemLoginTest extends TestCase
{
    use ComoEmProducaoTrait;
    use IntegrationTestTrait;

    private const PUBLICAS = [
        'GET /entrar',
        'POST /entrar/google',
        'GET /entrar/google/retorno',
        'GET /entrar/link',
        'HEAD /entrar/link',
        'POST /entrar/link',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->comoEmProducao();
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->voltarAoComputador();
        parent::tearDown();
    }

    /**
     * "MÉTODO /endereço" de cada rota do servidor (debug desligado).
     *
     * @return array<string>
     */
    private function rotas(): array
    {
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $colecao = new RouteCollection();
        $construtor = new RouteBuilder($colecao, '/');
        $app->routes($construtor);
        $app->pluginRoutes($construtor);

        $rotas = [];
        foreach ($colecao->routes() as $rota) {
            $this->assertDoesNotMatchRegularExpression('/[{:*]/', $rota->template, 'Rota com parâmetro: dê um exemplo de endereço neste teste.');
            foreach ((array)($rota->defaults['_method'] ?? 'GET') as $metodo) {
                $rotas[] = strtoupper($metodo) . ' ' . $rota->template;
            }
        }

        return $rotas;
    }

    public function testAsPublicasExistem(): void
    {
        $this->assertSame([], array_diff(self::PUBLICAS, $this->rotas()));
    }

    public function testFechadasVoltamParaAEntrada(): void
    {
        $fechadas = array_diff($this->rotas(), self::PUBLICAS);
        $this->assertGreaterThan(20, count($fechadas), 'O teste não achou as rotas.');

        foreach ($fechadas as $rota) {
            [$metodo, $endereco] = explode(' ', $rota, 2);
            $this->_sendRequest($endereco, $metodo);

            $this->assertResponseCode(302, $rota);
            $destino = $this->_response->getHeaderLine('Location');
            $this->assertSame('/entrar', parse_url($destino, PHP_URL_PATH), "$rota abriu sem login.");
            $this->assertStringNotContainsString('<main', (string)$this->_response->getBody(), $rota);
        }
    }
}
