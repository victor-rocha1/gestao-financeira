<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Middleware\CabecalhosDeSegurancaMiddleware;
use App\Test\TestCase\ComoEmProducaoTrait;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Página de conferência dos componentes, lado a lado com o Figma.
 * Só existe com debug ligado: em produção, a rota nem é criada.
 */
class ConferenciaControllerTest extends TestCase
{
    use ComoEmProducaoTrait;
    use IntegrationTestTrait;

    protected function tearDown(): void
    {
        $this->voltarAoComputador();
        parent::tearDown();
    }

    public function testAbreComDebug(): void
    {
        Configure::write('debug', true);
        $this->get('/conferencia');

        $this->assertResponseOk();
        foreach (
            [
                'botao--perigo', 'botao--pequeno', 'aria-busy="true"', 'campo--erro', 'menu-item--ativo',
                'bolinha-perfil', 'modal--vidro', 'data-modal="modal-vidro"', 'aviso--atencao', 'Desfazer',
                'var(--cor-principal)', 'Exemplo',
            ] as $trecho
        ) {
            $this->assertResponseContains($trecho);
        }
    }

    public function testMostraONomeDaEmpresaPelaIdentidade(): void
    {
        Configure::write('debug', true);
        Configure::write('identidade.empresa.nome', 'Empresa Ficticia');
        $this->get('/conferencia');

        $this->assertResponseOk();
        $this->assertResponseContains('Empresa Ficticia');
    }

    /**
     * As amostras de cor usam estilo inline: a conferência (só com debug) libera só isso.
     */
    public function testLiberaSoOEstiloInlineDasAmostras(): void
    {
        Configure::write('debug', true);
        $this->get('/conferencia');

        $this->assertResponseOk();
        $this->assertHeader('Content-Security-Policy', CabecalhosDeSegurancaMiddleware::politica(producao: false) . "; style-src-attr 'unsafe-inline'");
    }

    public function testNaoExisteSemDebug(): void
    {
        $this->comoEmProducao();
        $this->get('/conferencia');

        $this->assertResponseCode(404);
    }

    public function testSoAceitaGet(): void
    {
        Configure::write('debug', true);
        $this->post('/conferencia');

        $this->assertResponseCode(404);
    }
}
