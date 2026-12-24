<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Abertura (HU-14 e HU-32): os 8 passos, da posição de 31/12/2026 até travar. Dados fictícios.
 */
class AberturaControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ABERTURA = '/pessoal/abertura';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2026-12-20 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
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

    private function passo(): int
    {
        return (int)$this->conexao->execute('SELECT abertura_passo FROM perfis WHERE id = ?', [$this->ids['perfil_pessoal']])->fetchColumn(0);
    }

    public function testInicioLevaParaAAbertura(): void
    {
        $this->get('/pessoal');

        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::ABERTURA . "']"));
    }

    public function testMostraOsOitoPassos(): void
    {
        $this->get(self::ABERTURA);

        $this->assertResponseOk();
        $this->assertSame(
            ['Contas e saldos', 'Dinheiro de outras pessoas', 'Cartões', 'Parcelas em andamento', 'Investimentos', 'Contas fixas', 'Tetos de gasto', 'Conferir e começar'],
            $this->textos($this->pagina(), "//*[contains(@class,'passos')]//*[contains(@class,'passos__titulo')]"),
        );
        $this->assertSame(
            ['A preencher', 'A preencher', 'A preencher', 'A preencher', 'A preencher', 'A preencher', 'Opcional', 'A conferir'],
            $this->textos($this->pagina(), "//*[contains(@class,'passos')]//*[contains(@class,'passos__descricao')]"),
        );
        // Todos os passos abrem.
        $this->assertCount(8, $this->nos($this->pagina(), "//*[contains(@class,'passos')]//a"));
        $this->assertSame(['Passo 1 de 8: contas e saldos'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        // Um campo por banco e carteira.
        $this->assertCount(3, $this->nos($this->pagina(), "//input[starts-with(@name,'saldos[')]"));
    }

    public function testSalvarOsSaldosSomaOPatrimonioEVaiParaOPasso2(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [
            $this->ids['conta_inter'] => '5.000,00',
            $this->ids['conta_bradesco'] => '',
            $this->ids['conta_carteira'] => '100,00',
        ]]);

        $this->assertRedirect(self::ABERTURA . '/2');
        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertSame(10000, $this->saldo('carteira'));
        $this->assertSame(-510000, $this->saldo('patrimonio'));

        $this->get(self::ABERTURA . '/2');
        $this->assertSame(['R$ 5.100,00'], $this->textos($this->pagina(), "//*[contains(@class,'abertura__patrimonio')]"));
        // O valor guardado volta no passo 1.
        $this->get(self::ABERTURA . '/1');
        $this->assertSame('5.000,00', $this->nos($this->pagina(), "//input[@name='saldos[{$this->ids['conta_inter']}]']")[0]->getAttribute('value'));
    }

    public function testContinuarDepoisGuardaEVoltaAoInicio(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00'], 'depois' => '1']);

        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Abertura guardada. Continue quando quiser.');
        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertSame(2, $this->passo());
        // Voltar à Abertura abre no passo onde parou.
        $this->get(self::ABERTURA);
        $this->assertSame(['Passo 2 de 8: dinheiro de outras pessoas'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
    }

    public function testValorInvalidoMostraOErroENaoGrava(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => 'abc', $this->ids['conta_carteira'] => '100,00']]);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor como 1.234,56.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(0, $this->saldo('carteira'));
        $this->assertSame(1, $this->passo());
    }

    public function testDinheiroDaPessoaNoPasso2(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00']]);

        $this->get(self::ABERTURA . '/2');
        $campo = "terceiros[{$this->ids['conta_mae']}][{$this->ids['conta_inter']}]";
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='$campo']"));

        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [$this->ids['conta_inter'] => '300,00']]]);

        $this->assertRedirect(self::ABERTURA . '/3');
        $this->assertSame(-30000, $this->saldo('mae'));
        $this->assertSame(-470000, $this->saldo('patrimonio'));
        $this->assertSame(3, $this->passo());
    }

    public function testGuardadoMaiorQueOSaldoERecusado(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '100,00']]);

        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [$this->ids['conta_inter'] => '300,00']]]);

        $this->assertResponseOk();
        $this->assertFlashMessage('O que é de Conta mae em Conta inter passa do saldo dela em 31/12/2026.');
        $this->assertSame(0, $this->saldo('mae'));
    }

    public function testPassoQueNaoExisteDa404(): void
    {
        $this->get(self::ABERTURA . '/9');

        $this->assertResponseCode(404);
    }

    /**
     * Cartão que fecha 28 e vence 5: em 31/12/2026 a fatura de janeiro está fechada (vence 5/1)
     * e a de fevereiro, aberta (fecha 28/1).
     */
    private function cartao(string $nome = 'Cartão A', int $fecha = 28, int $vence = 5): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => $nome]);
        $this->ids['conta_cartao'] ??= $conta;

        return $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'limite_centavos' => 1000000,
            'dia_fechamento' => $fecha, 'dia_vencimento' => $vence,
        ]);
    }

    private function investimento(string $nome, ?int $parteDaMae = null): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => $nome]);
        $this->ids['conta_' . strtolower(strtok($nome, ' '))] = $conta;

        return $this->inserir('investimentos', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia',
            'pessoa_conta_id' => $parteDaMae === null ? null : $this->ids['conta_mae'],
            'parte_pessoa' => $parteDaMae,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function compra(int $cartao, array $troca = []): array
    {
        return $troca + [
            'chave_envio' => self::chave(7),
            'cartao_id' => (string)$cartao,
            'descricao' => 'Geladeira',
            'categoria_id' => (string)$this->ids['categoria_refeicao'],
            'data' => '2026-10-25',
            'valor_parcela' => '240,00',
            'total' => '12',
            'faltam' => '10',
        ];
    }

    private function travada(): bool
    {
        // O fetchColumn devolve false para NULL: lê a linha.
        return $this->conexao->execute('SELECT abertura_concluida_em FROM perfis WHERE id = ?', [$this->ids['perfil_pessoal']])->fetch()[0] !== null;
    }

    public function testPasso3MostraAsDuasFaturasDoCartao(): void
    {
        $cartao = $this->cartao();
        // Fecha 8 e vence 16: a de dezembro já venceu, só a aberta.
        $semFechada = $this->cartao('Cartão B', 8, 16);

        $this->get(self::ABERTURA . '/3');

        $this->assertResponseOk();
        $this->assertSame(['Passo 3 de 8: cartões'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        $this->assertSame(
            ['Fatura fechada, vence 05/01/2027', 'Fatura aberta, fecha 28/01/2027', 'Fatura aberta, fecha 08/01/2027'],
            $this->textos($this->pagina(), "//form//label[starts-with(@for,'campo-cartoes')]"),
        );
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='cartoes[$cartao][fechada]']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='cartoes[$semFechada][fechada]']"));
    }

    public function testSalvarOsCartoesTiraDoPatrimonioEVaiParaOPasso4(): void
    {
        $cartao = $this->cartao();
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00']]);

        $this->post(self::ABERTURA . '/3', ['cartoes' => [$cartao => ['fechada' => '1.000,00', 'aberta' => '300,00']]]);

        $this->assertRedirect(self::ABERTURA . '/4');
        $this->assertSame(-130000, $this->saldo('cartao'));
        $this->assertSame(4, $this->passo());
        $this->get(self::ABERTURA . '/4');
        $this->assertSame(['R$ 3.700,00'], $this->textos($this->pagina(), "//*[contains(@class,'abertura__patrimonio')]"));
        $this->assertContains('-R$ 1.300,00', $this->textos($this->pagina(), "//*[contains(@class,'abertura__quadro')]//dd"));
        // A fatura de janeiro e a de fevereiro mostram a dívida de abertura.
        $this->get("/pessoal/cartoes/$cartao/faturas/2027-01");
        $this->assertSame(['R$ 1.000,00'], $this->textos($this->pagina(), "//*[contains(@class,'fatura__total')]"));
        $this->get("/pessoal/cartoes/$cartao/faturas/2027-02");
        $this->assertSame(['R$ 300,00'], $this->textos($this->pagina(), "//*[contains(@class,'fatura__total')]"));
    }

    public function testCartaoComValorInvalidoNaoGrava(): void
    {
        $cartao = $this->cartao();

        $this->post(self::ABERTURA . '/3', ['cartoes' => [$cartao => ['fechada' => 'abc', 'aberta' => '300,00']]]);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor como 1.234,56.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(0, $this->saldo('cartao'));
    }

    public function testPasso4AdicionaAParceladaNaLista(): void
    {
        $cartao = $this->cartao();

        $this->post(self::ABERTURA . '/compras', $this->compra($cartao));

        $this->assertRedirect(self::ABERTURA . '/4');
        $this->assertFlashMessage('Compra adicionada.');
        $this->assertSame(-240000, $this->saldo('cartao'));
        $this->get(self::ABERTURA . '/4');
        $this->assertSame(['Geladeira'], $this->textos($this->pagina(), "//section[@aria-labelledby='parceladas-titulo']//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(
            ['Cartão A, comprada em 25/10/2026, faltam 10 de 12 parcelas de R$ 240,00'],
            $this->textos($this->pagina(), "//section[@aria-labelledby='parceladas-titulo']//*[contains(@class,'linha__descricao')]"),
        );
        $this->assertSame(['R$ 2.400,00'], $this->textos($this->pagina(), "//section[@aria-labelledby='parceladas-titulo']//*[contains(@class,'linha__valor')]"));
    }

    public function testParceladaComErroMostraOCampoENaoGrava(): void
    {
        $cartao = $this->cartao();

        $this->post(self::ABERTURA . '/compras', $this->compra($cartao, ['faltam' => '13']));

        $this->assertResponseOk();
        $this->assertSame(['Passo 4 de 8: parcelas em andamento'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        $this->assertSame(['Faltam mais parcelas do que o total.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(0, $this->saldo('cartao'));
        // O que foi digitado volta.
        $this->assertSame('Geladeira', $this->nos($this->pagina(), "//input[@name='descricao']")[0]->getAttribute('value'));
    }

    public function testParceladaDeDepoisDe2026ERecusada(): void
    {
        $cartao = $this->cartao();

        $this->post(self::ABERTURA . '/compras', $this->compra($cartao, ['data' => '2027-01-02']));

        $this->assertResponseOk();
        $this->assertSame(['A compra é de antes de 01/01/2027.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
    }

    public function testExcluirAParcelada(): void
    {
        $cartao = $this->cartao();
        $this->post(self::ABERTURA . '/compras', $this->compra($cartao));
        $id = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'compra_cartao'")->fetchColumn(0);

        $this->post(self::ABERTURA . "/compras/$id/excluir");

        $this->assertRedirect(self::ABERTURA . '/4');
        $this->assertFlashMessage('Compra tirada da Abertura.');
        $this->assertSame(0, $this->saldo('cartao'));
    }

    public function testCorrigirAParceladaTrocaSemDuplicar(): void
    {
        $cartao = $this->cartao();
        $this->post(self::ABERTURA . '/compras', $this->compra($cartao));
        $id = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'compra_cartao'")->fetchColumn(0);

        $this->get(self::ABERTURA . "/4?corrigir=$id");
        $this->assertSame(['Corrigir compra parcelada'], $this->textos($this->pagina(), "//h3[@id='compra-titulo']"));
        $this->assertSame('Geladeira', $this->nos($this->pagina(), "//input[@name='descricao']")[0]->getAttribute('value'));
        $this->assertSame('240,00', $this->nos($this->pagina(), "//input[@name='valor_parcela']")[0]->getAttribute('value'));
        $this->assertSame('10', $this->nos($this->pagina(), "//input[@name='faltam']")[0]->getAttribute('value'));
        $this->assertSame((string)$this->ids['categoria_refeicao'], $this->nos($this->pagina(), "//select[@name='categoria_id']//option[@selected]")[0]->getAttribute('value'));
        $this->assertSame((string)$id, $this->nos($this->pagina(), "//input[@name='substitui']")[0]->getAttribute('value'));

        $this->post(self::ABERTURA . '/compras', $this->compra($cartao, ['substitui' => (string)$id, 'faltam' => '8', 'chave_envio' => self::chave(8)]));

        $this->assertRedirect(self::ABERTURA . '/4');
        $this->assertFlashMessage('Compra corrigida.');
        $this->assertSame(-192000, $this->saldo('cartao'));
        $this->assertSame(1, (int)$this->conexao->execute("SELECT COUNT(*) FROM lancamentos WHERE tipo = 'compra_cartao' AND deleted_at IS NULL")->fetchColumn(0));
    }

    public function testPasso4ContinuaParaOsInvestimentos(): void
    {
        $this->post(self::ABERTURA . '/4');

        $this->assertRedirect(self::ABERTURA . '/5');
        $this->assertSame(5, $this->passo());
    }

    public function testPasso5GravaOSaldoEAParteDaMae(): void
    {
        $id = $this->investimento('Reserva', 25);

        $this->get(self::ABERTURA . '/5');
        $this->assertSame(['Passo 5 de 8: investimentos'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        $this->assertSame(['25% desta aplicação é de Conta mae.'], $this->textos($this->pagina(), "//*[contains(@class,'abertura__ajuda')]"));

        $this->post(self::ABERTURA . '/5', ['investimentos' => [$id => ['saldo' => '10.000,00', 'aplicado' => '9.000,00']]]);

        $this->assertRedirect(self::ABERTURA . '/6');
        $this->assertSame(1000000, $this->saldo('reserva'));
        $this->assertSame(-250000, $this->saldo('mae'));
        $this->assertSame(-750000, $this->saldo('patrimonio'));
        $this->assertSame(
            ['900000', '100000'],
            array_map('strval', $this->conexao->execute('SELECT aplicado_inicial_centavos, rendimento_anterior_centavos FROM investimentos WHERE id = ?', [$id])->fetch()),
        );
    }

    public function testPasso5DizQueOInvestimentoNaoSomaNoDisponivel(): void
    {
        $id = $this->investimento('Reserva');

        $this->get(self::ABERTURA . '/5');

        $this->assertResponseContains('nunca soma no dinheiro disponível do mês');
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='investimentos[{$id}][livre]']"));
    }

    public function testInvestimentoComValorInvalidoNaoGrava(): void
    {
        $id = $this->investimento('Reserva');

        $this->post(self::ABERTURA . '/5', ['investimentos' => [$id => ['saldo' => '10.000,00', 'aplicado' => 'x']]]);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor como 1.234,56.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(0, $this->saldo('reserva'));
    }

    public function testPasso6LevaAsContasFixasEContinua(): void
    {
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'nome' => 'Aluguel', 'tipo' => 'conta_fixa', 'categoria_id' => null,
            'valor_centavos' => 150000, 'dia_vencimento' => 10, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);
        // A da VR não aparece.
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'conta_fixa', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);

        $this->get(self::ABERTURA . '/6');

        $this->assertSame(['Aluguel'], $this->textos($this->pagina(), "//section[@aria-labelledby='contas-fixas-titulo']//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['R$ 1.500,00'], $this->textos($this->pagina(), "//section[@aria-labelledby='contas-fixas-titulo']//*[contains(@class,'linha__valor')]"));

        $this->assertSame(['Passo 6 de 8: contas fixas'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        // O cadastro é aqui mesmo.
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'abertura__passo')]//details[@id='adicionar']//input[@name='nome']"));

        $this->post(self::ABERTURA . '/6');

        $this->assertRedirect(self::ABERTURA . '/7');
        $this->assertSame(7, $this->passo());
    }

    public function testPasso8AvisaOQueFicouEmBranco(): void
    {
        $this->cartao();
        $this->investimento('Reserva');
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00']]);

        $this->get(self::ABERTURA . '/8');

        $this->assertSame(['Passo 8 de 8: conferir e começar'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        $this->assertSame(
            ['Conta bradesco está com saldo zero.', 'Conta carteira está com saldo zero.', 'Cartão A está sem fatura.', 'Reserva está com saldo zero.'],
            $this->textos($this->pagina(), "//*[contains(@class,'abertura__aviso')]"),
        );
    }

    public function testComecarTravaAAbertura(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '5.000,00']]);

        $this->post(self::ABERTURA . '/8');

        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Abertura concluída. Os saldos de 31/12/2026 estão travados.');
        $this->assertTrue($this->travada());
        // Travada, abre no passo 8, sem campos, com o Reabrir.
        $this->get(self::ABERTURA);
        $this->assertSame(['Passo 8 de 8: conferir e começar'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        // O Reabrir pede confirmação num modal.
        $this->assertCount(1, $this->nos($this->pagina(), "//dialog[@id='confirmar-reabrir']//form[@action='" . self::ABERTURA . "/reabrir']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//button[@data-modal='confirmar-reabrir']"));
        $this->assertSame(['Concluída'], $this->textos($this->pagina(), "//*[contains(@class,'passos__item')][8]//*[contains(@class,'passos__descricao')]"));
        $this->get(self::ABERTURA . '/1');
        $this->assertCount(0, $this->nos($this->pagina(), "//input[starts-with(@name,'saldos[')]"));
        // Mudar travada é recusado.
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '1,00']]);
        $this->assertFlashMessage('A Abertura está travada. Reabra para mudar.');
        $this->assertSame(500000, $this->saldo('inter'));
    }

    public function testReabrirDestrava(): void
    {
        $this->post(self::ABERTURA . '/8');

        $this->post(self::ABERTURA . '/reabrir');

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertFlashMessage('Abertura reaberta. Ao terminar, comece de novo no passo 8.');
        $this->assertFalse($this->travada());
        $this->get(self::ABERTURA . '/1');
        $this->assertCount(3, $this->nos($this->pagina(), "//input[starts-with(@name,'saldos[')]"));
        $this->assertSame(
            ['travou', 'reabriu'],
            $this->conexao->execute("SELECT acao FROM historico_alteracoes WHERE entidade = 'perfis' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN),
        );
    }

    /**
     * A vida financeira toda de 31/12/2026, com valores fictícios: saldo no Inter e no Bradesco,
     * dinheiro da mãe no Bradesco, a fatura fechada e a aberta do cartão, uma compra parcelada e
     * três investimentos (reserva, casa e carro, viagens).
     */
    public function testAAberturaCobreAVidaFinanceiraToda(): void
    {
        $cartao = $this->cartao('Cartão do Inter');
        $reserva = $this->investimento('Reserva');
        $casa = $this->investimento('Casa e carro');
        $viagens = $this->investimento('Viagens');

        $this->post(self::ABERTURA . '/1', ['saldos' => [
            $this->ids['conta_inter'] => '8.000,00',
            $this->ids['conta_bradesco'] => '3.000,00',
            $this->ids['conta_carteira'] => '',
        ]]);
        $this->assertRedirect(self::ABERTURA . '/2');
        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [
            $this->ids['conta_inter'] => '',
            $this->ids['conta_bradesco'] => '1.000,00',
        ]]]);
        $this->assertRedirect(self::ABERTURA . '/3');
        $this->post(self::ABERTURA . '/3', ['cartoes' => [$cartao => ['fechada' => '1.500,00', 'aberta' => '700,00']]]);
        $this->assertRedirect(self::ABERTURA . '/4');
        $this->post(self::ABERTURA . '/compras', $this->compra($cartao));
        $this->assertRedirect(self::ABERTURA . '/4');
        $this->post(self::ABERTURA . '/4');
        $this->assertRedirect(self::ABERTURA . '/5');
        $this->post(self::ABERTURA . '/5', ['investimentos' => [
            $reserva => ['saldo' => '10.000,00', 'aplicado' => '9.500,00'],
            $casa => ['saldo' => '20.000,00', 'aplicado' => ''],
            $viagens => ['saldo' => '2.000,00', 'aplicado' => ''],
        ]]);
        $this->assertRedirect(self::ABERTURA . '/6');
        $this->post(self::ABERTURA . '/6');
        $this->assertRedirect(self::ABERTURA . '/7');
        $this->post(self::ABERTURA . '/7', ['faturas' => [$cartao => '2.000,00'], 'tetos' => [$this->ids['categoria_refeicao'] => '300,00']]);
        $this->assertRedirect(self::ABERTURA . '/8');

        $this->get(self::ABERTURA . '/8');
        // 8.000 + 3.000 − 1.000 da mãe + 32.000 investidos − (1.500 + 700 + 2.400) nos cartões.
        $this->assertSame(['R$ 37.400,00'], $this->textos($this->pagina(), "//*[contains(@class,'abertura__patrimonio')]"));
        $this->assertSame(
            ['R$ 11.000,00', '-R$ 1.000,00', 'R$ 32.000,00', '-R$ 4.600,00'],
            $this->textos($this->pagina(), "//section[@aria-labelledby='patrimonio-titulo']//dd"),
        );
        $this->assertSame(['Conta carteira está com saldo zero.'], $this->textos($this->pagina(), "//*[contains(@class,'abertura__aviso')]"));

        $this->post(self::ABERTURA . '/8');
        $this->assertRedirect('/pessoal');
        // As parcelas são gastos de 2027: saem do patrimônio mostrado, não da conta de abertura.
        $this->assertSame(-3980000, $this->saldo('patrimonio'));
        $this->assertSame(-100000, $this->saldo('mae'));
        $this->assertSame(-460000, $this->saldo('cartao'));
        $this->assertTrue($this->travada());
    }

    public function testNenhumPassoFalaEmMvp2(): void
    {
        foreach (range(1, 8) as $passo) {
            $this->get(self::ABERTURA . "/$passo");
            $this->assertResponseOk();
            $this->assertStringNotContainsString('MVP', $this->pagina(), "Passo $passo");
            $this->assertStringNotContainsString('Em breve', $this->pagina(), "Passo $passo");
        }
    }

    public function testPasso1DizOndeEntraOdinheiroDeReserva(): void
    {
        $this->get(self::ABERTURA . '/1');

        $this->assertStringContainsString('Dinheiro de reserva, que você não quer gastar no mês, também entra no passo 5. O que fica na conta conta como disponível.', $this->pagina());
    }

    public function testPasso8MostraQuantoFicaParaGastarEDeQualConta(): void
    {
        $cartao = $this->cartao();
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '1.500,00', $this->ids['conta_bradesco'] => '5.000,00']]);
        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [$this->ids['conta_bradesco'] => '3.000,00']]]);
        $this->post(self::ABERTURA . '/3', ['cartoes' => [$cartao => ['fechada' => '400,00', 'aberta' => '']]]);

        $this->get(self::ABERTURA . '/8');

        // O dinheiro da mãe já sai da conta; a carteira zerada não aparece.
        $quadro = "//section[@aria-labelledby='para-gastar-titulo']";
        $this->assertSame(['Conta inter', 'Conta bradesco', 'Faturas do cartão', 'Disponível para gastar'], $this->textos($this->pagina(), $quadro . '//dt'));
        $this->assertSame(['R$ 1.500,00', 'R$ 2.000,00', '-R$ 400,00', 'R$ 3.100,00'], $this->textos($this->pagina(), $quadro . '//dd'));
        $this->assertCount(1, $this->nos($this->pagina(), $quadro . "//a[@href='" . self::ABERTURA . "/5']"));

        // Travada, os números já são os do dia a dia e ficam no Início, com o mesmo valor.
        $this->post(self::ABERTURA . '/8');
        $this->get(self::ABERTURA . '/8');
        $this->assertSame([], $this->nos($this->pagina(), $quadro));
        $this->get('/pessoal');
        $this->assertSame(['R$ 3.100,00'], $this->textos($this->pagina(), "//p[contains(@class, 'inicio__livre')]"));
    }

    private function teto(): mixed
    {
        return $this->conexao->execute('SELECT limite_centavos FROM orcamentos WHERE categoria_id = ? AND a_partir_de = ?', [$this->ids['categoria_refeicao'], '2027-01-01'])->fetchColumn(0);
    }

    private function meta(int $cartao): mixed
    {
        return $this->conexao->execute('SELECT meta_fatura_centavos FROM cartoes WHERE id = ?', [$cartao])->fetchColumn(0);
    }

    public function testPasso7DefineOsTetosDaFaturaEDasCategorias(): void
    {
        $cartao = $this->cartao();
        $categoria = $this->ids['categoria_refeicao'];

        $this->get(self::ABERTURA . '/7');
        $this->assertSame(['Passo 7 de 8: tetos de gasto'], $this->textos($this->pagina(), "//h2[@id='passo-titulo']"));
        $formulario = "//*[contains(@class,'abertura__passo')]//form[@action='" . self::ABERTURA . "/7']";
        $this->assertCount(1, $this->nos($this->pagina(), $formulario . "//input[@name='faturas[$cartao]']"));
        $this->assertCount(1, $this->nos($this->pagina(), $formulario . "//input[@name='tetos[$categoria]']"));

        $this->post(self::ABERTURA . '/7', ['faturas' => [$cartao => '2.000,00'], 'tetos' => [$categoria => '300,00']]);

        $this->assertRedirect(self::ABERTURA . '/8');
        $this->assertSame(8, $this->passo());
        $this->assertSame([200000, 30000], [(int)$this->meta($cartao), (int)$this->teto()]);
        $this->get(self::ABERTURA . '/7');
        $this->assertSame('300,00', $this->nos($this->pagina(), "//input[@name='tetos[$categoria]']")[0]->getAttribute('value'));
        $this->assertSame(['2 tetos'], $this->textos($this->pagina(), "//*[contains(@class,'passos__item')][7]//*[contains(@class,'passos__descricao')]"));
    }

    public function testPasso7EhOpcional(): void
    {
        $this->post(self::ABERTURA . '/7', ['tetos' => [$this->ids['categoria_refeicao'] => '']]);

        $this->assertRedirect(self::ABERTURA . '/8');
        $this->assertSame(0, $this->contar('orcamentos'));
        $this->get(self::ABERTURA . '/8');
        $this->assertSame(['Nenhum'], $this->textos($this->pagina(), "//*[contains(@class,'passos__item')][7]//*[contains(@class,'passos__descricao')]"));
    }

    public function testPasso7ComErroNaoGravaNadaEVoltaODigitado(): void
    {
        $cartao = $this->cartao();
        $categoria = $this->ids['categoria_refeicao'];

        $this->post(self::ABERTURA . '/7', ['faturas' => [$cartao => '2.000,00'], 'tetos' => [$categoria => 'dez']]);

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 1 campo.');
        $campo = $this->nos($this->pagina(), "//input[@name='tetos[$categoria]']")[0];
        $this->assertSame(['dez', 'true'], [$campo->getAttribute('value'), $campo->getAttribute('aria-invalid')]);
        $this->assertSame('2.000,00', $this->nos($this->pagina(), "//input[@name='faturas[$cartao]']")[0]->getAttribute('value'));
        $this->assertFalse($this->meta($cartao));
        $this->assertSame(1, $this->passo());
    }

    public function testPasso7TravadoMandaParaOOrcamento(): void
    {
        $this->post(self::ABERTURA . '/8');

        $this->post(self::ABERTURA . '/7', ['tetos' => [$this->ids['categoria_refeicao'] => '300,00']]);
        $this->assertFlashMessage('A Abertura está travada. Reabra para mudar.');
        $this->assertSame(0, $this->contar('orcamentos'));

        $this->get(self::ABERTURA . '/7');
        $this->assertCount(0, $this->nos($this->pagina(), "//input[starts-with(@name,'tetos[')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'abertura__passo')]//a[@href='/pessoal/orcamento/tetos']"));
    }
}
