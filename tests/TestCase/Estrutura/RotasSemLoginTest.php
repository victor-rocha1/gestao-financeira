<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Application;
use App\Test\TestCase\ComoEmProducaoTrait;
use Cake\Event\EventManager;
use Cake\Routing\RouteBuilder;
use Cake\Routing\RouteCollection;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Percorre todas as rotas do servidor sem login (HT-05): fora das públicas, o login barra todas
 * antes da ação e manda para /entrar. Ação que rode sem login, mesmo que depois volte para
 * /entrar, reprova aqui: o evento Controller.shutdown só sai depois de uma ação.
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
        // Só encerra a sessão, se houver, e volta para a entrada (HU-05).
        'POST /sair',
    ];

    /**
     * Exemplo para cada parâmetro de rota: o login precisa barrar antes de procurar o registro.
     */
    private const EXEMPLOS = ['{id}' => '1', '{aba}' => 'entrada', '{passo}' => '1', '{mes}' => '2027-05', '{compra}' => '1', '{lancamento}' => '1',
        '{nome}' => 'copia-2027-05-14-030000-diaria.copia'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->comoEmProducao();
        $this->enableCsrfToken();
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
            $endereco = strtr($rota->template, self::EXEMPLOS);
            $this->assertDoesNotMatchRegularExpression('/[{:*]/', $endereco, 'Rota com parâmetro: dê um exemplo de endereço neste teste.');
            foreach ((array)($rota->defaults['_method'] ?? 'GET') as $metodo) {
                $rotas[] = strtoupper($metodo) . ' ' . $endereco;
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

        $rodou = false;
        $ouvinte = function () use (&$rodou): void {
            $rodou = true;
        };
        EventManager::instance()->on('Controller.shutdown', $ouvinte);
        foreach ($fechadas as $rota) {
            [$metodo, $endereco] = explode(' ', $rota, 2);
            $rodou = false;
            $this->_sendRequest($endereco, $metodo);

            $this->assertFalse($rodou, "$rota rodou sem login (não foi o login que barrou).");
            $this->assertResponseCode(302, $rota);
            $destino = $this->_response->getHeaderLine('Location');
            $this->assertSame('/entrar', parse_url($destino, PHP_URL_PATH), "$rota abriu sem login.");

            $this->assertStringNotContainsString('<main', (string)$this->_response->getBody(), $rota);
        }
        EventManager::instance()->off('Controller.shutdown', $ouvinte);
    }
}
