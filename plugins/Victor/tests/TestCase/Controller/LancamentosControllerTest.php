<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Lançar gasto em /pessoal/lancar (HU-09): valor primeiro, "Com o que foi?", conta, data e
 * descrição; salvar tira da conta e avisa com "Desfazer". Dados fictícios.
 */
class LancamentosControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/lancar';

    private ?Chronos $antes = null;

    private int $chave = 500;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        $this->conexao->update('categorias', ['nome' => 'Restaurantes', 'icone' => 'fork-knife', 'cor' => 'rosa'], ['id' => $this->ids['categoria_refeicao']]);
        $this->ids['lanches'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['categoria_refeicao'], 'nome' => 'Lanches', 'ordem' => 0]);
        $this->ids['acai'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['categoria_refeicao'], 'nome' => 'Açaí e doces', 'ordem' => 1]);
        $this->ids['categoria_vr'] = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Gasto da empresa']);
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
     * Gasto gravado pela Action, como se tivesse vindo de outro dia.
     */
    private function gastar(string $categoria, ?string $descricao = null): int
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);

        return (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => 1000,
            'categoria_id' => $this->ids[$categoria],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-10'),
            'descricao' => $descricao,
            'chave_envio' => self::chave($this->chave++),
        ])->id;
    }

    /**
     * @param array<string, mixed> $troca
     * @return array<string, mixed>
     */
    private function envio(array $troca = []): array
    {
        return $troca + [
            'chave_envio' => self::chave(900),
            'voltar' => '/pessoal/contas-bancarias',
            'valor' => '32,50',
            'categoria_id' => (string)$this->ids['lanches'],
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-14',
            'descricao' => 'BK',
        ];
    }

    private function ultimoLancamento(): ?int
    {
        // O fetchColumn do CakePHP devolve false quando a coluna é nula.
        $id = $this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);

        return $id === false || $id === null ? null : (int)$id;
    }

    public function testAbreComOValorPrimeiro(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Lançar gasto'], $this->textos($this->pagina(), '//h1'));
        $campos = $this->nos($this->pagina(), "//form[contains(@class,'lancar')]//*[self::input or self::select][not(@type='hidden')]");
        $this->assertSame('valor', $campos[0]->getAttribute('name'));
        $this->assertSame('decimal', $campos[0]->getAttribute('inputmode'));
        $this->assertSame('autofocus', $campos[0]->getAttribute('autofocus'));
        $this->assertSame(['Salvar despesa'], $this->textos($this->pagina(), "//form[contains(@class,'lancar')]//button[@type='submit']"));
        // A chave do envio barra o mesmo formulário gravado duas vezes.
        $chave = $this->nos($this->pagina(), "//input[@name='chave_envio']")[0]->getAttribute('value');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $chave);
    }

    public function testAbasLevamAoFormularioDeCadaSituacao(): void
    {
        $this->get(self::ENDERECO);

        $abas = $this->nos($this->pagina(), "//form[contains(@class,'lancar')]/nav[contains(@class,'abas')]/a");
        $this->assertSame(
            [
                'Despesa' => '/pessoal/lancar',
                'Entrada' => '/pessoal/contas-bancarias/movimentar/entrada',
                'Retirada' => '/pessoal/contas-bancarias/movimentar/retirada',
                'Transferir' => '/pessoal/contas-bancarias/movimentar/transferir',
            ],
            array_combine(array_map(fn($no): string => $no->getAttribute('aria-label'), $abas), array_map(fn($no): string => $no->getAttribute('href'), $abas)),
        );
        $this->assertSame('page', $abas[0]->getAttribute('aria-current'));
        $this->assertFalse($abas[2]->hasAttribute('aria-current'));
    }

    public function testAtalhosEEscolhaDaCategoria(): void
    {
        $this->gastar('acai');
        $this->gastar('acai');
        $this->gastar('lanches', 'KFC');

        $this->get(self::ENDERECO);

        $this->assertSame(['Açaí e doces', 'Lanches'], $this->textos($this->pagina(), "//*[contains(@class,'lancar__atalhos')]//button"));
        $atalho = $this->nos($this->pagina(), "//*[contains(@class,'lancar__atalhos')]//button")[0];
        $this->assertSame((string)$this->ids['acai'], $atalho->getAttribute('data-categoria'));
        $this->assertSame((string)$this->ids['categoria_refeicao'], $atalho->getAttribute('data-principal'));
        // Ou escolha a categoria: as principais de gasto, com o ícone e a cor da categoria.
        $this->assertSame(['Restaurantes'], $this->textos($this->pagina(), "//*[contains(@class,'lancar__principais')]//button"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'lancar__principais')]//*[contains(@class,'linha__icone--rosa')]"));
        // As subcategorias são a escolha de verdade (rádio), por principal.
        $this->assertSame(
            ['Lanches', 'Açaí e doces'],
            $this->textos($this->pagina(), "//*[@data-painel='{$this->ids['categoria_refeicao']}']//label[input[@type='radio'][@name='categoria_id']]"),
        );
        $this->assertStringNotContainsString('Gasto da empresa', $this->pagina());
        // Descrições já usadas, por subcategoria.
        $this->assertSame(['KFC'], $this->textos($this->pagina(), "//*[@data-sugestoes='{$this->ids['lanches']}']//button"));
    }

    public function testSemHistoricoSemAtalhos(): void
    {
        $this->get(self::ENDERECO);

        $this->assertCount(0, $this->nos($this->pagina(), "//*[contains(@class,'lancar__atalhos')]"));
        // Sem atalho, "Com o que foi?" já é o título das categorias.
        $this->assertResponseContains('Com o que foi?');
        $this->assertResponseNotContains('Ou escolha a categoria');
        $this->assertSame(['Restaurantes'], $this->textos($this->pagina(), "//*[contains(@class,'lancar__principais')]//button"));
    }

    public function testSoContasECarteiraComOSaldo(): void
    {
        $this->gastar('lanches');

        $this->get(self::ENDERECO);

        $this->assertSame(
            ['Conta inter, -R$ 10,00', 'Conta bradesco, R$ 0,00', 'Conta carteira, R$ 0,00'],
            $this->textos($this->pagina(), "//select[@name='conta_id']/option"),
        );
        $this->assertStringNotContainsString('Cartão de crédito', $this->pagina());
    }

    public function testDataDeHojePorPadrao(): void
    {
        $this->get(self::ENDERECO);

        $data = $this->nos($this->pagina(), "//input[@name='data']")[0];
        $this->assertSame('date', $data->getAttribute('type'));
        $this->assertSame('2027-05-14', $data->getAttribute('value'));
        $this->assertSame('2027-05-14', $data->getAttribute('max'));
    }

    public function testLivreDepoisDeSalvar(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave($this->chave++),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 100000],
                ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]);

        $this->get(self::ENDERECO);

        // HU-35: o livre de agora vem do banco; o Alpine tira o valor digitado. "Pagar com" só
        // aparece com um cartão cadastrado (HU-16).
        $this->assertSame(['Disponível depois de salvar'], $this->textos($this->pagina(), "//p[@class='livre-depois__rotulo']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@x-data='livreDepois'][@data-livre='100000'][@data-sinal='-1']"));
        $this->assertSame(['Agora são R$ 1.000,00'], $this->textos($this->pagina(), "//p[@class='livre-depois__agora']"));
        $this->assertStringNotContainsString('Pagar com', $this->pagina());
    }

    public function testDeQuemESoComPessoaCadastrada(): void
    {
        $this->get(self::ENDERECO);
        $this->assertSame(['Meu', 'Dividido com Conta mae'], $this->textos($this->pagina(), "//select[@name='de_quem']/option"));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='parte']"));

        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->ids['conta_mae']]);
        $this->get(self::ENDERECO);
        $this->assertStringNotContainsString('De quem é', $this->pagina());
    }

    public function testDivididoGuardaAParteDelaComoOQueElaDeve(): void
    {
        $this->post(self::ENDERECO, $this->envio(['valor' => '100,00', 'de_quem' => (string)$this->ids['conta_mae'], 'parte' => '40,00']));

        $this->assertRedirect('/pessoal/contas-bancarias');
        $this->assertSame(-10000, $this->saldo('inter'));
        $this->assertSame(4000, $this->saldo('mae'));
        $linhas = $this->conexao->execute(
            'SELECT valor_centavos FROM linhas_lancamento WHERE lancamento_id = ? AND categoria_id IS NOT NULL',
            [$this->ultimoLancamento()],
        )->fetchAll('assoc');
        $this->assertSame([6000], array_map(fn ($l) => (int)$l['valor_centavos'], $linhas));
    }

    public function testParteMaiorQueOValorVoltaComOErro(): void
    {
        $this->post(self::ENDERECO, $this->envio(['valor' => '30,00', 'de_quem' => (string)$this->ids['conta_mae'], 'parte' => '30,00']));

        $this->assertResponseOk();
        $this->assertNull($this->ultimoLancamento());
        $this->assertStringContainsString('Informe a parte dela, menor que o valor.', $this->pagina());
    }

    public function testVindoDoInicioAbreNaGavetaPorCimaDele(): void
    {
        $this->conexao->update('perfis', ['abertura_passo' => 8, 'abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_pessoal']]);
        $this->configRequest(['headers' => ['Referer' => 'http://localhost/pessoal']]);

        $this->get(self::ENDERECO);

        $html = $this->pagina();
        $this->assertResponseOk();
        // O Início fica por baixo, com o título e o menu dele; o formulário vai na gaveta.
        $this->assertSame(['Maio de 2027'], $this->textos($html, '//h1'));
        $this->assertSame(['Início', 'Despesa'], array_values(array_unique($this->textos($html, "//*[@aria-current='page']"))));
        $this->assertStringContainsString('Disponível para usar em maio', $html);
        $this->assertSame(['Lançar despesa'], $this->textos($html, "//dialog[@id='lancar']//h2[@class='gaveta__titulo']"));
        $this->assertCount(1, $this->nos($html, "//dialog[@id='lancar']//form[@action='/pessoal/lancar']"));
        $this->assertCount(1, $this->nos($html, "//dialog[@id='lancar']//*[@x-data='livreDepois']"));
        $this->assertSame('/pessoal', $this->nos($html, "//dialog[@id='lancar']//a[@aria-label='Fechar']")[0]->getAttribute('href'));

        // Ao salvar, volta para o Início com o aviso e o Desfazer.
        $this->post(self::ENDERECO, $this->envio(['voltar' => '/pessoal']));
        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Lanches, R$ 32,50, salvo');
        $this->assertNotNull($this->_requestSession->read('Flash.flash.0.params.desfazer'));
    }

    public function testDeOutraTelaOuSemAberturaNaoTemGaveta(): void
    {
        $this->configRequest(['headers' => ['Referer' => 'http://localhost/pessoal']]);
        $this->get(self::ENDERECO);
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='lancar']"), 'Sem a Abertura, o Início não tem o que mostrar.');

        $this->conexao->update('perfis', ['abertura_passo' => 8, 'abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_pessoal']]);
        $this->configRequest(['headers' => ['Referer' => 'http://localhost/pessoal/categorias']]);
        $this->get(self::ENDERECO);
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='lancar']"));
        $this->assertSame(['Lançar gasto'], $this->textos($this->pagina(), '//h1'));
    }

    public function testSalvaTiraDaContaEAvisaComDesfazer(): void
    {
        $this->post(self::ENDERECO, $this->envio());

        $id = $this->ultimoLancamento();
        $this->assertNotNull($id);
        $this->assertSame(-3250, $this->saldo('inter'));
        $this->assertRedirect('/pessoal/contas-bancarias');
        $this->assertFlashMessage('Lanches, R$ 32,50, salvo');
        $this->assertFlashElement('flash/sucesso');
        $this->assertSame("/pessoal/lancamentos/$id/desfazer", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
    }

    public function testMesmoEnvioDuasVezesGravaUmaSo(): void
    {
        $this->post(self::ENDERECO, $this->envio());
        $this->post(self::ENDERECO, $this->envio());

        $this->assertSame(-3250, $this->saldo('inter'));
        $this->assertFlashMessage('Este lançamento já foi gravado.');
    }

    public function testVoltaParaATelaDeOrigem(): void
    {
        $this->configRequest(['headers' => ['Referer' => 'http://localhost/pessoal/categorias']]);
        $this->get(self::ENDERECO);
        $this->assertSame('/pessoal/categorias', $this->nos($this->pagina(), "//input[@name='voltar']")[0]->getAttribute('value'));
        $this->assertSame('/pessoal/categorias', $this->nos($this->pagina(), "//a[normalize-space(.)='Cancelar']")[0]->getAttribute('href'));

        foreach (['https://exemplo.invalido/x', '//exemplo.invalido', '/vr', '/pessoal/lancar'] as $voltar) {
            $this->post(self::ENDERECO, $this->envio(['voltar' => $voltar, 'chave_envio' => self::chave($this->chave++)]));
            $this->assertRedirect('/pessoal', $voltar);
        }
    }

    public function testErrosNosCampos(): void
    {
        $this->post(self::ENDERECO, $this->envio(['valor' => '0,00', 'categoria_id' => '', 'data' => '2027-05-15']));

        $this->assertResponseOk();
        $this->assertNull($this->ultimoLancamento());
        $this->assertFlashMessage('Não foi salvo. Confira 3 campos.');
        $this->assertResponseContains('Informe um valor maior que zero.');
        $this->assertResponseContains('Escolha com o que foi para salvar.');
        $this->assertResponseContains('A data não pode ser no futuro.');
        // O que foi digitado continua no formulário, com a mesma chave.
        $this->assertSame('BK', $this->nos($this->pagina(), "//input[@name='descricao']")[0]->getAttribute('value'));
        $this->assertSame(self::chave(900), $this->nos($this->pagina(), "//input[@name='chave_envio']")[0]->getAttribute('value'));
    }

    public function testUmErroSo(): void
    {
        $this->post(self::ENDERECO, $this->envio(['categoria_id' => (string)$this->ids['categoria_refeicao']]));

        $this->assertFlashMessage('Não foi salvo. Confira 1 campo.');
        $this->assertResponseContains('Escolha a subcategoria.');
        // A principal escolhida volta aberta.
        $this->assertSame(
            (string)$this->ids['categoria_refeicao'],
            $this->nos($this->pagina(), "//form[contains(@class,'lancar')]")[0]->getAttribute('data-principal'),
        );
    }

    public function testCategoriaDeOutroPerfilRecusada(): void
    {
        $this->post(self::ENDERECO, $this->envio(['categoria_id' => (string)$this->ids['categoria_vr']]));

        $this->assertNull($this->ultimoLancamento());
        $this->assertResponseContains('Escolha com o que foi para salvar.');
    }

    public function testDesfazerExclui(): void
    {
        $this->post(self::ENDERECO, $this->envio());
        $id = $this->ultimoLancamento();

        $this->configRequest(['headers' => ['Referer' => 'http://localhost/pessoal/contas-bancarias']]);
        $this->post("/pessoal/lancamentos/$id/desfazer");

        $this->assertSame(0, $this->saldo('inter'));
        $this->assertRedirect('/pessoal/contas-bancarias');
        $this->assertFlashMessage('Lançamento desfeito.');

        $this->post("/pessoal/lancamentos/$id/desfazer");
        $this->assertFlashMessage('Lançamento não encontrado.');
    }

    public function testDesfazerSoPorPost(): void
    {
        $id = $this->gastar('lanches');

        $this->get("/pessoal/lancamentos/$id/desfazer");

        $this->assertResponseCode(404);
        $this->assertSame(-1000, $this->saldo('inter'));
    }

    public function testDesfazerDeOutroPerfilDa404(): void
    {
        PerfilAberto::definir($this->ids['perfil_vr']);
        $id = (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => 1000,
            'categoria_id' => $this->ids['categoria_vr'],
            'conta_id' => $this->ids['conta_vr'],
            'data' => new Date('2027-05-10'),
            'descricao' => null,
            'chave_envio' => self::chave(800),
        ])->id;

        $this->post("/pessoal/lancamentos/$id/desfazer");

        $this->assertResponseCode(404);
        $linha = $this->conexao->execute('SELECT deleted_at FROM lancamentos WHERE id = ?', [$id])->fetch('assoc');
        $this->assertSame(['deleted_at' => null], $linha);
    }

    public function testSemContaConvidaACadastrar(): void
    {
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 10:00:00'], ['perfil_id' => $this->ids['perfil_pessoal']]);

        $this->get(self::ENDERECO);

        $this->assertResponseContains('Cadastre uma conta antes de lançar.');
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/contas-bancarias/nova']"));
    }

    public function testEscapaDescricao(): void
    {
        $this->gastar('lanches', '<b>x</b>');

        $this->get(self::ENDERECO);

        $this->assertStringNotContainsString('<b>x</b>', $this->pagina());
        $this->assertResponseContains('&lt;b&gt;x&lt;/b&gt;');
    }

    public function testNenhumItemAcesoNoMenu(): void
    {
        $this->get(self::ENDERECO);

        $this->assertCount(0, $this->nos($this->pagina(), "//*[@aria-current='page'][not(ancestor::form)]"));
    }

    /**
     * Cartão de exemplo (HU-16): fecha dia 8, vence dia 16.
     */
    private function cartao(string $nome = 'Cartão de exemplo'): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => $nome]);

        return $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 900000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
    }

    public function testComCartaoPagarComMostraCartaoEParcelas(): void
    {
        $cartao = $this->cartao();

        $this->get(self::ENDERECO);

        $this->assertSame(['Conta', 'Cartão de crédito'], $this->textos($this->pagina(), "//fieldset[contains(@class,'lancar__pagar')]//label"));
        $this->assertSame(['conta'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='pagar_com'][@checked]")));
        $this->assertSame(['Cartão de exemplo'], $this->textos($this->pagina(), "//select[@name='cartao_id']/option"));
        $this->assertSame((string)$cartao, $this->nos($this->pagina(), "//select[@name='cartao_id']/option")[0]->getAttribute('value'));
        $parcelas = $this->textos($this->pagina(), "//select[@name='parcelas']/option");
        $this->assertCount(48, $parcelas);
        $this->assertSame(['À vista', '2x', '3x'], array_slice($parcelas, 0, 3));
        $this->assertSame(['Como ficam as faturas'], $this->textos($this->pagina(), "//*[@data-previa]//h3"));
    }

    public function testCompraParceladaNoCartaoVaiParaAsFaturas(): void
    {
        $cartao = $this->cartao();

        $this->post(self::ENDERECO, $this->envio([
            'valor' => '100,00',
            'pagar_com' => 'cartao',
            'cartao_id' => (string)$cartao,
            'parcelas' => '3',
            'conta_id' => '',
        ]));

        $id = $this->ultimoLancamento();
        $this->assertNotNull($id);
        $this->assertRedirect('/pessoal/contas-bancarias');
        $this->assertFlashMessage('Lanches, R$ 100,00 em 3x no Cartão de exemplo, salvo');
        $this->assertSame("/pessoal/lancamentos/$id/desfazer", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $lancamento = $this->conexao->execute('SELECT tipo, parcelas, valor_total_centavos FROM lancamentos WHERE id = ?', [$id])->fetch('assoc');
        $this->assertSame(['compra_cartao', '3', '10000'], array_map('strval', array_values($lancamento)));
        $faturas = $this->conexao->execute('SELECT mes FROM faturas WHERE cartao_id = ? ORDER BY mes', [$cartao])->fetchAll('assoc');
        $this->assertSame(['2027-06-01', '2027-07-01', '2027-08-01'], array_column($faturas, 'mes'));
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testCompraNoCartaoComErroMostraOCampo(): void
    {
        $this->cartao();

        $this->post(self::ENDERECO, $this->envio(['pagar_com' => 'cartao', 'cartao_id' => '', 'parcelas' => '3', 'conta_id' => '']));

        $this->assertResponseOk();
        $this->assertSame(['Escolha o cartão.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(['cartao'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='pagar_com'][@checked]")));
        $this->assertNull($this->ultimoLancamento());
    }

    public function testPreviaDasFaturas(): void
    {
        $cartao = $this->cartao();

        $this->get(self::ENDERECO . '/faturas?' . http_build_query(['cartao_id' => $cartao, 'data' => '2027-05-14', 'valor' => '1.200,00', 'parcelas' => '10']));

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertSame([
            'faturas' => [
                ['rotulo' => 'Junho, vence dia 16', 'atual' => '0,00', 'depois' => 'R$ 120,00'],
                ['rotulo' => 'Julho', 'atual' => '0,00', 'depois' => 'R$ 120,00'],
            ],
            'termina' => 'Termina em março de 2028.',
        ], json_decode($this->pagina(), true));
    }

    public function testPreviaSemDadosValidosFicaVazia(): void
    {
        $cartao = $this->cartao();
        $casos = [
            ['cartao_id' => '999999', 'data' => '2027-05-14', 'valor' => '10,00', 'parcelas' => '1'],
            ['cartao_id' => (string)$cartao, 'data' => 'ontem', 'valor' => '10,00', 'parcelas' => '1'],
            ['cartao_id' => (string)$cartao, 'data' => '2027-05-14', 'valor' => '', 'parcelas' => '1'],
            ['cartao_id' => (string)$cartao, 'data' => '2027-05-14', 'valor' => '10,00', 'parcelas' => '0'],
        ];
        foreach ($casos as $caso) {
            $this->get(self::ENDERECO . '/faturas?' . http_build_query($caso));
            $this->assertResponseOk();
            $this->assertSame(['faturas' => [], 'termina' => null], json_decode($this->pagina(), true), json_encode($caso) ?: '');
        }
    }
}
