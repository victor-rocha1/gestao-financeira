<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarConta;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Contas bancárias > Movimentar conta (HU-10): abas Transferir, Entrada, Retirada e Ajustar
 * saldo; depois de cada operação, o saldo das duas pontas. Dados fictícios.
 */
class MovimentarContaControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/contas-bancarias/movimentar';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->conexao->update('contas', ['nome' => 'Minha mãe'], ['id' => $this->ids['conta_mae']]);
        $this->conexao->update('categorias', ['nome' => 'Salário'], ['id' => $this->ids['categoria_salario']]);
        // R$ 1.000,00 seus no Inter e R$ 300,00 da mãe no Bradesco.
        $movimentar = new MovimentarConta(new GravarLancamento(new Date('2027-05-14')));
        $base = ['data' => new Date('2027-05-01'), 'descricao' => null, 'categoria_id' => null, 'pessoa_id' => null];
        $movimentar->entrada(['valor_centavos' => 100000, 'conta_id' => $this->ids['conta_inter'], 'categoria_id' => $this->ids['categoria_salario'], 'chave_envio' => self::chave(1)] + $base);
        $movimentar->entrada(['valor_centavos' => 30000, 'conta_id' => $this->ids['conta_bradesco'], 'pessoa_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave(2)] + $base);
        PerfilAberto::limpar();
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
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function envio(array $dados): array
    {
        return $dados + ['chave_envio' => self::chave(900), 'data' => '2027-05-14', 'descricao' => ''];
    }

    private function id(string $conta): string
    {
        return (string)$this->ids["conta_$conta"];
    }

    private function ultimoLancamento(): int
    {
        return (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);
    }

    public function testAbasComTransferirPrimeiro(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Movimentar conta'], $this->textos($this->pagina(), '//h1'));
        $this->assertSame(['Transferir', 'Entrada', 'Retirada', 'Ajustar saldo'], $this->textos($this->pagina(), "//nav[contains(@class,'abas')]//a/span[@class='abas__rotulo']"));
        $this->assertSame('Transferir', $this->nos($this->pagina(), "//nav[contains(@class,'abas')]//a[@aria-current='page']")[0]->getAttribute('aria-label'));
        $this->assertSame(['Ajuste'], $this->textos($this->pagina(), "//nav[contains(@class,'abas')]//span[@aria-hidden='true']"));
        $this->assertSame(['Salvar transferência'], $this->textos($this->pagina(), "//form//button[@type='submit']"));
        $this->assertSame(['Sai de', 'Vai para'], $this->textos($this->pagina(), "//label[@for='origem-id' or @for='destino-id']"));
        $this->assertSame(
            ['Conta inter, R$ 1.000,00', 'Conta bradesco, R$ 300,00', 'Conta carteira, R$ 0,00'],
            $this->textos($this->pagina(), "//select[@name='origem_id']/option[@value!='']"),
        );
    }

    public function testCadaAbaTemOSeuBotao(): void
    {
        foreach (['entrada' => 'Salvar entrada', 'retirada' => 'Salvar retirada', 'ajustar' => 'Ajustar saldo'] as $aba => $botao) {
            $this->get(self::ENDERECO . '/' . $aba);
            $this->assertResponseOk();
            $this->assertSame([$botao], $this->textos($this->pagina(), "//form//button[@type='submit']"), $aba);
        }
    }

    public function testAbaDesconhecidaDa404(): void
    {
        $this->get(self::ENDERECO . '/sacar');

        $this->assertResponseCode(404);
    }

    public function testComoFicaLevaOsSaldos(): void
    {
        $this->get(self::ENDERECO . '/retirada');

        $form = $this->nos($this->pagina(), "//form[@x-data='movimentarConta']")[0];
        $this->assertSame('retirada', $form->getAttribute('data-aba'));
        $contas = json_decode($form->getAttribute('data-contas'), true);
        $this->assertSame(['nome' => 'Conta bradesco', 'saldo' => 30000, 'pessoas' => [$this->id('mae') => 30000]], $contas[$this->id('bradesco')]);
        $this->assertSame([$this->id('mae') => 'Minha mãe'], json_decode($form->getAttribute('data-pessoas'), true));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@data-como-fica]"));
    }

    public function testEntradaPerguntaOQueEntrouEDeQuemE(): void
    {
        $this->get(self::ENDERECO . '/entrada');

        $this->assertSame(['Salário'], $this->textos($this->pagina(), "//label[input[@type='radio'][@name='categoria_id']]"));
        $this->assertSame(['Meu', 'Minha mãe'], $this->textos($this->pagina(), "//select[@name='de_quem']/option"));
        $this->assertSame(['Entrou em'], $this->textos($this->pagina(), "//label[@for='conta-id']"));
    }

    public function testRetiradaPerguntaParaOndeFoi(): void
    {
        $this->get(self::ENDERECO . '/retirada');

        $this->assertSame(['Minha carteira', 'Entregue a Minha mãe'], $this->textos($this->pagina(), "//label[input[@type='radio'][@name='destino_id']]"));
        $this->assertSame(['Saiu de'], $this->textos($this->pagina(), "//label[@for='conta-id']"));
    }

    public function testVindoDoExtratoAContaJaVemEscolhidaEmTodasAsAbas(): void
    {
        $id = $this->id('bradesco');
        foreach (['transferir' => 'origem_id', 'entrada' => 'conta_id', 'retirada' => 'conta_id', 'ajustar' => 'conta_id'] as $aba => $campo) {
            $this->get(self::ENDERECO . "/$aba?conta=$id");
            $this->assertSame($id, $this->nos($this->pagina(), "//select[@name='$campo']/option[@selected]")[0]->getAttribute('value'), $aba);
            $this->assertCount(4, $this->nos($this->pagina(), "//nav[contains(@class,'abas')]/a[contains(@href,'?conta=$id')]"), $aba);
        }

        $this->get(self::ENDERECO . '/retirada?conta[]=1');
        $this->assertResponseOk();
    }

    public function testRetiradaSemCarteiraDizComoTerUma(): void
    {
        $aviso = "//fieldset//a[@href='/pessoal/contas-bancarias/nova']";
        $this->get(self::ENDERECO . '/retirada');
        $this->assertCount(0, $this->nos($this->pagina(), $aviso));

        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 00:00:00'], ['id' => $this->id('carteira')]);
        $this->get(self::ENDERECO . '/retirada');
        $this->assertCount(1, $this->nos($this->pagina(), $aviso));
    }

    public function testTransferirSalvaAsDuasPontasEAvisaComDesfazer(): void
    {
        $this->post(self::ENDERECO, $this->envio(['valor' => '500,00', 'origem_id' => $this->id('inter'), 'destino_id' => $this->id('carteira')]));

        $this->assertRedirect('/pessoal/contas-bancarias');
        $this->assertFlashMessage('Transferência de R$ 500,00 salva');
        $id = $this->ultimoLancamento();
        $this->assertSame("/pessoal/lancamentos/$id/desfazer", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(50000, $this->saldo('inter'));
        $this->assertSame(50000, $this->saldo('carteira'));
    }

    public function testEntradaDaMaeEntraNaParteDela(): void
    {
        $this->post(self::ENDERECO . '/entrada', $this->envio(['valor' => '200,00', 'conta_id' => $this->id('bradesco'), 'de_quem' => $this->id('mae')]));

        $this->assertFlashMessage('Entrada de R$ 200,00 salva');
        $this->assertSame(50000, $this->saldo('bradesco'));
        $this->assertSame(-50000, $this->saldo('mae'));
    }

    public function testRetiradaDaMaeEntregueAEla(): void
    {
        $this->post(self::ENDERECO . '/retirada', $this->envio([
            'valor' => '100,00',
            'conta_id' => $this->id('bradesco'),
            'destino_id' => $this->id('mae'),
            'de_quem' => $this->id('mae'),
        ]));

        $this->assertFlashMessage('Retirada de R$ 100,00 salva');
        $this->assertSame(20000, $this->saldo('bradesco'));
        $this->assertSame(-20000, $this->saldo('mae'));
    }

    public function testRetiradaMaiorQueODisponivelERecusada(): void
    {
        $antes = $this->ultimoLancamento();
        $this->post(self::ENDERECO . '/retirada', $this->envio([
            'valor' => '300,01',
            'conta_id' => $this->id('bradesco'),
            'destino_id' => $this->id('carteira'),
            'de_quem' => $this->id('mae'),
        ]));

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 1 campo.');
        $this->assertSame(['Maior que o disponível: R$ 300,00 dela nesta conta.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame($antes, $this->ultimoLancamento());
        // O que foi digitado continua na tela.
        $this->assertSame('300,01', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
    }

    public function testAjustarSaldoViraMovimentacao(): void
    {
        $this->post(self::ENDERECO . '/ajustar', $this->envio(['conta_id' => $this->id('inter'), 'saldo' => '1.003,40', 'motivo' => 'Rendimento da conta']));

        $this->assertRedirect('/pessoal/contas-bancarias');
        $this->assertFlashMessage('Conta inter: saldo ajustado');
        $this->assertSame(100340, $this->saldo('inter'));
        $this->assertSame('ajuste', $this->conexao->execute('SELECT tipo FROM lancamentos WHERE id = ?', [$this->ultimoLancamento()])->fetchColumn(0));
    }

    public function testMesmoEnvioDuasVezesGravaUmaSo(): void
    {
        $envio = $this->envio(['valor' => '10,00', 'origem_id' => $this->id('inter'), 'destino_id' => $this->id('carteira')]);
        $this->post(self::ENDERECO, $envio);
        $this->post(self::ENDERECO, $envio);

        $this->assertFlashMessage('Este lançamento já foi gravado.');
        $this->assertSame(99000, $this->saldo('inter'));
    }

    public function testContaDeOutroPerfilERecusada(): void
    {
        $this->post(self::ENDERECO, $this->envio(['valor' => '10,00', 'origem_id' => $this->id('inter'), 'destino_id' => $this->id('vr')]));

        $this->assertResponseOk();
        $this->assertSame(100000, $this->saldo('inter'));
    }

    public function testListaDeContasTemOBotao(): void
    {
        $this->get('/pessoal/contas-bancarias');

        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::ENDERECO . "'][contains(.,'Movimentar conta')]"));
    }

    public function testSemContaConvidaACadastrar(): void
    {
        $this->conexao->execute('UPDATE contas SET arquivada_em = NOW() WHERE tipo IN (\'banco\', \'carteira\')');

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertStringContainsString('Cadastre uma conta antes de movimentar.', $this->pagina());
    }

    public function testContasBancariasAcesaNoMenu(): void
    {
        $this->get(self::ENDERECO);

        $this->assertSame(['Contas bancárias'], $this->textos($this->pagina(), MenuTest::LATERAL . "[@aria-current='page']"));
    }
}
