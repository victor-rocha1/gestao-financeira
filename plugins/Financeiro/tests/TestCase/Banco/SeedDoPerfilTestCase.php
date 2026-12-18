<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Banco;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * O que vale para o seed de qualquer perfil: sem usuário não grava nada, rodar de novo
 * não duplica nem desfaz o que o Victor trocou, e nenhum valor financeiro nasce do seed.
 * Cada perfil estende esta classe no próprio plugin, com as listas dele.
 */
abstract class SeedDoPerfilTestCase extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * Plugin que guarda o seed (o mesmo do `-p` do comando).
     */
    abstract protected function plugin(): string;

    /**
     * Código do perfil gravado em `perfis.codigo`.
     */
    abstract protected function codigo(): string;

    /**
     * Valor de `perfis.livre_ate` do perfil.
     */
    abstract protected function livreAte(): string;

    protected function setUp(): void
    {
        parent::setUp();
        $this->limpar();
    }

    protected function tearDown(): void
    {
        $this->limpar();
        parent::tearDown();
    }

    protected function conexao(): Connection
    {
        /** @var \Cake\Database\Connection */
        return ConnectionManager::get('test');
    }

    /**
     * @param array<string, mixed> $parametros
     * @return list<array<string, mixed>>
     */
    protected function consultar(string $sql, array $parametros = []): array
    {
        return $this->conexao()->execute($sql, $parametros)->fetchAll('assoc');
    }

    protected function contar(string $tabela): int
    {
        return (int)$this->consultar("SELECT COUNT(*) AS total FROM {$tabela}")[0]['total'];
    }

    /**
     * Os seeds gravam de verdade (o comando abre a própria transação), então cada teste
     * começa e termina com as tabelas que eles tocam vazias. O cake_seeds sai também,
     * para o banco de teste ficar só com as tabelas do sistema.
     */
    private function limpar(): void
    {
        $conexao = $this->conexao();
        $conexao->execute('DELETE FROM categorias WHERE categoria_pai_id IS NOT NULL');
        foreach (['categorias', 'contas', 'perfis', 'users'] as $tabela) {
            $conexao->execute("DELETE FROM {$tabela}");
        }
        $conexao->execute('DROP TABLE IF EXISTS cake_seeds');
    }

    protected function criarUsuario(): void
    {
        $this->conexao()->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
    }

    /**
     * Um usuário fictício e o seed do perfil, como faz o `bin/cake usuario criar`.
     */
    protected function semearComUsuario(): void
    {
        $this->criarUsuario();
        $this->semear();
    }

    protected function semear(): void
    {
        $this->exec(sprintf('seeds run -p %s --connection test --yes', $this->plugin()));
        $this->assertExitSuccess();
    }

    /**
     * Nomes das categorias principais de um grupo, na ordem gravada.
     *
     * @return list<string>
     */
    protected function principais(string $grupo): array
    {
        $linhas = $this->consultar(
            'SELECT c.nome FROM categorias c JOIN perfis p ON p.id = c.perfil_id
             WHERE p.codigo = :codigo AND c.grupo = :grupo AND c.categoria_pai_id IS NULL ORDER BY c.ordem',
            ['codigo' => $this->codigo(), 'grupo' => $grupo],
        );

        return array_column($linhas, 'nome');
    }

    /**
     * Ícone, cor e subcategorias (na ordem) de uma categoria de gasto.
     *
     * @return array{icone: ?string, cor: ?string, subcategorias: list<string>}
     */
    protected function gasto(string $nome): array
    {
        $principal = $this->consultar(
            'SELECT c.id, c.icone, c.cor FROM categorias c JOIN perfis p ON p.id = c.perfil_id
             WHERE p.codigo = :codigo AND c.grupo = \'gasto\' AND c.categoria_pai_id IS NULL AND c.nome = :nome',
            ['codigo' => $this->codigo(), 'nome' => $nome],
        );
        $this->assertCount(1, $principal, $nome);
        $filhas = $this->consultar(
            'SELECT nome FROM categorias WHERE categoria_pai_id = :pai ORDER BY ordem',
            ['pai' => $principal[0]['id']],
        );

        return [
            'icone' => $principal[0]['icone'],
            'cor' => $principal[0]['cor'],
            'subcategorias' => array_column($filhas, 'nome'),
        ];
    }

    public function testSemUsuarioNaoGravaNada(): void
    {
        $this->semear();

        $this->assertSame(0, $this->contar('perfis'));
        $this->assertSame(0, $this->contar('categorias'));
        $this->assertSame(0, $this->contar('contas'));
        $this->assertOutputContains('bin/cake usuario criar');
    }

    public function testCriaOPerfil(): void
    {
        $this->criarUsuario();
        $this->semear();

        $perfis = $this->consultar('SELECT codigo, livre_ate FROM perfis');
        $this->assertSame([['codigo' => $this->codigo(), 'livre_ate' => $this->livreAte()]], $perfis);
    }

    public function testContaPatrimonioInicialForaDoLivre(): void
    {
        $this->criarUsuario();
        $this->semear();

        $patrimonio = $this->consultar('SELECT nome FROM contas WHERE tipo = \'patrimonio_inicial\'');
        $this->assertSame([['nome' => 'Patrimônio inicial']], $patrimonio);
        $this->assertSame([], $this->consultar('SELECT id FROM contas WHERE entra_no_livre = 1'));
    }

    public function testSubcategoriaSemIconeNemCor(): void
    {
        $this->criarUsuario();
        $this->semear();

        $this->assertSame([], $this->consultar(
            'SELECT nome FROM categorias WHERE categoria_pai_id IS NOT NULL AND (icone IS NOT NULL OR cor IS NOT NULL)',
        ));
        $this->assertSame([], $this->consultar(
            'SELECT nome FROM categorias WHERE categoria_pai_id IS NULL AND grupo = \'gasto\' AND (icone IS NULL OR cor IS NULL)',
        ));
    }

    public function testRodarDuasVezesNaoDuplica(): void
    {
        $this->criarUsuario();
        $this->semear();
        $antes = [$this->contar('perfis'), $this->contar('categorias'), $this->contar('contas')];

        $this->semear();

        $this->assertSame($antes, [$this->contar('perfis'), $this->contar('categorias'), $this->contar('contas')]);
    }

    public function testNaoDesfazTrocaDeIconeECor(): void
    {
        $this->criarUsuario();
        $this->semear();
        $primeira = $this->principais('gasto')[0];
        $this->conexao()->update('categorias', ['icone' => 'bus', 'cor' => 'azul'], ['nome' => $primeira, 'categoria_pai_id IS' => null]);

        $this->semear();

        $this->assertSame('bus', $this->gasto($primeira)['icone']);
        $this->assertSame('azul', $this->gasto($primeira)['cor']);
    }

    public function testNaoRecriaCategoriaNemContaRenomeadas(): void
    {
        $this->semearComUsuario();
        $antes = [$this->contar('categorias'), $this->contar('contas')];
        $primeira = $this->principais('gasto')[0];
        $this->conexao()->update('categorias', ['nome' => 'Renomeada'], ['nome' => $primeira, 'categoria_pai_id IS' => null]);
        $this->conexao()->update('contas', ['nome' => 'Abertura'], ['tipo' => 'patrimonio_inicial']);

        $this->semear();

        $this->assertSame($antes, [$this->contar('categorias'), $this->contar('contas')]);
        $this->assertNotContains($primeira, $this->principais('gasto'));
    }

    public function testDoisUsuariosGanhamCadaUmOSeuPerfil(): void
    {
        $this->semearComUsuario();
        $categoriasDeUm = $this->contar('categorias');
        $this->conexao()->insert('users', ['name' => 'Outra pessoa de teste', 'email' => 'outra@exemplo.invalido']);

        $this->semear();

        $this->assertSame(2, $this->contar('perfis'));
        $this->assertSame(2 * $categoriasDeUm, $this->contar('categorias'));
    }

    public function testNenhumValorFinanceiro(): void
    {
        $this->criarUsuario();
        $this->semear();

        foreach (['lancamentos', 'linhas_lancamento', 'reservas', 'orcamentos'] as $tabela) {
            $this->assertSame(0, $this->contar($tabela), $tabela);
        }
    }
}
