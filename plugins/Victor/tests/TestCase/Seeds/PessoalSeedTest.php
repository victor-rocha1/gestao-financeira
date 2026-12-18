<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Seeds;

use Cake\Core\Configure;
use Financeiro\Test\TestCase\Banco\SeedDoPerfilTestCase;

/**
 * Categorias e contas iniciais do perfil Pessoal (página Design, seção Categorias).
 */
class PessoalSeedTest extends SeedDoPerfilTestCase
{
    protected function plugin(): string
    {
        return 'Victor';
    }

    protected function codigo(): string
    {
        return 'pessoal';
    }

    protected function livreAte(): string
    {
        return 'quinto_dia_util';
    }

    public function testDezGastosNaOrdemDoDesign(): void
    {
        $this->semearComUsuario();

        $this->assertSame([
            'Casa e contas', 'Mercado', 'Restaurantes', 'Transporte', 'Saúde e cuidados',
            'Compras', 'Estudos', 'Lazer', 'Doações', 'Outros',
        ], $this->principais('gasto'));
    }

    public function testTransporte(): void
    {
        $this->semearComUsuario();

        $this->assertSame([
            'icone' => 'car',
            'cor' => 'roxo',
            'subcategorias' => [
                'Gasolina', 'Uber', 'Ônibus', 'Manutenção', 'Estacionamento',
                'Lavagem e acessórios', 'Seguro e IPVA',
            ],
        ], $this->gasto('Transporte'));
    }

    public function testTrintaEOitoSubcategorias(): void
    {
        $this->semearComUsuario();

        $this->assertSame(38, count($this->consultar('SELECT id FROM categorias WHERE categoria_pai_id IS NOT NULL')));
    }

    public function testEntradasComARetiradaDaEmpresa(): void
    {
        $this->semearComUsuario();

        $retirada = 'Retirada da ' . Configure::read('identidade.empresa.nome');

        $this->assertSame(
            ['Salário', $retirada, 'Férias', '13º salário', 'Pai ou mãe', 'Outras'],
            $this->principais('entrada'),
        );
    }

    public function testCincoObjetivos(): void
    {
        $this->semearComUsuario();

        $this->assertSame(
            ['Reserva de emergência', 'Casa ou carro', 'Viagens', 'Compras', 'Longo prazo'],
            $this->principais('objetivo'),
        );
    }

    public function testSemContaDeSocio(): void
    {
        $this->semearComUsuario();

        $this->assertSame([], $this->consultar('SELECT id FROM contas WHERE tipo = \'socio\''));
    }
}
