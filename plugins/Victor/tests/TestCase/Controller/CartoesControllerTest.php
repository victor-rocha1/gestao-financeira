<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Cartões em /pessoal/cartoes: a lista, o cadastro, a edição e o arquivamento (HU-15); o
 * cartão, as faturas e a conferência com o banco (HU-17). Hoje é 14 de maio de 2027. Dados
 * fictícios.
 */
class CartoesControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/cartoes';

    private ?Chronos $antes = null;

    private int $envio = 80;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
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

    /**
     * O texto de cada nó com os espaços juntados: "Maio R$ 599,10 Fechada".
     *
     * @return list<string>
     */
    protected function textos(string $html, string $xpath): array
    {
        return array_map(fn($no): string => trim((string)preg_replace('/\s+/u', ' ', $no->textContent)), $this->nos($html, $xpath));
    }

    /**
     * O nome de cada aba (o aria-label: no celular a aba mostra um nome curto).
     *
     * @return list<string>
     */
    private function abas(string $xpath = ''): array
    {
        return array_map(fn($no): string => $no->getAttribute('aria-label'), $this->nos($this->pagina(), "//nav[contains(@class,'abas')]/a$xpath"));
    }

    /**
     * @return array<string, string>
     */
    private function formulario(array $troca = []): array
    {
        return $troca + [
            'nome' => 'Cartão de exemplo',
            'banco' => 'inter',
            'limite' => '1.500,00',
            'dia_fechamento' => '8',
            'dia_vencimento' => '16',
            'conta_pagamento_id' => (string)$this->ids['conta_inter'],
        ];
    }

    private function criarCartao(string $nome = 'Cartão de exemplo', string $perfil = 'perfil_pessoal'): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids[$perfil], 'tipo' => 'cartao', 'nome' => $nome, 'banco' => 'inter']);

        return $this->inserir('cartoes', [
            'perfil_id' => $this->ids[$perfil],
            'conta_id' => $conta,
            'conta_pagamento_id' => $perfil === 'perfil_pessoal' ? $this->ids['conta_inter'] : null,
            'limite_centavos' => 150000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
    }

    public function testSemCartaoConvidaACadastrar(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Cartões'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Nenhum cartão ainda'], $this->textos($this->pagina(), "//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]//a[@href='/pessoal/cartoes/novo']"));
    }

    private function comprar(int $cartao, int $centavos, string $data, int $parcelas = 1, ?string $descricao = null, ?int $categoria = null): int
    {
        return (new LancarCompraNoCartao(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $categoria ?? $this->ids['categoria_refeicao'],
            'cartao_id' => $cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => $descricao,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    /**
     * Livros em 12 de abril e mercado em 5 de maio caem na fatura de maio (fechou dia 8); o
     * lanche de 10 de maio cai na de junho.
     *
     * @return array<string, int>
     */
    private function cenario(int $cartao): array
    {
        $mercado = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Mercado', 'icone' => 'shopping-cart', 'cor' => 'verde']);

        return [
            'livros' => $this->comprar($cartao, 18640, '2027-04-12'),
            'mercado' => $this->comprar($cartao, 41270, '2027-05-05', 1, 'Compra do mês', $mercado),
            'lanche' => $this->comprar($cartao, 8200, '2027-05-10'),
        ];
    }

    public function testListaOsCartoesComComprasDoMesEFaturas(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);
        $this->criarCartao('Cartão da empresa', 'perfil_vr');

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Cartões', 'Fatura Cartão de exemplo', 'Parceladas'], $this->abas());
        $this->assertSame(['Cartões'], $this->abas("[@aria-current='page']"));
        $this->assertCount(1, $this->nos($pagina, "//nav[contains(@class,'abas')]/a[@href='/pessoal/cartoes/$id/faturas/2027-05']"));
        $this->assertSame(['Cartão de exemplo'], $this->textos($pagina, "//*[contains(@class,'cartao-painel__nome')]"));
        $this->assertCount(1, $this->nos($pagina, "//a[@href='/pessoal/cartoes/$id'][contains(@class,'cartao-painel__cabecalho')]"));
        $this->assertSame(['R$ 494,70'], $this->textos($pagina, "//*[contains(@class,'cartao-painel__total')]"));
        $this->assertSame(['em compras em maio'], $this->textos($pagina, "//*[contains(@class,'cartao-painel__legenda')]"));
        $this->assertSame(
            ['Mercado R$ 412,70', 'Categoria refeicao R$ 82,00'],
            $this->textos($pagina, "//*[contains(concat(' ',@class,' '),' cartao-painel__categoria ')]"),
        );
        $this->assertSame(
            ['Fatura de maio, vence em 16 de maio R$ 599,10 Fechada', 'Fatura de junho, vence em 16 de junho R$ 82,00 Aberta'],
            $this->textos($pagina, "//a[contains(@class,'cartao-painel__fatura')]"),
        );
        $this->assertCount(1, $this->nos($pagina, "//a[@href='/pessoal/cartoes/$id/faturas/2027-06']"));
        $this->assertCount(1, $this->nos($pagina, "//a[@href='/pessoal/cartoes/novo']"));
        $this->assertResponseNotContains('Cartão da empresa');
    }

    public function testCartaoSemComprasNoMes(): void
    {
        $this->criarCartao();

        $this->get(self::ENDERECO);

        $this->assertSame(['R$ 0,00'], $this->textos($this->pagina(), "//*[contains(@class,'cartao-painel__total')]"));
        $this->assertSame(['Nenhuma compra em maio.'], $this->textos($this->pagina(), "//*[contains(@class,'cartao-painel__nada')]"));
    }

    public function testCartaoMostraDiasLimiteCategoriasEAno(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);

        $this->get(self::ENDERECO . "/$id");

        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Cartão de exemplo'], $this->textos($pagina, '//h1'));
        $this->assertSame(['Cartões'], $this->textos($pagina, MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertCount(1, $this->nos($pagina, "//a[contains(@class,'topo__voltar')][@href='/pessoal/cartoes']"));
        $this->assertSame(['Fecha todo dia 8', 'Vence todo dia 16'], $this->textos($pagina, "//*[contains(concat(' ',@class,' '),' cartao-detalhe__dia ')]"));
        $this->assertSame(['Ver fatura de maio'], $this->textos($pagina, "//a[@href='/pessoal/cartoes/$id/faturas/2027-05']"));
        $this->assertSame(['Ver fatura aberta, de junho'], $this->textos($pagina, "//a[@href='/pessoal/cartoes/$id/faturas/2027-06']"));
        $this->assertSame([], $this->nos($pagina, "//section[@aria-labelledby='limite-titulo']//*[contains(@class,'secao__descricao')]"));
        $this->assertSame(['Limite de R$ 1.500,00'], $this->textos($pagina, "//h2[@id='limite-titulo']"));
        $this->assertSame(
            ['Faturas fechadas, a pagar R$ 599,10', 'Fatura de junho, aberta R$ 82,00', 'Próximas faturas R$ 0,00', 'Disponível R$ 818,90'],
            $this->textos($pagina, "//section[@aria-labelledby='limite-titulo']//*[contains(@class,'resumo__item')]"),
        );
        // Cada valor com a chave da sua parte na barra.
        $this->assertSame(
            ['chave chave--pendentes', 'chave chave--inter', 'chave chave--inter chave--previsto', 'chave chave--vazia'],
            array_map(fn($no): string => $no->getAttribute('class'), $this->nos($pagina, "//section[@aria-labelledby='limite-titulo']//*[contains(@class,'chave')]")),
        );
        $this->assertSame(['Compras de maio por categoria'], $this->textos($pagina, "//h2[@id='categorias-titulo']"));
        $this->assertSame(['Mercado', 'Categoria refeicao'], $this->textos($pagina, "//section[@aria-labelledby='categorias-titulo']//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Faturas de 2027'], $this->textos($pagina, "//h2[@id='ano-titulo']"));
        $this->assertSame(
            ['0 Jan', '0 Fev', '0 Mar', '0 Abr', '599 Mai', '82 Jun'],
            $this->textos($pagina, "//*[contains(@class,'grafico-ano__mes')]"),
        );
        $this->assertCount(1, $this->nos($pagina, "//a[@href='/pessoal/cartoes/$id/editar']"));
    }

    public function testFaturaMostraMesesComprasEResumo(): void
    {
        $id = $this->criarCartao();
        $compras = $this->cenario($id);

        $this->get(self::ENDERECO . "/$id/faturas/2027-05");

        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Fatura de maio'], $this->textos($pagina, '//h1'));
        $this->assertSame(['Fatura Cartão de exemplo'], $this->abas("[@aria-current='page']"));
        $this->assertSame(
            ['Maio R$ 599,10 Fechada', 'Junho R$ 82,00 Aberta'],
            $this->textos($pagina, "//*[contains(@class,'faixa-faturas')]//a"),
        );
        $this->assertSame(['Maio R$ 599,10 Fechada'], $this->textos($pagina, "//*[contains(@class,'faixa-faturas')]//a[@aria-current='page']"));
        $this->assertCount(1, $this->nos($pagina, "//*[contains(@class,'faixa-faturas')]//a[@href='/pessoal/cartoes/$id/faturas/2027-06']"));
        $this->assertSame(['Compras, R$ 599,10'], $this->textos($pagina, "//h2[@id='compras-titulo']"));
        $this->assertSame(['Mercado', 'Categoria refeicao'], $this->textos($pagina, "//*[contains(@class,'movimentacao__titulo')]"));
        $this->assertSame(['5 de maio. Compra do mês', '12 de abril'], $this->textos($pagina, "//*[contains(@class,'movimentacao__detalhe')]"));
        $this->assertCount(1, $this->nos($pagina, "//a[@href='/pessoal/cartoes/$id/faturas/2027-05/compras/{$compras['mercado']}']"));
        $this->assertSame(['R$ 599,10'], $this->textos($pagina, "//*[contains(@class,'fatura__total')]"));
        $this->assertSame(
            ['Fechou em 8 de maio', 'Vence em 16 de maio', 'Débito na Conta inter'],
            $this->textos($pagina, "//section[@aria-labelledby='resumo-titulo']//*[contains(concat(' ',@class,' '),' linha ')]"),
        );
    }

    public function testFaturaSemCompras(): void
    {
        $id = $this->criarCartao();

        $this->get(self::ENDERECO . "/$id/faturas/2027-06");

        $this->assertResponseOk();
        $this->assertSame(['Fatura de junho'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Nenhuma compra nesta fatura.'], $this->textos($this->pagina(), "//*[contains(@class,'extrato__nada')]"));
        $this->assertSame(['Fecha em 8 de junho', 'Vence em 16 de junho', 'Débito na Conta inter'], $this->textos($this->pagina(), "//section[@aria-labelledby='resumo-titulo']//*[contains(concat(' ',@class,' '),' linha ')]"));
    }

    /**
     * HU-36 (A1): a navegação vai da primeira fatura com compra até a última com parcela. Os
     * livros caem na fatura de maio; a TV em 3x, nas de junho, julho e agosto.
     */
    public function testNavegacaoVaiDaPrimeiraCompraAteAUltimaParcela(): void
    {
        $id = $this->criarCartao();
        $this->comprar($id, 18640, '2027-04-12');
        $this->comprar($id, 30000, '2027-05-10', 3);

        $this->get(self::ENDERECO . "/$id/faturas/2027-07");

        $this->assertResponseOk();
        $this->assertSame(
            ['Maio', 'Junho', 'Julho', 'Agosto'],
            $this->textos($this->pagina(), "//*[contains(@class,'faixa-faturas__nome')]"),
        );
        $this->assertSame(['Maio'], $this->textos($this->pagina(), "//li[contains(@class,'faixa-faturas__item--longe')]//*[contains(@class,'faixa-faturas__nome')]"));
        foreach (['2017-01' => '2027-05', '2027-04' => '2027-05', '2027-09' => '2027-08', '2037-12' => '2027-08'] as $pedido => $vai) {
            $this->get(self::ENDERECO . "/$id/faturas/$pedido");
            $this->assertRedirect(self::ENDERECO . "/$id/faturas/$vai", $pedido);
        }
        $this->post(self::ENDERECO . "/$id/faturas/2027-12/conferir", ['total' => '10,00']);
        $this->assertResponseCode(404);
    }

    /**
     * Sem compra, a navegação vai da fatura do mês do cadastro até a aberta.
     */
    public function testSemCompraVaiDoCadastroAteAAberta(): void
    {
        $id = $this->criarCartao();
        $this->conexao->update('cartoes', ['created_at' => '2027-03-02 12:00:00'], ['id' => $id]);

        $this->get(self::ENDERECO . "/$id/faturas/2027-06");

        $this->assertResponseOk();
        $this->assertSame(
            ['Abril', 'Maio', 'Junho'],
            $this->textos($this->pagina(), "//*[contains(@class,'faixa-faturas__nome')]"),
        );
        $this->get(self::ENDERECO . "/$id/faturas/2027-02");
        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-03");
        $this->get(self::ENDERECO . "/$id/faturas/2027-07");
        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-06");
    }

    public function testConferirComOBanco(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);
        $fatura = self::ENDERECO . "/$id/faturas/2027-05";

        $this->get($fatura);
        $this->assertSame([], $this->textos($this->pagina(), "//*[contains(@class,'conferir__resultado')]"));

        $this->post("$fatura/conferir", ['total' => '599,10']);
        $this->assertRedirect($fatura);
        $this->get($fatura);
        $this->assertSame(['599,10'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='total']")));
        $this->assertSame(['Os valores batem Nenhuma diferença encontrada.'], $this->textos($this->pagina(), "//*[contains(@class,'conferir__resultado')]"));

        $this->post("$fatura/conferir", ['total' => '600,00']);
        $this->get($fatura);
        $this->assertSame(['Os valores não batem O banco mostra R$ 0,90 a mais que aqui.'], $this->textos($this->pagina(), "//*[contains(@class,'conferir__resultado')]"));

        $this->post("$fatura/conferir", ['total' => '500,00']);
        $this->get($fatura);
        $this->assertSame(['Os valores não batem O banco mostra R$ 99,10 a menos que aqui.'], $this->textos($this->pagina(), "//*[contains(@class,'conferir__resultado')]"));

        $this->post("$fatura/conferir", ['total' => 'abc']);
        $this->assertRedirect($fatura);
        $this->assertFlashMessage('Informe o total como está no aplicativo do banco, por exemplo 1.321,00.');
    }

    public function testFaturaComOQueFaltaTemOBotaoDePagar(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);

        $this->get(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertSame(['Pagar fatura'], $this->textos($this->pagina(), "//a[@href='/pessoal/cartoes/$id/faturas/2027-05/pagar']"));

        $this->get(self::ENDERECO . "/$id/faturas/2027-07");
        $this->assertSame([], $this->nos($this->pagina(), "//a[contains(@href,'/pagar')]"));
    }

    public function testPagarAFaturaToda(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);
        $juros = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Juros e taxas']);
        $pagar = self::ENDERECO . "/$id/faturas/2027-05/pagar";

        $this->get($pagar);
        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Pagar fatura de maio'], $this->textos($pagina, '//h1'));
        $this->assertCount(1, $this->nos($pagina, "//a[contains(@class,'topo__voltar')][@href='/pessoal/cartoes/$id/faturas/2027-05']"));
        $this->assertSame(['Falta pagar R$ 599,10, vence em 16 de maio.'], $this->textos($pagina, "//*[contains(@class,'pagar__falta')]"));
        $this->assertSame(['599,10'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//input[@name='valor']")));
        $this->assertSame([(string)$this->ids['conta_inter']], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//select[@name='conta_id']/option[@selected]")));
        $this->assertSame(['2027-05-14'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//input[@name='data']")));
        $this->assertSame([(string)$juros], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//select[@name='juros_categoria_id']//option[@selected]")));
        $chave = $this->nos($pagina, "//input[@name='chave_envio']")[0]->getAttribute('value');

        $this->post($pagar, ['valor' => '599,10', 'conta_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14', 'juros' => '', 'juros_categoria_id' => (string)$juros, 'chave_envio' => $chave]);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertFlashMessage('Fatura de maio paga com R$ 599,10.');
        $this->assertSame(-59910, $this->saldo('inter'));
        $this->get(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertSame(['Maio R$ 599,10 Paga'], $this->textos($this->pagina(), "//*[contains(@class,'faixa-faturas')]//a[@aria-current='page']"));
        $this->assertContains('Pago R$ 599,10', $this->textos($this->pagina(), "//section[@aria-labelledby='resumo-titulo']//*[contains(concat(' ',@class,' '),' linha ')]"));
        $this->assertSame([], $this->nos($this->pagina(), "//a[contains(@href,'/pagar')]"));
    }

    public function testPagarParteComJuros(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);
        $juros = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Juros e taxas']);

        $this->post(self::ENDERECO . "/$id/faturas/2027-05/pagar", [
            'valor' => '400,00',
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
            'juros' => '12,50',
            'juros_categoria_id' => (string)$juros,
            'chave_envio' => self::chave(700),
        ]);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertFlashMessage('Fatura de maio paga com R$ 400,00. R$ 199,10 passaram para a fatura de junho, com R$ 12,50 de juros.');
        $this->get(self::ENDERECO . "/$id/faturas/2027-06");
        $this->assertSame(['Junho R$ 293,60 Aberta'], $this->textos($this->pagina(), "//*[contains(@class,'faixa-faturas')]//a[@aria-current='page']"));
        $this->assertSame(['Maio R$ 599,10 Parcial'], $this->textos($this->pagina(), "//*[contains(@class,'faixa-faturas')]//a[@href='/pessoal/cartoes/$id/faturas/2027-05']"));
        // O restante e os juros não são compras: abrem como movimentação (HU-12), não na gaveta da compra (HU-20).
        $pagamento = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'pagamento_fatura'")->fetchColumn(0);
        $this->assertCount(2, $this->nos($this->pagina(), "//a[@href='/pessoal/movimentacoes/$pagamento']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@href,'/compras/')]"));
    }

    public function testPagamentoComErroFicaNaTela(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);
        $pagar = self::ENDERECO . "/$id/faturas/2027-05/pagar";

        $this->post($pagar, ['valor' => '700,00', 'conta_id' => '', 'data' => '2027-05-14', 'juros' => '', 'juros_categoria_id' => '', 'chave_envio' => self::chave(701)]);

        $this->assertResponseOk();
        $this->assertSame(
            ['Maior que o que falta pagar: R$ 599,10.', 'Escolha a conta que paga a fatura.'],
            $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"),
        );
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testFaturaSemNadaAPagarVoltaParaAFatura(): void
    {
        $id = $this->criarCartao();

        $this->get(self::ENDERECO . "/$id/faturas/2027-07/pagar");

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-07");
        $this->assertFlashMessage('Esta fatura não tem nada a pagar.');
    }

    /**
     * Geladeira em 6x de R$ 100,00 em 20 de janeiro: faturas de fevereiro a julho. Hoje (14/05)
     * a fatura aberta é a de junho; fevereiro a maio estão travadas.
     *
     * @return array{0: int, 1: int, 2: int} O cartão, a compra e a categoria.
     */
    private function geladeira(): array
    {
        $id = $this->criarCartao();
        $casa = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Coisas de casa', 'icone' => 'house', 'cor' => 'laranja']);

        return [$id, $this->comprar($id, 60000, '2027-01-20', 6, 'Geladeira', $casa), $casa];
    }

    public function testCompraAbreNaGavetaDaFatura(): void
    {
        [$id, $compra] = $this->geladeira();
        $endereco = self::ENDERECO . "/$id/faturas/2027-05/compras/$compra";

        $this->get(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='$endereco']"));

        $this->get($endereco);
        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Fatura de maio'], $this->textos($pagina, '//h1'));
        $this->assertSame(['Geladeira'], $this->textos($pagina, "//*[@id='detalhe-compra']//h2"));
        $this->assertSame(['Parcela 4 de 6 na fatura de maio'], $this->textos($pagina, "//*[contains(@class,'compra__parcela')]"));
        $this->assertSame([
            'Valor total R$ 600,00',
            'Comprado em 20 de janeiro de 2027',
            'Categoria Coisas de casa',
            'Falta pagar, com esta R$ 300,00',
            'Última parcela Julho de 2027',
        ], $this->textos($pagina, "//*[@id='detalhe-compra']//dl/div"));
        $this->assertCount(1, $this->nos($pagina, "//*[@id='detalhe-compra']//a[@href='/pessoal/cartoes/parceladas']"));
        $this->assertCount(1, $this->nos($pagina, "//*[@id='detalhe-compra']//a[@href='$endereco/editar']"));
        $this->assertSame(['Excluir esta compra?'], $this->textos($pagina, "//*[@id='confirmar-excluir']//h2"));
        $this->assertSame([
            '4 parcelas em faturas fechadas continuam De fevereiro a maio de 2027.',
            '2 parcelas saem das faturas R$ 100,00 por mês, de junho a julho de 2027.',
        ], $this->textos($pagina, "//*[@id='confirmar-excluir']//*[contains(concat(' ',@class,' '),' aviso-fixo ')]"));
        $this->assertSame(['Manter compra', 'Excluir 2 parcelas'], $this->textos($pagina, "//*[@id='confirmar-excluir']//form//button"));
    }

    public function testEditarCompraMudaSoAsParcelasAbertas(): void
    {
        [$id, $compra, $casa] = $this->geladeira();
        $endereco = self::ENDERECO . "/$id/faturas/2027-05/compras/$compra/editar";

        $this->get($endereco);
        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Editar compra'], $this->textos($pagina, "//*[@id='editar-compra']//h2"));
        $this->assertSame(['600,00'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//input[@name='valor']")));
        $this->assertSame(['5', '6'], array_slice(array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//select[@name='parcelas']/option")), 0, 2));
        $this->assertSame(['6'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($pagina, "//select[@name='parcelas']/option[@selected]")));
        $this->assertSame(
            ['4 parcelas estão em faturas fechadas e não mudam Valor e parcelas novos valem só para as 2 que faltam. Categoria e descrição mudam em todas.'],
            $this->textos($pagina, "//*[@id='editar-compra']//*[contains(concat(' ',@class,' '),' aviso-fixo ')]"),
        );
        $versao = $this->nos($pagina, "//input[@name='versao']")[0]->getAttribute('value');

        $this->post($endereco, ['valor' => '640,00', 'categoria_id' => (string)$casa, 'descricao' => 'Geladeira da cozinha', 'parcelas' => '6', 'versao' => $versao]);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertFlashMessage('Alterações salvas');
        $this->assertSame("/pessoal/lancamentos/$compra/desfazer-edicao", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->get(self::ENDERECO . "/$id/faturas/2027-06");
        $this->assertSame(['Coisas de casa Parcela 5 de 6. Geladeira da cozinha R$ 120,00'], $this->textos($this->pagina(), "//li[contains(@class,'movimentacoes__item')]"));
        $this->get(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertSame(['Coisas de casa Parcela 4 de 6. Geladeira da cozinha R$ 100,00'], $this->textos($this->pagina(), "//li[contains(@class,'movimentacoes__item')]"));
    }

    public function testEditarCompraDeCartaoArquivado(): void
    {
        [$id, $compra, $casa] = $this->geladeira();
        $this->conexao->execute('UPDATE contas SET arquivada_em = ? WHERE id = (SELECT conta_id FROM cartoes WHERE id = ?)', ['2027-05-10 10:00:00', $id]);
        $endereco = self::ENDERECO . "/$id/faturas/2027-05/compras/$compra/editar";

        $this->post($endereco, ['valor' => '600,00', 'categoria_id' => (string)$casa, 'descricao' => 'Geladeira antiga', 'parcelas' => '6', 'versao' => '1']);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertFlashMessage('Alterações salvas');
    }

    public function testEditarCompraRecusadaFicaNaTela(): void
    {
        [$id, $compra, $casa] = $this->geladeira();
        $endereco = self::ENDERECO . "/$id/faturas/2027-05/compras/$compra/editar";

        $this->post($endereco, ['valor' => '600,00', 'categoria_id' => (string)$casa, 'descricao' => '', 'parcelas' => '3', 'versao' => '1']);

        $this->assertResponseOk();
        $this->assertFlashMessage('Escolha pelo menos 5 parcelas: 4 já estão em faturas fechadas.');
        $this->assertSame(['3'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//select[@name='parcelas']/option[@selected]")));
    }

    public function testExcluirCompraTiraSoAsParcelasAbertas(): void
    {
        [$id, $compra] = $this->geladeira();

        $this->post(self::ENDERECO . "/$id/faturas/2027-05/compras/$compra/excluir", ['versao' => '1']);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertFlashMessage('2 parcelas excluídas. As de faturas fechadas continuam.');
        $this->assertSame("/pessoal/lancamentos/$compra/desfazer-edicao", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->get(self::ENDERECO . "/$id/faturas/2027-06");
        $this->assertSame([], $this->nos($this->pagina(), "//li[contains(@class,'movimentacoes__item')]"));
        $this->get(self::ENDERECO . "/$id/faturas/2027-05");
        $this->assertCount(1, $this->nos($this->pagina(), "//li[contains(@class,'movimentacoes__item')]"));
    }

    public function testExcluirCompraSemParcelaFechadaExcluiTudo(): void
    {
        $id = $this->criarCartao();
        $compra = $this->comprar($id, 30000, '2027-05-14', 3);

        $this->get(self::ENDERECO . "/$id/faturas/2027-06/compras/$compra");
        $this->assertSame(['Manter compra', 'Excluir compra'], $this->textos($this->pagina(), "//*[@id='confirmar-excluir']//form//button"));

        $this->post(self::ENDERECO . "/$id/faturas/2027-06/compras/$compra/excluir", ['versao' => '1']);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-06");
        $this->assertFlashMessage('Compra excluída.');
        $this->assertSame("/pessoal/lancamentos/$compra/restaurar", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
    }

    public function testMoverCompraParaOutraFatura(): void
    {
        $id = $this->criarCartao();
        $compra = $this->comprar($id, 30000, '2027-05-14', 1);
        $endereco = self::ENDERECO . "/$id/faturas/2027-06/compras/$compra";

        $this->get($endereco);
        $this->assertSame(['Julho de 2027', 'Agosto de 2027'], $this->textos($this->pagina(), "//form[@action='$endereco/mover']//select[@name='para']/option"));

        $this->post("$endereco/mover", ['versao' => '1', 'para' => '2027-07']);

        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-07");
        $this->assertFlashMessage('Compra movida para a fatura de julho.');
        $this->assertSame("/pessoal/lancamentos/$compra/desfazer-edicao", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->get(self::ENDERECO . "/$id/faturas/2027-07/compras/$compra");
        $this->assertResponseOk();

        // Para a fatura de agora ou uma fechada: recusado, na gaveta da compra.
        $this->post(self::ENDERECO . "/$id/faturas/2027-07/compras/$compra/mover", ['versao' => '2', 'para' => '2027-05']);
        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-07/compras/$compra");
        $this->assertFlashMessage('Escolha uma fatura aberta, diferente da de agora.');

        // Mês que não existe também é recusado, sem erro.
        $this->post(self::ENDERECO . "/$id/faturas/2027-07/compras/$compra/mover", ['versao' => '2', 'para' => '2027-13']);
        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-07/compras/$compra");

        // O histórico diz que mudou de fatura.
        $this->get("/pessoal/movimentacoes/$compra");
        $this->assertSame(['Movida para outra fatura', 'Lançado'], $this->textos($this->pagina(), "//*[contains(@class,'detalhe__historico')]//*[contains(@class,'linha__titulo')]"));
    }

    /**
     * A fatura fechou sem pagamento: valor e parcelas não mudam, mas dá para mover.
     */
    public function testCompraDaFaturaFechadaSemPagamentoSeMove(): void
    {
        $id = $this->criarCartao();
        $compra = $this->comprar($id, 20000, '2027-04-20', 1);
        $endereco = self::ENDERECO . "/$id/faturas/2027-05/compras/$compra";

        $this->get($endereco);
        $this->assertSame(['Junho de 2027', 'Julho de 2027', 'Agosto de 2027'], $this->textos($this->pagina(), "//form[@action='$endereco/mover']//select[@name='para']/option"));

        $this->post("$endereco/mover", ['versao' => '1', 'para' => '2027-06']);
        $this->assertRedirect(self::ENDERECO . "/$id/faturas/2027-06");
    }

    public function testCompraTodaTravadaSoMudaCategoriaEDescricao(): void
    {
        $id = $this->criarCartao();
        $compra = $this->comprar($id, 20000, '2027-01-05', 2);

        $this->get(self::ENDERECO . "/$id/faturas/2027-02/compras/$compra");
        $this->assertSame([], $this->nos($this->pagina(), "//*[@id='confirmar-excluir']"));
        $this->assertSame([], $this->nos($this->pagina(), "//select[@name='para']"));
        $this->assertSame(['Todas as parcelas estão em faturas fechadas: só a categoria e a descrição mudam.'], $this->textos($this->pagina(), "//*[@id='detalhe-compra']//*[contains(@class,'formulario__ajuda')]"));

        $this->get(self::ENDERECO . "/$id/faturas/2027-02/compras/$compra/editar");
        $this->assertSame([], $this->nos($this->pagina(), "//select[@name='parcelas']"));
        $this->assertSame([], $this->nos($this->pagina(), "//input[@name='valor']"));
    }

    public function testCompraDeOutroCartaoOuQueNaoEhCompraNaoAbre(): void
    {
        [$id, $compra] = $this->geladeira();
        $outro = $this->criarCartao('Outro cartão');
        $gasto = (new GravarLancamento(new Date('2027-05-14')))->criar($this->despesa(5000, 'inter', 900));

        foreach (["/$outro/faturas/2027-05/compras/$compra", "/$id/faturas/2027-05/compras/{$gasto->id}", "/$id/faturas/2027-05/compras/999999/editar"] as $caminho) {
            $this->get(self::ENDERECO . $caminho);
            $this->assertResponseCode(404, $caminho);
        }
        $this->get(self::ENDERECO . "/$id/faturas/2027-05/compras/$compra/excluir");
        $this->assertResponseCode(404);
    }

    public function testParceladas(): void
    {
        $id = $this->criarCartao();
        $geladeira = $this->comprar($id, 60000, '2027-01-20', 6, 'Geladeira');
        $this->comprar($id, 30000, '2027-05-10', 3);
        $this->comprar($id, 5000, '2027-05-05');

        $this->get(self::ENDERECO . '/parceladas');

        $this->assertResponseOk();
        $pagina = $this->pagina();
        $this->assertSame(['Compras parceladas'], $this->textos($pagina, '//h1'));
        $this->assertSame(['2 compras em andamento'], $this->textos($pagina, "//*[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Parceladas'], $this->abas("[@aria-current='page']"));
        $this->assertSame(
            ['Falta pagar R$ 600,00', 'Na fatura de maio R$ 100,00'],
            $this->textos($pagina, "//section[@aria-labelledby='resumo-titulo']//*[contains(@class,'resumo__item')]"),
        );
        $this->assertSame(
            [
                'Geladeira Cartão de exemplo R$ 100,00 por mês 3 de 6 pagas Falta R$ 300,00, até jul 2027',
                'Categoria refeicao Cartão de exemplo R$ 100,00 por mês 0 de 3 pagas Falta R$ 300,00, até ago 2027',
            ],
            $this->textos($pagina, "//a[contains(concat(' ',@class,' '),' parcelada ')]"),
        );
        $this->assertCount(1, $this->nos($pagina, "//a[@href='/pessoal/movimentacoes/$geladeira']"));
        $this->assertSame(['200 jun', '200 jul', '100 ago'], $this->textos($pagina, "//*[contains(@class,'grafico-ano__mes')]"));
        $this->assertSame(['Em setembro não resta nenhuma parcela.'], $this->textos($pagina, "//*[contains(@class,'parceladas__fim')]"));
    }

    public function testParceladasSemParcelaNaFaturaDoMesMostraAProxima(): void
    {
        $id = $this->criarCartao();
        // Depois do fechamento, dia 8: a primeira parcela já é de junho.
        $this->comprar($id, 30000, '2027-05-14', 3);

        $this->get(self::ENDERECO . '/parceladas');

        $this->assertSame(
            ['Falta pagar R$ 300,00', 'Na fatura de junho R$ 100,00'],
            $this->textos($this->pagina(), "//section[@aria-labelledby='resumo-titulo']//*[contains(@class,'resumo__item')]"),
        );
    }

    public function testSemParceladas(): void
    {
        $this->criarCartao();

        $this->get(self::ENDERECO . '/parceladas');

        $this->assertResponseOk();
        $this->assertSame(['Nenhuma compra parcelada'], $this->textos($this->pagina(), "//*[contains(@class,'estado-vazio__titulo')]"));
    }

    public function testCartaoEFaturaDeOutroPerfilNaoAbrem(): void
    {
        $id = $this->criarCartao('Cartão da empresa', 'perfil_vr');

        foreach (["/$id", "/$id/faturas/2027-05", "/$id/faturas/2027-05/pagar"] as $caminho) {
            $this->get(self::ENDERECO . $caminho);
            $this->assertResponseCode(404, $caminho);
        }
        $this->post(self::ENDERECO . "/$id/faturas/2027-05/conferir", ['total' => '10,00']);
        $this->assertResponseCode(404);
        $this->assertSame(0, $this->contar('faturas'));
    }

    public function testMesInvalidoNaoAbre(): void
    {
        $id = $this->criarCartao();

        foreach (['2027-13', '2027-5', 'maio'] as $mes) {
            $this->get(self::ENDERECO . "/$id/faturas/$mes");
            $this->assertResponseCode(404, $mes);
        }
    }

    public function testCadastraPeloFormulario(): void
    {
        $this->get(self::ENDERECO . '/novo');
        $this->assertResponseOk();
        $this->assertSame(['Novo cartão'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Cartões'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertSame(['Conta inter', 'Conta bradesco', 'Conta carteira'], $this->textos($this->pagina(), "//select[@name='conta_pagamento_id']/option[@value!='']"));
        $this->assertCount(31, $this->nos($this->pagina(), "//select[@name='dia_fechamento']/option[@value!='']"));

        $this->post(self::ENDERECO . '/novo', $this->formulario(['perfil_id' => (string)$this->ids['perfil_vr']]));

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Cartão cadastrado.');
        $novo = $this->conexao->execute(
            "SELECT c.perfil_id, x.tipo, c.limite_centavos FROM cartoes c JOIN contas x ON x.id = c.conta_id WHERE x.nome = 'Cartão de exemplo'",
        )->fetch('assoc');
        $this->assertSame([(string)$this->ids['perfil_pessoal'], 'cartao', '150000'], [(string)$novo['perfil_id'], $novo['tipo'], (string)$novo['limite_centavos']]);
    }

    public function testErroDeValidacaoFicaNaTela(): void
    {
        $this->post(self::ENDERECO . '/novo', $this->formulario(['nome' => '', 'limite' => '0']));

        $this->assertResponseOk();
        $this->assertSame(['Dê um nome para o cartão.', 'Informe o limite.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(['0'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='limite']")));
        $this->assertSame(0, $this->contar('cartoes'));
    }

    public function testEditar(): void
    {
        $id = $this->criarCartao();
        $endereco = self::ENDERECO . "/$id/editar";
        $this->get($endereco);
        $this->assertResponseOk();
        $this->assertSame(['Editar cartão'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['1.500,00'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='limite']")));

        $this->post($endereco, $this->formulario(['nome' => 'Outro nome', 'limite' => '2.000,00']));

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Cartão salvo.');
        $linha = $this->conexao->execute('SELECT c.limite_centavos, x.nome FROM cartoes c JOIN contas x ON x.id = c.conta_id WHERE c.id = ?', [$id])->fetch('assoc');
        $this->assertSame(['200000', 'Outro nome'], [(string)$linha['limite_centavos'], $linha['nome']]);
    }

    public function testArquivarTiraDaListaEReativarDevolve(): void
    {
        $id = $this->criarCartao();

        $this->post(self::ENDERECO . "/$id/arquivar");
        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Cartão arquivado.');
        $this->get(self::ENDERECO);
        $this->assertSame(['Arquivados'], $this->textos($this->pagina(), "//main//h2"));
        $this->assertSame(['Cartão de exemplo'], $this->textos($this->pagina(), "//*[contains(@class,'linha__titulo')]"));

        $this->post(self::ENDERECO . "/$id/reativar");
        $this->assertFlashMessage('Cartão reativado.');
        $this->get(self::ENDERECO);
        $this->assertSame([], $this->textos($this->pagina(), '//h2[normalize-space(.)="Arquivados"]'));
    }

    public function testCartaoDeOutroPerfilNaoAbre(): void
    {
        $id = $this->criarCartao('Cartão da empresa', 'perfil_vr');

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseCode(404);
        $this->post(self::ENDERECO . "/$id/arquivar");
        $this->assertResponseCode(404);
    }

    public function testAcoesSoPorPost(): void
    {
        $id = $this->criarCartao();
        foreach (['arquivar', 'reativar'] as $acao) {
            $this->get(self::ENDERECO . "/$id/$acao");
            $this->assertResponseCode(404, $acao);
        }
    }

    public function testEscapaONome(): void
    {
        $this->criarCartao('<b>Cartão</b>');

        $this->get(self::ENDERECO);

        $this->assertResponseNotContains('<b>Cartão</b>');
        $this->assertResponseContains('&lt;b&gt;Cartão&lt;/b&gt;');
    }

    public function testFaturaPagaNoQuadroDoLimiteDizQueJaFoiPaga(): void
    {
        $id = $this->criarCartao();
        $this->cenario($id);
        $this->post(self::ENDERECO . "/$id/faturas/2027-05/pagar", [
            'valor' => '599,10',
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
            'juros' => '',
            'juros_categoria_id' => '',
            'chave_envio' => self::chave(700),
        ]);

        $this->get(self::ENDERECO . "/$id");

        $quadro = "//section[@aria-labelledby='limite-titulo']";
        $this->assertSame(
            ['Fatura de junho, aberta R$ 82,00', 'Próximas faturas R$ 0,00', 'Disponível R$ 1.418,00'],
            $this->textos($this->pagina(), "$quadro//*[contains(@class,'resumo__item')]"),
        );
        $this->assertSame(['A fatura de maio, de R$ 599,10, já está paga e não ocupa mais o limite.'], $this->textos($this->pagina(), "$quadro//*[contains(@class,'secao__descricao')]"));
    }

    public function testMetaDaFaturaNoFormulario(): void
    {
        $id = $this->criarCartao();
        $this->conexao->update('cartoes', ['meta_fatura_centavos' => 70000], ['id' => $id]);

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertSame('700,00', $this->nos($this->pagina(), "//input[@name='meta']")[0]->getAttribute('value'));

        $this->post(self::ENDERECO . "/$id/editar", $this->formulario(['meta' => 'dez']));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='meta'][@aria-invalid='true']"));
        $this->assertSame('dez', $this->nos($this->pagina(), "//input[@name='meta']")[0]->getAttribute('value'));
    }
}
