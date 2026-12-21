<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Aplicar e resgatar em /pessoal/investimentos/movimentar (HU-24): a tela, o Desfazer e a
 * exclusão por Movimentações. Hoje é 14 de maio de 2027. Dados fictícios.
 */
class AplicarOuResgatarControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const LISTA = '/pessoal/investimentos';

    private ?Chronos $antes = null;

    private int $investimento;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->investimento = $this->cadastrar('Aplicação de exemplo', '400,00', 5);
        $this->ids['conta_aplicacao'] = (int)$this->conexao->execute('SELECT conta_id FROM investimentos WHERE id = ?', [$this->investimento])->fetchColumn(0);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function cadastrar(string $nome, string $valor, int $chave): int
    {
        $this->post(self::LISTA . '/novo', [
            'chave_envio' => self::chave($chave),
            'nome' => $nome,
            'banco' => 'inter',
            'tipo' => 'cdb',
            'objetivo_id' => '',
            'resgate' => 'no_dia',
            'vence_em' => '',
            'valor' => $valor,
            'conta_origem_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-02',
        ]);

        return (int)$this->conexao->execute('SELECT MAX(id) FROM investimentos')->fetchColumn(0);
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    /**
     * @return list<string>
     */
    private function textos(string $xpath): array
    {
        return array_map(
            fn($no): string => trim((string)preg_replace('/[\s\x{a0}]+/u', ' ', $no->textContent)),
            $this->nos($this->pagina(), $xpath),
        );
    }

    /**
     * @param array<string, string> $troca
     */
    private function enviar(string $aba, array $troca = []): void
    {
        $this->post(self::LISTA . "/movimentar/$aba", $troca + [
            'chave_envio' => self::chave(30),
            'valor' => '100,00',
            'conta_id' => (string)$this->ids['conta_inter'],
            'investimento_id' => (string)$this->investimento,
            'data' => '2027-05-14',
            'descricao' => '',
        ]);
    }

    private function ultimo(): int
    {
        return (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);
    }

    public function testBotaoNaListaENosDetalhes(): void
    {
        $this->get(self::LISTA);
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'topo')]//a[@href='/pessoal/investimentos/movimentar/aplicar']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@data-se-sim]//a[@href='/pessoal/investimentos/movimentar/aplicar']"));

        $this->get(self::LISTA . "/{$this->investimento}");
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'topo')]//a[@href='/pessoal/investimentos/movimentar/aplicar?investimento={$this->investimento}']"));
        // O registro abre em Movimentações, onde se exclui.
        $this->assertCount(1, $this->nos($this->pagina(), "//section[@aria-labelledby='registros-titulo']//a[@href='/pessoal/movimentacoes/{$this->ultimo()}']"));
    }

    public function testTelaTemAsAbasEAAplicacaoJaEscolhida(): void
    {
        $outra = $this->cadastrar('Sem dinheiro', '', 6);

        $this->get(self::LISTA . "/movimentar/aplicar?investimento={$this->investimento}");

        $this->assertResponseOk();
        $this->assertSame(['Aplicar ou resgatar'], $this->textos('//h1'));
        $this->assertSame(['Aplicar', 'Resgatar'], $this->textos("//nav[@aria-label='Tipo de movimentação']/a"));
        $this->assertSame(['Aplicar'], $this->textos("//nav[@aria-label='Tipo de movimentação']/a[@aria-current='page']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='investimento_id']/option[@value='{$this->investimento}'][@selected]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='investimento_id']/option[@value='$outra']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='imposto']"));

        // No resgate, só o que tem saldo, e o campo do imposto.
        $this->get(self::LISTA . '/movimentar/resgatar');
        $this->assertCount(0, $this->nos($this->pagina(), "//select[@name='investimento_id']/option[@value='$outra']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='imposto']"));
        $this->assertSame(['O dinheiro vai para'], $this->textos("//label[@for='conta-id']"));

        $this->get(self::LISTA . '/movimentar/outra');
        $this->assertResponseCode(404);
    }

    public function testAplicaEDesfaz(): void
    {
        $this->enviar('aplicar');

        $this->assertRedirect(self::LISTA . "/{$this->investimento}");
        $this->assertFlashMessage('Aplicação salva');
        $id = $this->ultimo();
        $this->assertSame("/pessoal/lancamentos/$id/desfazer", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame([-50000, 50000], [$this->saldo('inter'), $this->saldo('aplicacao')]);

        $this->post("/pessoal/lancamentos/$id/desfazer");
        $this->assertSame([-40000, 40000], [$this->saldo('inter'), $this->saldo('aplicacao')]);
    }

    public function testResgataComImposto(): void
    {
        $this->enviar('resgatar', ['valor' => '300,00', 'imposto' => '12,00']);

        $this->assertRedirect(self::LISTA . "/{$this->investimento}");
        $this->assertFlashMessage('Resgate salvo');
        $this->assertSame([-11200, 10000], [$this->saldo('inter'), $this->saldo('aplicacao')]);

        $this->get(self::LISTA . "/{$this->investimento}");
        $this->assertSame(['R$ 100,00', 'R$ 100,00', '+ R$ 0,00 (0,0%)'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
    }

    public function testErrosVoltamComODigitado(): void
    {
        $this->enviar('resgatar', ['valor' => '400,01']);
        $this->assertResponseOk();
        $this->assertStringContainsString('Maior que o saldo', (string)$this->_requestSession->read('Flash.flash.0.message'));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='valor'][@value='400,01']"));

        $this->enviar('resgatar', ['imposto' => '100,00']);
        $this->assertSame(['O imposto precisa ser menor que o valor do resgate.'], $this->textos("//*[contains(@class,'campo__erro')]"));
        $this->assertSame(40000, $this->saldo('aplicacao'));
    }

    public function testToqueDuploGravaUmaVez(): void
    {
        $this->enviar('aplicar');
        $this->enviar('aplicar');

        $this->assertRedirect(self::LISTA . "/{$this->investimento}");
        $this->assertSame(50000, $this->saldo('aplicacao'));

        // O segundo toque no resgate já não acha saldo: mesmo assim, diz que foi salvo.
        $resgate = ['chave_envio' => self::chave(31), 'valor' => '300,00'];
        $this->enviar('resgatar', $resgate);
        $this->enviar('resgatar', $resgate);
        $this->assertRedirect(self::LISTA . "/{$this->investimento}");
        $this->assertFlashMessage('Este lançamento já foi gravado.');
        $this->assertSame(20000, $this->saldo('aplicacao'));
    }

    public function testResgatarDeUmaSemSaldoNaoEscolheOutraSozinho(): void
    {
        $vazia = $this->cadastrar('Sem dinheiro', '', 6);

        $this->get(self::LISTA . "/movimentar/resgatar?investimento=$vazia");

        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='investimento_id']/option[@value='']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//select[@name='investimento_id']/option[@value='{$this->investimento}'][@selected]"));
    }

    public function testExcluiPorMovimentacoesComDesfazer(): void
    {
        $this->enviar('resgatar', ['valor' => '300,00', 'imposto' => '12,00']);
        $id = $this->ultimo();

        $this->get("/pessoal/movimentacoes/$id");
        $this->assertResponseOk();
        $this->post("/pessoal/movimentacoes/$id/excluir", ['versao' => '1']);

        $this->assertFlashMessage('Movimentação excluída.');
        $this->assertSame([-40000, 40000], [$this->saldo('inter'), $this->saldo('aplicacao')]);
        $this->post("/pessoal/lancamentos/$id/restaurar");
        $this->assertSame([-11200, 10000], [$this->saldo('inter'), $this->saldo('aplicacao')]);
    }

    public function testAplicacaoComResgateDepoisNaoSaiNemPeloDesfazer(): void
    {
        $aporte = (int)$this->conexao->execute("SELECT id FROM lancamentos WHERE tipo = 'aporte'")->fetchColumn(0);
        $this->enviar('resgatar');
        $mensagem = 'Tem um resgate depois desta aplicação: exclua o resgate antes.';

        $this->post("/pessoal/movimentacoes/$aporte/excluir", ['versao' => '1']);
        $this->assertRedirect("/pessoal/movimentacoes/$aporte");
        $this->assertFlashMessage($mensagem);
        $this->post("/pessoal/lancamentos/$aporte/desfazer");
        $this->assertFlashMessage($mensagem);
        $this->assertSame(30000, $this->saldo('aplicacao'));
    }

    public function testExclusaoDoResgateNaoSeDesfazSeOSaldoJaFoiUsado(): void
    {
        $this->enviar('resgatar', ['valor' => '300,00']);
        $id = $this->ultimo();
        $this->post("/pessoal/movimentacoes/$id/excluir", ['versao' => '1']);
        $this->enviar('resgatar', ['chave_envio' => self::chave(31), 'valor' => '350,00']);

        $this->post("/pessoal/lancamentos/$id/restaurar");

        $this->assertFlashMessage('O saldo da aplicação já não cobre este resgate: não dá mais para desfazer.');
        $this->assertSame(5000, $this->saldo('aplicacao'));
    }

    public function testSemContaOuSemAplicacaoConvidaACadastrar(): void
    {
        $this->conexao->update('investimentos', ['excluida_em' => '2027-05-14 09:00:00'], ['id' => $this->investimento]);
        $this->get(self::LISTA . '/movimentar/aplicar');
        $this->assertSame(['Cadastre um investimento antes.'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->get(self::LISTA . '/movimentar/resgatar');
        $this->assertSame(['Nada para resgatar'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
    }
}
