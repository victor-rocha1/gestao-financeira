<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use App\Application;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Financeiro\Service\EnderecoNoOutroPerfil;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Trocar de perfil leva à mesma seção do outro lado, ou ao Início dele (HU-03).
 * Usa as rotas de verdade do sistema.
 */
class EnderecoNoOutroPerfilTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Router::reload();
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $rotas = Router::createRouteBuilder('/');
        $app->routes($rotas);
        $app->pluginRoutes($rotas);
    }

    private function para(string $caminho, string $de, string $para): string
    {
        return (new EnderecoNoOutroPerfil())->para($caminho, $de, $para);
    }

    public function testMesmaSecaoQuandoExisteDoOutroLado(): void
    {
        $this->assertSame('/vr/relatorios', $this->para('/pessoal/relatorios', 'pessoal', 'vr'));
        $this->assertSame('/pessoal/movimentacoes', $this->para('/vr/movimentacoes', 'vr', 'pessoal'));
    }

    public function testInicioQuandoASecaoNaoExiste(): void
    {
        $this->assertSame('/vr', $this->para('/pessoal/cartoes', 'pessoal', 'vr'));
        $this->assertSame('/pessoal', $this->para('/vr/pagamentos', 'vr', 'pessoal'));
    }

    public function testDoInicioParaOInicio(): void
    {
        $this->assertSame('/vr', $this->para('/pessoal', 'pessoal', 'vr'));
        $this->assertSame('/pessoal', $this->para('/vr/', 'vr', 'pessoal'));
    }

    public function testSoASecaoSemNumerosNemFiltros(): void
    {
        $this->assertSame('/vr/relatorios', $this->para('/pessoal/relatorios/2027', 'pessoal', 'vr'));
    }

    public function testTelaMenuDoCelular(): void
    {
        $this->assertSame('/vr/menu', $this->para('/pessoal/menu', 'pessoal', 'vr'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function estranhos(): array
    {
        return [
            'duas barras' => ['//x'],
            'subindo pasta' => ['/pessoal/../vr'],
            'quebra de linha' => ["/pessoal/a\nb"],
            'outro começo' => ['/outro/relatorios'],
            'colado no perfil' => ['/pessoalx/relatorios'],
            'maiúscula' => ['/pessoal/Relatorios'],
            'vazio' => [''],
        ];
    }

    #[DataProvider('estranhos')]
    public function testCaminhoEstranhoVaiParaOInicio(string $caminho): void
    {
        $this->assertSame('/vr', $this->para($caminho, 'pessoal', 'vr'));
    }
}
