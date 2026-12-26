<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarConta;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Movimentações em /pessoal/movimentacoes (HU-11): a lista por dia, os filtros, o resumo e os
 * estados vazios. Dados fictícios.
 */
class MovimentacoesControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/movimentacoes';

    private ?Chronos $antes = null;

    private int $envio = 700;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->conexao->update('contas', ['nome' => 'Mãe'], ['id' => $this->ids['conta_mae']]);
        $this->conexao->update('categorias', ['nome' => 'Restaurantes', 'icone' => 'fork-knife', 'cor' => 'rosa'], ['id' => $this->ids['categoria_refeicao']]);
        $this->conexao->update('categorias', ['nome' => 'Salário'], ['id' => $this->ids['categoria_salario']]);
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    private function gasto(int $centavos, string $data, ?string $descricao = null): int
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $id = (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date($data),
            'descricao' => $descricao,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
        PerfilAberto::limpar();

        return $id;
    }

    private function movimentos(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $movimentar = new MovimentarConta(new GravarLancamento(new Date('2027-05-14')));
        $base = ['descricao' => null, 'categoria_id' => null, 'pessoa_id' => null];
        $movimentar->entrada(['valor_centavos' => 500000, 'data' => new Date('2027-05-05'), 'conta_id' => $this->ids['conta_inter'], 'categoria_id' => $this->ids['categoria_salario'], 'chave_envio' => self::chave($this->envio++)] + $base);
        $movimentar->entrada(['valor_centavos' => 30000, 'data' => new Date('2027-05-11'), 'conta_id' => $this->ids['conta_bradesco'], 'pessoa_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave($this->envio++)] + $base);
        $movimentar->retirada(['valor_centavos' => 10000, 'data' => new Date('2027-05-12'), 'conta_id' => $this->ids['conta_bradesco'], 'destino_id' => $this->ids['conta_mae'], 'pessoa_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave($this->envio++)] + $base);
        PerfilAberto::limpar();
    }

    public function testListaPorDiaDoMaisNovo(): void
    {
        $this->movimentos();
        $this->gasto(8200, '2027-05-10', 'Jantar');

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Movimentações'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Maio de 2027'], $this->textos($this->pagina(), "//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(
            ['12 de maio, quarta', '11 de maio, terça', '10 de maio, segunda', '5 de maio, quarta'],
            $this->textos($this->pagina(), "//*[contains(@class,'movimentacoes__dia')]/h2"),
        );
        $this->assertSame(
            ['Retirada de Mãe', 'Depósito de Mãe', 'Restaurantes', 'Salário'],
            $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__titulo')]"),
        );
        $this->assertSame(
            ['− R$ 100,00', '+ R$ 300,00', '− R$ 82,00', '+ R$ 5.000,00'],
            $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__valor ') or @class='movimentacao__valor']"),
        );
        // O que entra em verde e o que sai em vermelho.
        $this->assertSame(['+ R$ 300,00', '+ R$ 5.000,00'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__valor valor--entrada')]"));
        $this->assertSame(['− R$ 100,00', '− R$ 82,00'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__valor valor--saida')]"));
        // O resumo usa as mesmas cores da lista.
        $this->assertCount(1, $this->nos($this->pagina(), "//dl[@class='resumo']/div[dt='Receitas']/dd[contains(@class,'valor--entrada')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//dl[@class='resumo']/div[dt='Suas despesas']/dd[contains(@class,'valor--saida')]"));
        $this->assertSame(['Gasto. Jantar'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__detalhe')][contains(.,'Jantar')]"));
    }

    /**
     * A aplicação em amarelo, como na planilha do Victor; o resgate segue sem cor. No extrato da
     * conta ela tem o sinal, porque saiu dali, e a mesma cor.
     */
    public function testAplicacaoEmAmarelo(): void
    {
        $perfil = $this->ids['perfil_pessoal'];
        $conta = $this->inserir('contas', ['perfil_id' => $perfil, 'tipo' => 'investimento', 'nome' => 'Reserva de exemplo']);
        $investimento = $this->inserir('investimentos', ['perfil_id' => $perfil, 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia']);
        PerfilAberto::definir($perfil);
        $acao = new AplicarOuResgatar(new GravarLancamento(new Date('2027-05-14')), new Date('2027-05-14'));
        $dados = ['descricao' => null, 'conta_id' => $this->ids['conta_inter'], 'investimento_id' => $investimento];
        $acao->aplicar(['valor_centavos' => 20000, 'data' => new Date('2027-05-10'), 'chave_envio' => self::chave($this->envio++)] + $dados);
        $acao->resgatar(['valor_centavos' => 5000, 'data' => new Date('2027-05-12'), 'chave_envio' => self::chave($this->envio++)] + $dados);
        PerfilAberto::limpar();
        $amarelo = "//*[contains(@class,'movimentacao__valor valor--aplicacao')]";

        $this->get(self::ENDERECO);
        $this->assertSame(['R$ 50,00', 'R$ 200,00'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__valor')]"));
        $this->assertSame(['R$ 200,00'], $this->textos($this->pagina(), $amarelo));
        // Sem receita, investir 150 deixa faltando 150, à vista no resumo.
        $this->assertNotSame([], $this->nos($this->pagina(), "//span[contains(@class,'linha__icone--investimento')]/i[contains(@class,'ph-piggy-bank')]"), 'Investimento em amarelo, como nas outras telas.');
        $this->assertSame(['Receitas', 'Suas despesas', 'Investido', 'Faltou'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__rotulo')]"));
        $this->assertSame(['R$ 0,00', 'R$ 0,00', 'R$ 150,00', 'R$ 150,00'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__valor')]"));
        $this->assertStringContainsString('menos o que você investiu', $this->pagina());

        $this->get('/pessoal/contas-bancarias/' . $this->ids['conta_inter'] . '/extrato');
        $this->assertSame(['− R$ 200,00'], $this->textos($this->pagina(), $amarelo));
        $this->assertSame([], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__valor valor--saida')]"));
    }

    public function testResumoSeparaRetiradaDeGasto(): void
    {
        $this->movimentos();
        $this->gasto(8200, '2027-05-10');

        $this->get(self::ENDERECO);

        // Sem conta escolhida, as retiradas da Mãe não aparecem no resumo (HU-26).
        $this->assertSame(['Receitas', 'Suas despesas', 'Sobra'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__rotulo')]"));
        $this->assertSame(['R$ 5.000,00', 'R$ 82,00', 'R$ 4.918,00'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__valor')]"));
    }

    public function testRetiradasDaPessoaSoNaContaQueGuardaODinheiro(): void
    {
        $this->conexao->update('contas', ['guardado_em_conta_id' => $this->ids['conta_bradesco']], ['id' => $this->ids['conta_mae']]);
        $this->movimentos();

        $this->get(self::ENDERECO . '?conta=' . $this->ids['conta_bradesco']);
        $this->assertSame(['Receitas', 'Suas despesas', 'Retiradas de Mãe', 'Sobra'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__rotulo')]"));
        $this->assertSame(['R$ 0,00', 'R$ 0,00', 'R$ 100,00', 'R$ 0,00'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__valor')]"));

        $this->get(self::ENDERECO . '?conta=' . $this->ids['conta_inter']);
        $this->assertSame(['Receitas', 'Suas despesas', 'Sobra'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__rotulo')]"));
    }

    public function testFiltrosDePeriodoCategoriaEBusca(): void
    {
        $this->gasto(8200, '2027-05-10', 'Jantar');
        $this->gasto(1500, '2027-03-02', 'Lanche');

        $this->get(self::ENDERECO . '?periodo=2027&categoria=' . $this->ids['categoria_refeicao']);

        $this->assertSame(['Restaurantes', 'Restaurantes'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__titulo')]"));
        $this->assertSame(['Só Restaurantes, ano de 2027'], $this->textos($this->pagina(), "//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Gasto no período', 'Média por mês'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__rotulo')]"));
        $this->assertSame(['R$ 97,00', 'R$ 19,40'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__valor')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::ENDERECO . "'][contains(.,'Limpar filtro')]"));
        $this->assertSame('2027', $this->nos($this->pagina(), "//select[@name='periodo']/option[@selected]")[0]->getAttribute('value'));

        $this->get(self::ENDERECO . '?periodo=2027&busca=lanche');
        $this->assertSame(['Gasto. Lanche'], $this->textos($this->pagina(), "//*[contains(@class,'movimentacao__detalhe')]"));
    }

    public function testBuscaMostraSoOTotalEncontradoSemSobra(): void
    {
        $this->gasto(8200, '2027-05-10', 'Jantar');
        $this->gasto(1500, '2027-05-02', 'Lanche');

        $this->get(self::ENDERECO . '?busca=lanche');
        $this->assertSame(['Suas despesas'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__rotulo')]"));
        $this->assertSame(['R$ 15,00'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__valor')]"));
        $this->assertStringNotContainsString('A sobra é', $this->pagina());

        $this->get(self::ENDERECO . '?busca=xyz');
        $this->assertCount(0, $this->nos($this->pagina(), "//*[@aria-label='Resumo do período']"));
    }

    public function testExcluidoNaoAparece(): void
    {
        $id = $this->gasto(8200, '2027-05-10', 'Jantar');
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-05-14')))->excluir($id, 1);
        $this->gasto(1000, '2027-05-11', 'Café');

        $this->get(self::ENDERECO);

        $this->assertStringNotContainsString('Jantar', $this->pagina());
        $this->assertSame(['R$ 0,00', 'R$ 10,00', 'R$ 10,00'], $this->textos($this->pagina(), "//*[contains(@class,'resumo__valor')]"));
    }

    public function testSemNenhumaConvidaParaLancar(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertStringContainsString('Nenhuma movimentação ainda', $this->pagina());
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'estado-vazio')]//a[@href='/pessoal/lancar']"));
    }

    public function testFiltroSemResultadoDizQueNadaFoiEncontrado(): void
    {
        $this->gasto(8200, '2027-05-10', 'Jantar');

        $this->get(self::ENDERECO . '?busca=xyz');

        $this->assertStringContainsString('Nada encontrado com esses filtros.', $this->pagina());
        $this->assertStringNotContainsString('Nenhuma movimentação ainda', $this->pagina());
    }

    public function testListaLongaCarregaPorPartes(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $this->gasto(100 + $i, '2027-05-10');
        }

        $this->get(self::ENDERECO . '?busca=');
        $this->assertCount(50, $this->nos($this->pagina(), "//*[contains(@class,'movimentacao__titulo')]"));
        $mais = $this->nos($this->pagina(), "//a[contains(.,'Carregar mais')]");
        $this->assertCount(1, $mais);

        $this->get(html_entity_decode($mais[0]->getAttribute('href')));
        $this->assertCount(55, $this->nos($this->pagina(), "//*[contains(@class,'movimentacao__titulo')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//a[contains(.,'Carregar mais')]"));
    }

    public function testDescricaoEscapada(): void
    {
        $this->gasto(100, '2027-05-10', '<b>x</b>');

        $this->get(self::ENDERECO);

        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $this->pagina());
        $this->assertStringNotContainsString('<b>x</b>', $this->pagina());
    }

    public function testMovimentacoesAcesaNoMenu(): void
    {
        $this->get(self::ENDERECO);

        $this->assertSame(['Movimentações'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame(['Movimentos'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
    }
}
