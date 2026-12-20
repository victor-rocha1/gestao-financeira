<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Database\Exception\QueryException;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarCategoria;
use Financeiro\Action\Exception\CategoriaComLancamentoException;
use Financeiro\Action\GravarLancamento;

/**
 * Cadastro de categorias (HU-08): subcategorias novas, renomear, arquivar, reativar e apagar
 * só sem lançamento. Dados fictícios.
 */
class CadastrarCategoriaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private CadastrarCategoria $cadastrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->cadastrar = new CadastrarCategoria(new DateTime('2027-01-15 10:00:00'));
        $this->ids['sub_lanche'] = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'gasto',
            'categoria_pai_id' => $this->ids['categoria_refeicao'],
            'nome' => 'Lanche',
            'ordem' => 4,
        ]);
        $this->ids['categoria_vr'] = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_vr'],
            'grupo' => 'gasto',
            'nome' => 'Categoria da empresa',
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function linha(int $id): array
    {
        return $this->conexao->execute('SELECT * FROM categorias WHERE id = ?', [$id])->fetch('assoc') ?: [];
    }

    public function testCriaSubcategoriaHerdandoGrupo(): void
    {
        $sub = $this->cadastrar->criarSubcategoria($this->ids['categoria_refeicao'], ['nome' => '  Jantar ', 'grupo' => 'entrada', 'icone' => 'x']);

        $this->assertSame([], $sub->getErrors());
        $linha = $this->linha($sub->id);
        $this->assertSame(['Jantar', 'gasto', null, null, '5'], [$linha['nome'], $linha['grupo'], $linha['icone'], $linha['cor'], (string)$linha['ordem']]);
        $this->assertSame($this->ids['categoria_refeicao'], (int)$linha['categoria_pai_id']);
        $this->assertSame($this->ids['perfil_pessoal'], (int)$linha['perfil_id']);
    }

    public function testNomeObrigatorioAte60EUnicoNoMesmoPai(): void
    {
        $pai = $this->ids['categoria_refeicao'];
        $this->assertArrayHasKey('nome', $this->cadastrar->criarSubcategoria($pai, ['nome' => '   '])->getErrors());
        $this->assertArrayHasKey('nome', $this->cadastrar->criarSubcategoria($pai, ['nome' => str_repeat('a', 61)])->getErrors());
        $this->assertArrayHasKey('nome', $this->cadastrar->criarSubcategoria($pai, ['nome' => 'Lanche'])->getErrors());
        // Renomear para o próprio nome não é repetição.
        $this->assertSame([], $this->cadastrar->renomear($this->ids['categoria_refeicao'], ['nome' => 'Categoria refeicao '])->getErrors());

        // O mesmo nome com outro pai passa.
        $outroPai = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Casa']);
        $this->assertSame([], $this->cadastrar->criarSubcategoria($outroPai, ['nome' => 'Lanche'])->getErrors());
        $this->assertSame([], $this->cadastrar->criarSubcategoria($pai, ['nome' => str_repeat('a', 60)])->getErrors());
    }

    public function testRenomearParaNomeQueJaExisteMostraErro(): void
    {
        $outra = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Casa']);

        $categoria = $this->cadastrar->renomear($outra, ['nome' => 'Categoria refeicao']);

        $this->assertArrayHasKey('nome', $categoria->getErrors());
        $this->assertSame('Casa', $this->linha($outra)['nome']);
    }

    /**
     * Subcategoria só debaixo de uma principal de gasto ativa do perfil aberto.
     */
    public function testSubcategoriaSoDePrincipalDeGastoAtiva(): void
    {
        $arquivada = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'gasto',
            'nome' => 'Velha',
            'arquivada_em' => '2027-01-01 10:00:00',
        ]);
        foreach (['sub_lanche', 'categoria_salario', 'categoria_ajuste'] as $chave) {
            $sub = $this->cadastrar->criarSubcategoria($this->ids[$chave], ['nome' => 'Nova']);
            $this->assertArrayHasKey('categoria_pai_id', $sub->getErrors(), $chave);
        }
        $this->assertArrayHasKey('categoria_pai_id', $this->cadastrar->criarSubcategoria($arquivada, ['nome' => 'Nova'])->getErrors());
        $this->assertSame(0, (int)$this->conexao->execute("SELECT COUNT(*) FROM categorias WHERE nome = 'Nova'")->fetchColumn(0));
    }

    public function testPaiDeOutroPerfilNaoAparece(): void
    {
        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar->criarSubcategoria($this->ids['categoria_vr'], ['nome' => 'Nova']);
    }

    public function testRenomearNaoTrocaGrupoNemPai(): void
    {
        $sub = $this->cadastrar->renomear($this->ids['sub_lanche'], [
            'nome' => 'Lanches',
            'grupo' => 'entrada',
            'categoria_pai_id' => null,
            'cor' => 'rosa',
        ]);

        $this->assertSame([], $sub->getErrors());
        $linha = $this->linha($this->ids['sub_lanche']);
        $this->assertSame(['Lanches', 'gasto', null], [$linha['nome'], $linha['grupo'], $linha['cor']]);
        $this->assertSame($this->ids['categoria_refeicao'], (int)$linha['categoria_pai_id']);
    }

    public function testCategoriaDeOutroPerfilNaoAparece(): void
    {
        $this->expectException(RecordNotFoundException::class);
        $this->cadastrar->renomear($this->ids['categoria_vr'], ['nome' => 'Invadida']);
    }

    public function testArquivarEReativar(): void
    {
        $this->cadastrar->arquivar($this->ids['sub_lanche']);
        $this->assertSame('2027-01-15 13:00:00', $this->linha($this->ids['sub_lanche'])['arquivada_em']);

        $this->cadastrar->reativar($this->ids['sub_lanche']);
        $this->assertNull($this->linha($this->ids['sub_lanche'])['arquivada_em']);
    }

    public function testApagaSemLancamento(): void
    {
        $this->cadastrar->apagar($this->ids['sub_lanche']);

        $this->assertSame([], $this->linha($this->ids['sub_lanche']));
    }

    /**
     * Com lançamento (mesmo excluído) ou com subcategoria, a categoria só é arquivada.
     */
    public function testComLancamentoOuSubcategoriaSoArquiva(): void
    {
        $gravar = new GravarLancamento(new Date('2027-01-15'));
        $gravar->criar([
            'chave_envio' => self::chave(7),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
            'linhas' => [
                ['categoria_id' => $this->ids['sub_lanche'], 'valor_centavos' => 100, 'competencia' => '2027-01-01'],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -100],
            ],
        ]);
        $id = (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);
        $gravar->excluir($id, 1);

        foreach (['sub_lanche', 'categoria_refeicao'] as $chave) {
            try {
                $this->cadastrar->apagar($this->ids[$chave]);
                $this->fail("Apagou $chave.");
            } catch (CategoriaComLancamentoException $erro) {
                $this->assertStringContainsString('arquive', $erro->getMessage());
            }
            $this->assertNotSame([], $this->linha($this->ids[$chave]));
        }
    }

    /**
     * Mesmo gravando direto, o banco recusa o pai de outro perfil (chave composta).
     */
    public function testBancoRecusaPaiDeOutroPerfil(): void
    {
        $this->expectException(QueryException::class);
        $this->conexao->insert('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'gasto',
            'categoria_pai_id' => $this->ids['categoria_vr'],
            'nome' => 'Cruzada',
        ]);
    }
}
