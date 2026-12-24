<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarCategoria;
use Financeiro\Action\CadastrarCartao;
use Financeiro\Action\DefinirLimite;
use Financeiro\Service\LimitesDoOrcamento;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Limites do orçamento (HU-27): um por categoria, valendo a partir do mês escolhido até mudar.
 * Hoje é 14 de maio de 2027. Dados fictícios.
 */
class DefinirLimiteTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $refeicao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->refeicao = $this->ids['categoria_refeicao'];
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function definir(string $valor, string $mes = '2027-05', string $hoje = '2027-05-14'): array
    {
        return (new DefinirLimite(new Date($hoje)))->definir($this->refeicao, ['valor' => $valor, 'a_partir_de' => $mes])->getErrors();
    }

    /**
     * @return array<int, int>
     */
    private function limites(string $mes): array
    {
        return (new LimitesDoOrcamento())->doMes(new Date("$mes-01"));
    }

    public function testValeDoMesEscolhidoAteMudar(): void
    {
        $this->assertSame([], $this->limites('2027-05'));

        $this->assertSame([], $this->definir('300,00'));
        $this->assertSame([], $this->definir('450', '2027-08'));

        $this->assertSame([], $this->limites('2027-04'));
        $this->assertSame([$this->refeicao => 30000], $this->limites('2027-05'));
        $this->assertSame([$this->refeicao => 30000], $this->limites('2027-07'));
        $this->assertSame([$this->refeicao => 45000], $this->limites('2027-08'));
        $this->assertSame([$this->refeicao => 45000], $this->limites('2028-02'));
    }

    public function testMudarNaoAlteraOsMesesQueJaPassaram(): void
    {
        $this->definir('300,00', '2027-03', '2027-03-10');

        $this->assertSame([], $this->definir('500,00', '2027-05'));

        $this->assertSame([$this->refeicao => 30000], $this->limites('2027-04'));
        $this->assertSame([$this->refeicao => 50000], $this->limites('2027-05'));
    }

    public function testNoMesmoMesTrocaEmVezDeRepetir(): void
    {
        $this->definir('300,00');
        $this->definir('350,00');

        $this->assertSame([$this->refeicao => 35000], $this->limites('2027-05'));
        $this->assertSame(1, $this->contar('orcamentos'));
    }

    public function testVazioDeixaSemLimiteDaliEmDiante(): void
    {
        $this->definir('300,00', '2027-04', '2027-04-10');

        $this->assertSame([], $this->definir('  '));

        $this->assertSame([$this->refeicao => 30000], $this->limites('2027-04'));
        $this->assertSame([], $this->limites('2027-05'));
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function invalidos(): array
    {
        $valor = 'Informe um valor maior que zero ou deixe vazio para ficar sem teto.';
        $mes = 'Escolha um mês da lista.';

        return [
            'zero' => ['0,00', '2027-05', 'valor', $valor],
            'negativo' => ['-10', '2027-05', 'valor', $valor],
            'texto' => ['muito', '2027-05', 'valor', $valor],
            'mês que passou' => ['100', '2027-04', 'a_partir_de', $mes],
            'longe demais' => ['100', '2028-05', 'a_partir_de', $mes],
            'mês inválido' => ['100', 'maio', 'a_partir_de', $mes],
        ];
    }

    #[DataProvider('invalidos')]
    public function testInvalidoNaoSalvaEDizPorQue(string $valor, string $mes, string $campo, string $mensagem): void
    {
        $this->assertSame([$campo => [$mensagem]], $this->definir($valor, $mes));
        $this->assertSame(0, $this->contar('orcamentos'));
    }

    public function testCampoQueNaoETextoNaoQuebra(): void
    {
        $orcamento = (new DefinirLimite(new Date('2027-05-14')))->definir($this->refeicao, ['valor' => ['x'], 'a_partir_de' => ['y']]);

        $this->assertSame(['valor', 'a_partir_de'], array_keys($orcamento->getErrors()));
    }

    public function testAntesDoSistemaComecarOsMesesSaemDeJaneiroDe2027(): void
    {
        $meses = DefinirLimite::meses(new Date('2026-12-21'));

        $this->assertCount(12, $meses);
        $this->assertSame(['2027-01', 'Janeiro de 2027'], [array_key_first($meses), current($meses)]);
        $this->assertSame('2028-04', array_key_last(DefinirLimite::meses(new Date('2027-05-31'))));
    }

    public function testSoCategoriaDeGastoAtivaDoPerfil(): void
    {
        $perfil = $this->ids['perfil_pessoal'];
        $outras = [
            'arquivada' => $arquivada = $this->inserir('categorias', ['perfil_id' => $perfil, 'grupo' => 'gasto', 'nome' => 'Arquivada', 'arquivada_em' => '2027-05-01 10:00:00']),
            'subcategoria de arquivada' => $this->inserir('categorias', ['perfil_id' => $perfil, 'grupo' => 'gasto', 'categoria_pai_id' => $arquivada, 'nome' => 'Sub']),
            'entrada' => $this->ids['categoria_salario'],
            'da empresa' => $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Da empresa']),
        ];
        foreach ($outras as $qual => $id) {
            try {
                (new DefinirLimite(new Date('2027-05-14')))->definir($id, ['valor' => '10', 'a_partir_de' => '2027-05']);
                $this->fail("$qual não aceita limite");
            } catch (RecordNotFoundException) {
                $this->assertSame(0, $this->contar('orcamentos'), $qual);
            }
        }
    }

    public function testMudancasFuturasDaCategoria(): void
    {
        $this->definir('300,00');
        $this->definir('450,00', '2027-08');
        $this->definir('', '2027-10');

        $futuras = (new LimitesDoOrcamento())->mudancasDepoisDe($this->refeicao, new Date('2027-05-01'));

        $this->assertSame([['2027-08', 45000], ['2027-10', null]], array_map(
            fn(array $mudanca): array => [$mudanca['mes']->format('Y-m'), $mudanca['limite']],
            $futuras,
        ));
    }

    public function testApagarACategoriaLevaOsLimites(): void
    {
        $this->definir('300,00');

        (new CadastrarCategoria())->apagar($this->refeicao);

        $this->assertSame(0, $this->contar('orcamentos'));
    }

    public function testSubcategoriaAceitaLimite(): void
    {
        $sub = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'categoria_pai_id' => $this->refeicao, 'nome' => 'Sub']);

        $limite = (new DefinirLimite(new Date('2027-05-14')))->definir($sub, ['valor' => '200,00', 'a_partir_de' => '2027-05']);

        $this->assertSame([], $limite->getErrors());
        $this->assertSame([$sub => 20000], $this->limites('2027-05'));
    }

    public function testTodosDeUmaVezSoMudaOQueFoiMexido(): void
    {
        $this->definir('300,00', '2027-03', '2027-03-10');
        $outra = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Outra']);
        $vazia = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Vazia']);

        $erros = (new DefinirLimite(new Date('2027-05-14')))->todos([$this->refeicao => '300,00', $outra => '120,50', $vazia => '']);

        $this->assertSame(['tetos' => [], 'faturas' => [], 'investimentos' => []], $erros);
        $this->assertSame([$this->refeicao => 30000, $outra => 12050], $this->limites('2027-05'));
        // O que ficou igual e o vazio que já não tinha teto não ganham registro.
        $this->assertSame(2, $this->contar('orcamentos'));

        (new DefinirLimite(new Date('2027-05-14')))->todos([$this->refeicao => '', $outra => '120,50']);
        $this->assertSame([$outra => 12050], $this->limites('2027-05'));
        $this->assertSame([$this->refeicao => 30000], $this->limites('2027-04'));
    }

    public function testComUmErroNenhumTetoMuda(): void
    {
        $outra = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Outra']);

        $erros = (new DefinirLimite(new Date('2027-05-14')))->todos([$this->refeicao => '300,00', $outra => 'abc']);

        $this->assertSame([$outra => 'Informe um valor maior que zero ou deixe vazio para ficar sem teto.'], $erros['tetos']);
        $this->assertSame([], $this->limites('2027-05'));
    }

    public function testTetoDaFaturaJuntoComOsDasCategorias(): void
    {
        $perfil = $this->ids['perfil_pessoal'];
        $conta = $this->inserir('contas', ['perfil_id' => $perfil, 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        // Sem a conta que paga, que o teto não muda nem confere.
        $cartao = $this->inserir('cartoes', ['perfil_id' => $perfil, 'conta_id' => $conta, 'limite_centavos' => 90000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
        $acao = new DefinirLimite(new Date('2027-05-14'));
        $teto = fn(): ?int => (new CadastrarCartao())->buscar($cartao)->meta_fatura_centavos;

        $this->assertSame(['tetos' => [], 'faturas' => [], 'investimentos' => []], $acao->todos([$this->refeicao => '300,00'], [$cartao => '700,00']));
        $this->assertSame([70000, [$this->refeicao => 30000]], [$teto(), $this->limites('2027-05')]);

        // Com um erro, de um lado ou do outro, nenhum muda.
        $erros = $acao->todos([$this->refeicao => '400,00'], [$cartao => 'dez']);
        $this->assertSame([$cartao => 'Informe um valor maior que zero ou deixe vazio para ficar sem teto.'], $erros['faturas']);
        $acao->todos([$this->refeicao => 'abc'], [$cartao => '800,00']);
        $this->assertSame([70000, [$this->refeicao => 30000]], [$teto(), $this->limites('2027-05')]);

        $acao->todos([], [$cartao => '']);
        $this->assertNull($teto());
    }
}
