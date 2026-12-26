<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Contas bancárias em /pessoal (HU-07): saldos calculados, o que é da mãe, reservas, a barra do
 * Bradesco e o cadastro de banco, carteira e pessoa. Dados e valores fictícios.
 */
class ContasControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/contas-bancarias';

    private int $chave = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow();
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    /**
     * @return array<string, mixed>
     */
    private function linha(int $id): array
    {
        return $this->conexao->execute('SELECT * FROM contas WHERE id = ?', [$id])->fetch('assoc') ?: [];
    }

    /**
     * Grava pela Action, no perfil Pessoal (o pedido anterior pode ter fechado o perfil).
     *
     * @param array<int, array<string, mixed>> $linhas
     */
    private function lancar(string $tipo, int $total, array $linhas): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        (new GravarLancamento(new Date('2027-01-15')))->criar([
            'chave_envio' => self::chave($this->chave++),
            'tipo' => $tipo,
            'data' => '2027-01-10',
            'valor_total_centavos' => $total,
            'linhas' => $linhas,
        ]);
    }

    private function receita(string $conta, int $centavos): void
    {
        $this->lancar('receita', $centavos, [
            ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => $centavos],
            ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -$centavos, 'competencia' => '2027-01-01'],
        ]);
    }

    private function dinheiroDaMae(int $centavos): void
    {
        $this->lancar('movimento_terceiro', $centavos, [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => $centavos],
            ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -$centavos, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
        ]);
    }

    private function reserva(string $conta, int $centavos, string $nome = 'Reserva de exemplo'): void
    {
        $this->inserir('reservas', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $this->ids["conta_$conta"],
            'nome' => $nome,
            'valor_centavos' => $centavos,
        ]);
    }

    /**
     * Valores do resumo do topo, pelo rótulo.
     *
     * @return array<string, string>
     */
    private function topo(): array
    {
        $rotulos = $this->textos($this->pagina(), "//section[contains(@class,'contas__painel')]//*[contains(@class,'resumo__rotulo')]");
        $valores = $this->textos($this->pagina(), "//section[contains(@class,'contas__painel')]//*[contains(@class,'resumo__valor')]");

        return array_combine($rotulos, $valores);
    }

    /**
     * Bloco de uma conta pelo título.
     */
    private function cartao(string $titulo): string
    {
        $nos = $this->nos($this->pagina(), "//section[contains(@class,'secao')][.//h2[normalize-space(.)='$titulo']]");
        $this->assertCount(1, $nos, "Bloco $titulo");

        return (string)$nos[0]->ownerDocument?->saveHTML($nos[0]);
    }

    public function testAbreNoMenuComOTitulo(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Contas bancárias'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Contas bancárias'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
        // No celular, Contas bancárias fica no Menu: a aba Menu acende.
        $this->assertSame(['Menu'], $this->textos($this->pagina(), MenuTest::BARRA . "[@aria-current='page']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//div[contains(@class,'topo__acoes')]//a[@href='/pessoal/contas-bancarias/nova']"));
        $this->assertSame(['Conta inter, Conta bradesco e Conta carteira'], $this->textos($this->pagina(), "//p[contains(@class,'topo__subtitulo')]"));
    }

    public function testTopo(): void
    {
        $this->receita('inter', 611600);
        $this->receita('bradesco', 261000);
        $this->receita('carteira', 13500);
        $this->dinheiroDaMae(30000);

        $this->get(self::ENDERECO);

        $this->assertSame(['Saldo total' => 'R$ 9.161,00', 'Da sua mãe' => 'R$ 300,00', 'Seu dinheiro' => 'R$ 8.861,00'], $this->topo());
    }

    public function testSaldoDeCadaContaVemDasMovimentacoes(): void
    {
        $this->receita('inter', 10000);
        $this->lancar('gasto', 3250, [
            ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 3250, 'competencia' => '2027-01-01'],
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -3250],
        ]);

        $this->get(self::ENDERECO);

        $this->assertSame(['R$ 67,50'], $this->textos($this->cartao('Conta inter'), "//*[contains(@class,'conta__saldo')]"));
        $this->assertSame(['R$ 0,00'], $this->textos($this->cartao('Conta carteira'), "//*[contains(@class,'conta__saldo')]"));
        // Pessoa e patrimônio inicial não são contas da lista.
        $this->assertSame([], $this->nos($this->pagina(), "//*[contains(@class,'conta__saldo')][ancestor::section[.//h2[.='Conta mae']]]"));
        $this->assertSame([], $this->nos($this->pagina(), "//h2[.='Conta patrimonio']"));
    }

    public function testBarraDividida(): void
    {
        $this->receita('bradesco', 261000);
        $this->dinheiroDaMae(30000);
        $this->reserva('bradesco', 90000);
        $this->conexao->update('contas', ['banco' => 'bradesco'], ['id' => $this->ids['conta_bradesco']]);

        $this->get(self::ENDERECO);

        $bradesco = $this->cartao('Conta bradesco');
        $this->assertSame([
            'barra-dividida__parte barra-dividida__parte--principal',
            'barra-dividida__parte barra-dividida__parte--reservas',
            'barra-dividida__parte barra-dividida__parte--mae',
        ], array_map(fn($no) => $no->getAttribute('class'), $this->nos($bradesco, '//polygon')));
        // A chave ao lado do rótulo diz que cor é de quem, na ordem da barra.
        $this->assertSame(['chave chave--principal', 'chave chave--reservas', 'chave chave--mae'], array_map(fn($no) => $no->getAttribute('class'), $this->nos($bradesco, "//dt/*[contains(@class,'chave')]")));
        $rotulos = $this->textos($bradesco, "//*[contains(@class,'resumo__rotulo')]");
        $valores = $this->textos($bradesco, "//*[contains(@class,'resumo__valor')]");
        $this->assertSame(
            ['Seu' => 'R$ 1.710,00', 'Seu, reservado' => 'R$ 900,00', 'Da sua mãe' => 'R$ 300,00'],
            array_combine($rotulos, $valores),
        );
    }

    public function testContaSoSuaDizTudoSeuEQuandoFoiConferida(): void
    {
        $this->receita('inter', 611600);
        $this->conexao->update('contas', ['banco' => 'inter', 'conferida_em' => '2027-05-12'], ['id' => $this->ids['conta_inter']]);

        $this->get(self::ENDERECO);

        $inter = $this->cartao('Conta inter');
        $this->assertSame(['barra-dividida__parte barra-dividida__parte--principal'], array_map(fn($no) => $no->getAttribute('class'), $this->nos($inter, '//polygon')));
        $this->assertSame(['Tudo seu. Conferida com o banco em 12 de maio.'], $this->textos($inter, "//p[contains(@class,'conta__nota')]"));
        $this->assertSame(['Banco Inter'], $this->textos($inter, "//p[contains(@class,'conta__descricao')]"));
    }

    public function testReservas(): void
    {
        $this->reserva('bradesco', 90000, 'Seguro do carro');

        $this->get(self::ENDERECO);

        $reservas = $this->cartao('Reservas');
        $this->assertSame(['Seguro do carro'], $this->textos($reservas, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Guardado na Conta bradesco'], $this->textos($reservas, "//*[contains(@class,'linha__descricao')]"));
        $this->assertSame(['R$ 900,00'], $this->textos($reservas, "//*[contains(@class,'linha__valor')]"));
    }

    public function testComASuaMae(): void
    {
        $this->dinheiroDaMae(30000);

        $this->get(self::ENDERECO);

        $mae = $this->cartao('Com a sua mãe');
        $this->assertSame(['Dela, guardado com você'], $this->textos($mae, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Na Conta bradesco'], $this->textos($mae, "//*[contains(@class,'linha__descricao')]"));
        $this->assertSame(['R$ 300,00'], $this->textos($mae, "//*[contains(@class,'linha__valor')]"));
        $this->assertCount(1, $this->nos($mae, "//a[@href='/pessoal/contas-bancarias/{$this->ids['conta_mae']}/editar']"));
    }

    public function testComASuaMaeOQueElaDeveDosGastosDivididos(): void
    {
        $this->dinheiroDaMae(30000);
        $this->lancar('gasto', 30000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -30000],
            ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 20000, 'competencia' => '2027-01-01'],
            ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => 10000],
        ]);

        $this->get(self::ENDERECO);

        $mae = $this->cartao('Com a sua mãe');
        $this->assertSame(['Dela, guardado com você', 'Ela te deve'], $this->textos($mae, "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['R$ 300,00', 'R$ 100,00'], $this->textos($mae, "//*[contains(@class,'linha__valor')]"));
    }

    public function testSemContaConvidaACadastrar(): void
    {
        $this->conexao->delete('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo IN' => ['banco', 'carteira', 'pessoa']]);

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Nenhuma conta ainda'], $this->textos($this->pagina(), "//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]//a[@href='/pessoal/contas-bancarias/nova']"));
        $this->assertSame([], $this->nos($this->pagina(), "//section[contains(@class,'contas__painel')]"));
    }

    public function testCadastraBancoPeloFormulario(): void
    {
        $this->get(self::ENDERECO . '/nova');
        $this->assertResponseOk();
        $this->assertSame(['Nova conta'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Contas bancárias'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));

        $this->post(self::ENDERECO . '/nova', [
            'nome' => 'Banco novo',
            'tipo' => 'banco',
            'banco' => 'bradesco',
            'perfil_id' => (string)$this->ids['perfil_vr'],
        ]);

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Conta cadastrada.');
        $nova = $this->conexao->execute("SELECT * FROM contas WHERE nome = 'Banco novo'")->fetch('assoc');
        $this->assertSame([(string)$this->ids['perfil_pessoal'], 'banco', 'bradesco'], [(string)$nova['perfil_id'], $nova['tipo'], $nova['banco']]);
    }

    public function testPessoaEscolheOndeOdinheiroFica(): void
    {
        $this->get(self::ENDERECO . '/nova');
        $opcoes = $this->textos($this->pagina(), "//select[@name='guardado_em_conta_id']/option[@value!='']");
        $this->assertSame(['Conta inter', 'Conta bradesco', 'Conta carteira'], $opcoes);

        $this->post(self::ENDERECO . '/nova', ['nome' => 'Tia', 'tipo' => 'pessoa', 'guardado_em_conta_id' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Escolha em qual banco ou carteira o dinheiro está guardado.');
        $this->assertSame([], $this->conexao->execute("SELECT id FROM contas WHERE nome = 'Tia'")->fetchAll());

        $this->post(self::ENDERECO . '/nova', ['nome' => 'Tia', 'tipo' => 'pessoa', 'guardado_em_conta_id' => (string)$this->ids['conta_bradesco']]);
        $this->assertRedirect(self::ENDERECO);
    }

    public function testErroDeValidacaoFicaNaTela(): void
    {
        $this->post(self::ENDERECO . '/nova', ['nome' => '', 'tipo' => 'carteira']);

        $this->assertResponseOk();
        $this->assertSame(['Dê um nome para a conta.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
    }

    public function testEditar(): void
    {
        $endereco = self::ENDERECO . "/{$this->ids['conta_inter']}/editar";
        $this->get($endereco);
        $this->assertResponseOk();
        $this->assertSame(['Editar conta'], $this->textos($this->pagina(), '//h1'));
        $this->assertCount(0, $this->nos($this->pagina(), "//*[@name='tipo']"), 'O tipo não muda.');
        $this->assertResponseContains('O tipo não muda depois de criado.');

        $this->post($endereco, ['nome' => 'Inter', 'tipo' => 'pessoa', 'banco' => 'inter']);

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Conta salva.');
        $linha = $this->linha($this->ids['conta_inter']);
        $this->assertSame(['Inter', 'banco', 'inter'], [$linha['nome'], $linha['tipo'], $linha['banco']]);
    }

    public function testArquivarEReativar(): void
    {
        $this->post(self::ENDERECO . "/{$this->ids['conta_carteira']}/arquivar");
        $this->assertRedirect(self::ENDERECO);
        $this->assertNotNull($this->linha($this->ids['conta_carteira'])['arquivada_em']);

        $this->get(self::ENDERECO);
        $this->assertSame([], $this->nos($this->pagina(), "//h2[.='Conta carteira']"));
        $arquivadas = $this->cartao('Arquivadas');
        $this->assertCount(1, $this->nos($arquivadas, "//a[@href='/pessoal/contas-bancarias/{$this->ids['conta_carteira']}/editar']"));

        $this->get(self::ENDERECO . "/{$this->ids['conta_carteira']}/editar");
        $this->assertCount(1, $this->nos($this->pagina(), "//form[@action='/pessoal/contas-bancarias/{$this->ids['conta_carteira']}/reativar']"));

        $this->post(self::ENDERECO . "/{$this->ids['conta_carteira']}/reativar");
        $this->assertRedirect(self::ENDERECO);
        $this->assertNull($this->linha($this->ids['conta_carteira'])['arquivada_em']);
    }

    public function testApagaSemMovimentacao(): void
    {
        $this->post(self::ENDERECO . "/{$this->ids['conta_carteira']}/apagar");

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Conta apagada.');
        $this->assertSame([], $this->linha($this->ids['conta_carteira']));
    }

    public function testComMovimentacaoNaoApaga(): void
    {
        $this->receita('inter', 100);

        $this->post(self::ENDERECO . "/{$this->ids['conta_inter']}/apagar");

        $this->assertRedirect(self::ENDERECO . "/{$this->ids['conta_inter']}/editar");
        $this->assertFlashMessage('Esta conta tem movimentações: arquive em vez de apagar.');
        $this->assertNotSame([], $this->linha($this->ids['conta_inter']));
    }

    public function testContaDeOutroPerfilNaoAbre(): void
    {
        $this->get(self::ENDERECO . "/{$this->ids['conta_vr']}/editar");
        $this->assertResponseCode(404);

        $this->post(self::ENDERECO . "/{$this->ids['conta_vr']}/apagar");
        $this->assertResponseCode(404);
        $this->assertNotSame([], $this->linha($this->ids['conta_vr']));
    }

    public function testAcoesSoPorPost(): void
    {
        foreach (['arquivar', 'reativar', 'apagar'] as $acao) {
            $this->get(self::ENDERECO . "/{$this->ids['conta_carteira']}/$acao");
            $this->assertResponseCode(404, $acao);
        }
        $this->assertNotSame([], $this->linha($this->ids['conta_carteira']));
    }

    public function testEscapaONome(): void
    {
        $this->conexao->update('contas', ['nome' => '<b>Banco</b>'], ['id' => $this->ids['conta_inter']]);

        $this->get(self::ENDERECO);

        $this->assertResponseNotContains('<b>Banco</b>');
        $this->assertResponseContains('&lt;b&gt;Banco&lt;/b&gt;');
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->session(['Auth' => null]);

        $this->get(self::ENDERECO);

        $this->assertRedirectContains('/entrar');
    }

    public function testContaMostraTudoOQueHaNoBancoComOInvestidoEODaMae(): void
    {
        $this->receita('bradesco', 100000);
        $this->dinheiroDaMae(30000);
        $this->conexao->update('contas', ['banco' => 'bradesco'], ['id' => $this->ids['conta_bradesco']]);
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Guardado de exemplo', 'banco' => 'bradesco']);
        $this->lancar('aporte', 40000, [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => -40000],
            ['conta_id' => $aplicacao, 'valor_centavos' => 40000],
        ]);

        $this->get(self::ENDERECO);

        $bradesco = $this->cartao('Conta bradesco');
        $this->assertSame(['R$ 1.300,00'], $this->textos($bradesco, "//*[contains(@class,'conta__saldo')]"));
        $this->assertSame(
            ['Seu' => 'R$ 1.000,00', 'Da sua mãe' => 'R$ 300,00'],
            array_combine($this->textos($bradesco, "//*[contains(@class,'resumo__rotulo')]"), $this->textos($bradesco, "//*[contains(@class,'resumo__valor')]")),
        );
        // Aqui o investido entra no "Seu", no mesmo azul: a barra só separa o que é de cada um.
        $this->assertSame([
            'barra-dividida__parte barra-dividida__parte--principal',
            'barra-dividida__parte barra-dividida__parte--mae',
        ], array_map(fn($no) => $no->getAttribute('class'), $this->nos($bradesco, '//polygon')));
        $this->assertSame([], $this->nos($this->pagina(), "//dd[contains(@class,'valor--aplicacao')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'linha__icone--rosa')]"), 'A linha dela leva o rosa da barra.');
        $this->assertSame(['Saldo total' => 'R$ 1.300,00', 'Da sua mãe' => 'R$ 300,00', 'Seu dinheiro' => 'R$ 1.000,00'], $this->topo());
        $this->assertSame([], $this->nos($this->pagina(), "//h2[@id='reservas-titulo']"), 'Sem reserva, sem o quadro.');
    }

    public function testBancoSoComInvestidoSeuDizTudoSeu(): void
    {
        $this->receita('inter', 40000);
        $this->conexao->update('contas', ['banco' => 'inter'], ['id' => $this->ids['conta_inter']]);
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Guardado de exemplo', 'banco' => 'inter']);
        $this->lancar('aporte', 40000, [
            ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -40000],
            ['conta_id' => $aplicacao, 'valor_centavos' => 40000],
        ]);

        $this->get(self::ENDERECO);

        $inter = $this->cartao('Conta inter');
        $this->assertSame(['R$ 400,00'], $this->textos($inter, "//*[contains(@class,'conta__saldo')]"));
        $this->assertSame(['barra-dividida__parte barra-dividida__parte--principal'], array_map(fn($no) => $no->getAttribute('class'), $this->nos($inter, '//polygon')));
        $this->assertSame(['Tudo seu.'], $this->textos($inter, "//p[contains(@class,'conta__nota')]"));
    }

    /**
     * Um cartão do Inter pago pela conta de mesmo banco, com uma compra em 2 parcelas.
     */
    private function cartaoDoInter(): int
    {
        $this->conexao->update('contas', ['banco' => 'inter'], ['id' => $this->ids['conta_inter']]);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Crédito de exemplo', 'banco' => 'inter']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'conta_pagamento_id' => $this->ids['conta_bradesco'],
            'limite_centavos' => 900000, 'dia_fechamento' => 8, 'dia_vencimento' => 16,
        ]);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        Chronos::setTestNow(new Chronos('2027-01-15 10:00:00', 'America/Sao_Paulo'));
        $hoje = Date::today();
        (new LancarCompraNoCartao(new GravarLancamento($hoje)))->executar([
            'valor_centavos' => 30000, 'categoria_id' => $this->ids['categoria_refeicao'], 'cartao_id' => $cartao, 'parcelas' => 2,
            'data' => $hoje, 'descricao' => null, 'chave_envio' => self::chave($this->chave++),
        ]);

        return $cartao;
    }

    public function testBancoMostraOCreditoAPagarSemMexerNoSaldo(): void
    {
        $cartao = $this->cartaoDoInter();
        $this->receita('inter', 100000);

        $this->get(self::ENDERECO);

        $inter = $this->cartao('Conta inter');
        $this->assertSame(['R$ 1.000,00'], $this->textos($inter, "//*[contains(@class,'conta__saldo')]"));
        $linha = "//a[@href='/pessoal/cartoes/$cartao']";
        $this->assertSame(['Crédito a pagar'], $this->textos($inter, $linha . "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['R$ 300,00'], $this->textos($inter, $linha . "//*[contains(@class,'linha__valor')]"));
        $this->assertSame(['R$ 150,00 na fatura aberta e R$ 150,00 nas próximas'], $this->textos($inter, $linha . "//*[contains(@class,'linha__descricao')]"));
        // Fica no banco do cartão, não no que paga a fatura.
        $this->assertStringNotContainsString('Crédito a pagar', $this->cartao('Conta bradesco'));
    }

    public function testCadaBancoComAArteDele(): void
    {
        $this->conexao->update('contas', ['banco' => 'bradesco'], ['id' => $this->ids['conta_bradesco']]);

        $this->get(self::ENDERECO);

        $this->assertCount(1, $this->nos($this->cartao('Conta bradesco'), "//*[contains(@class,'arte-cartao--bradesco')]"));
        $this->assertCount(0, $this->nos($this->cartao('Conta carteira'), "//*[contains(@class,'arte-cartao')]"));
    }
}
