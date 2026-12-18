<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Seeds;

use Financeiro\Test\TestCase\Banco\SeedDoPerfilTestCase;

/**
 * Categorias e contas iniciais do perfil da empresa (página Design, Categorias da VR).
 */
class VRSeedTest extends SeedDoPerfilTestCase
{
    protected function plugin(): string
    {
        return 'VR';
    }

    protected function codigo(): string
    {
        return 'vr';
    }

    protected function livreAte(): string
    {
        return 'fim_do_mes';
    }

    public function testOnzeGastosSoDaEmpresa(): void
    {
        $this->semearComUsuario();

        $this->assertSame([
            'Impostos e taxas', 'Contabilidade', 'Ferramentas e assinaturas', 'Hospedagem e domínios',
            'Serviços de terceiros', 'Equipamentos', 'Internet e telefone', 'Divulgação', 'Cursos',
            'Tarifas do banco', 'Outros',
        ], $this->principais('gasto'));
    }

    public function testImpostosETaxas(): void
    {
        $this->semearComUsuario();

        $this->assertSame([
            'icone' => 'percent',
            'cor' => 'roxo',
            'subcategorias' => ['Imposto mensal', 'Taxas e licenças'],
        ], $this->gasto('Impostos e taxas'));
    }

    public function testVinteESeteSubcategorias(): void
    {
        $this->semearComUsuario();

        $this->assertSame(27, count($this->consultar('SELECT id FROM categorias WHERE categoria_pai_id IS NOT NULL')));
    }

    public function testEntradas(): void
    {
        $this->semearComUsuario();

        $this->assertSame(['Projetos', 'Manutenção mensal', 'YouTube', 'Outras entradas'], $this->principais('entrada'));
    }

    public function testSemObjetivos(): void
    {
        $this->semearComUsuario();

        $this->assertSame([], $this->principais('objetivo'));
    }

    public function testContaDoSocio(): void
    {
        $this->semearComUsuario();

        $this->assertSame(
            [['nome' => 'Sócio', 'entra_no_livre' => 0]],
            array_map(
                fn($conta) => ['nome' => $conta['nome'], 'entra_no_livre' => (int)$conta['entra_no_livre']],
                $this->consultar('SELECT nome, entra_no_livre FROM contas WHERE tipo = \'socio\''),
            ),
        );
    }
}
