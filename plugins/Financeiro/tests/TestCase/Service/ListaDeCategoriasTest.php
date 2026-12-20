<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Lista da tela Categorias (HU-08): gastos com as subcategorias, entradas separadas, a mesma
 * aparência (ícone e cor) da principal na subcategoria. Dados fictícios.
 */
class ListaDeCategoriasTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        $this->conexao->update('categorias', ['icone' => 'fork-knife', 'cor' => 'rosa', 'ordem' => 1], ['id' => $this->ids['categoria_refeicao']]);
        $this->ids['casa'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'nome' => 'Casa', 'icone' => 'house', 'cor' => 'azul', 'ordem' => 0]);
        $this->ids['velha'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'nome' => 'Velha', 'ordem' => 2, 'arquivada_em' => '2027-01-01 10:00:00']);
        foreach (['Lanche' => 1, 'Jantar' => 0] as $nome => $ordem) {
            $this->ids["sub_$nome"] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['categoria_refeicao'], 'nome' => $nome, 'ordem' => $ordem]);
        }
        $this->ids['sub_antiga'] = $this->inserir('categorias', [
            'perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['casa'],
            'nome' => 'Antiga', 'arquivada_em' => '2027-01-01 10:00:00',
        ]);
        $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'objetivo', 'nome' => 'Viagens']);
        $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'rendimento', 'nome' => 'Juros']);
        $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Categoria da empresa']);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    public function testGastosComSubcategoriasNaOrdem(): void
    {
        $gastos = (new ListaDeCategorias())->resumo()['gastos'];

        $this->assertSame(['Casa', 'Categoria refeicao'], array_map(fn(array $g): string => $g['categoria']->nome, $gastos));
        $this->assertSame([], $gastos[0]['subcategorias'], 'a arquivada sai');
        $this->assertSame(['Jantar', 'Lanche'], array_map(fn($sub): string => $sub->nome, $gastos[1]['subcategorias']));
    }

    public function testEntradasSeparadas(): void
    {
        $this->assertSame(['Categoria salario'], array_map(fn($c): string => $c->nome, (new ListaDeCategorias())->resumo()['entradas']));
    }

    public function testObjetivosRendimentosEAjusteFora(): void
    {
        $resumo = (new ListaDeCategorias())->resumo();
        $nomes = [];
        array_walk_recursive($resumo, function ($valor) use (&$nomes): void {
            if (is_object($valor)) {
                $nomes[] = $valor->nome;
            }
        });

        $this->assertNotContains('Viagens', $nomes);
        $this->assertNotContains('Juros', $nomes);
        $this->assertNotContains('Categoria ajuste', $nomes);
    }

    public function testArquivadasNumaListaPropria(): void
    {
        $this->assertSame(['Velha', 'Antiga'], array_map(fn($c): string => $c->nome, (new ListaDeCategorias())->resumo()['arquivadas']));
    }

    public function testSubcategoriaHerdaIconeECor(): void
    {
        $lista = new ListaDeCategorias();
        $resumo = $lista->resumo();
        $refeicao = $resumo['gastos'][1];

        $this->assertSame(['icone' => 'fork-knife', 'cor' => 'rosa'], $lista->aparencia($refeicao['categoria']));
        $this->assertSame(['icone' => 'fork-knife', 'cor' => 'rosa'], $lista->aparencia($refeicao['subcategorias'][0]));
        // Sem ícone nem cor (as entradas do seed), fica sem ícone e cinza.
        $this->assertSame(['icone' => null, 'cor' => 'cinza'], $lista->aparencia($resumo['entradas'][0]));
    }

    public function testSoOPerfilAberto(): void
    {
        PerfilAberto::definir($this->ids['perfil_vr']);

        $resumo = (new ListaDeCategorias())->resumo();

        $this->assertSame(['Categoria da empresa'], array_map(fn(array $g): string => $g['categoria']->nome, $resumo['gastos']));
        $this->assertSame([], $resumo['entradas']);
    }
}
