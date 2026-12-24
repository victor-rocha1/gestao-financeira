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
 * Abertura (HU-32): tudo se cadastra, corrige e tira dentro do passo, sem sair dela. Dados fictícios.
 */
class CadastrarNaAberturaTest extends TestCase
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
        Chronos::setTestNow(new Chronos('2027-01-15 10:00:00', 'America/Sao_Paulo'));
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

    /**
     * @return array<string, mixed>|false
     */
    private function conta(string $nome): array|false
    {
        return $this->conexao->execute('SELECT * FROM contas WHERE nome = ?', [$nome])->fetch('assoc');
    }

    private function guardarId(string $apelido, string $nome): int
    {
        $conta = $this->conta($nome);
        $this->assertNotFalse($conta, "Conta $nome não foi criada");

        return $this->ids["conta_$apelido"] = (int)$conta['id'];
    }

    /**
     * @return array<string, string>
     */
    private function novoCartao(array $troca = []): array
    {
        return $troca + [
            'nome' => 'Cartão A', 'banco' => 'inter', 'limite' => '5.000,00', 'dia_fechamento' => '28',
            'dia_vencimento' => '5', 'conta_pagamento_id' => (string)$this->ids['conta_inter'],
        ];
    }

    public function testNenhumPassoMandaParaOutraTelaDeCadastro(): void
    {
        foreach (range(1, 7) as $passo) {
            $this->get(self::ABERTURA . "/$passo");
            $this->assertResponseOk();
            $this->assertSame([], array_map(
                fn($a): string => $a->getAttribute('href'),
                $this->nos($this->pagina(), "//*[contains(@class,'abertura__passo')]//a[not(starts-with(@href,'" . self::ABERTURA . "')) and not(starts-with(@href,'#')) and @href!='/pessoal']"),
            ), "Passo $passo");
        }
    }

    public function testPasso1ExplicaBancoECarteira(): void
    {
        $this->get(self::ABERTURA . '/1');

        $this->assertSame(['banco', 'carteira'], array_map(
            fn($campo): string => $campo->getAttribute('value'),
            $this->nos($this->pagina(), "//input[@type='radio'][@name='tipo']"),
        ));
        $this->assertSame(
            ['Conta corrente, digital ou poupança', 'Dinheiro vivo, em notas e moedas'],
            $this->textos($this->pagina(), "//label[contains(@class,'escolha__opcao')]//span[contains(@class,'escolha__ajuda')]"),
        );
    }

    public function testPasso1CriaAContaComOSaldoEFicaNoPasso(): void
    {
        $this->post(self::ABERTURA . '/1', [
            'saldos' => [$this->ids['conta_inter'] => '5.000,00'],
            'nome' => 'Poupança', 'tipo' => 'banco', 'banco' => 'bradesco', 'novo_saldo' => '250,00', 'adicionar' => '1',
        ]);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertFlashMessage('Adicionado: Poupança.');
        $this->guardarId('poupanca', 'Poupança');
        $this->assertSame(25000, $this->saldo('poupanca'));
        // O que já estava digitado nas outras contas não se perde.
        $this->assertSame(500000, $this->saldo('inter'));
        // O passo ainda não terminou: a Abertura volta nele.
        $this->assertSame(1, $this->passo());
        // Já aparece em Contas bancárias.
        $this->get('/pessoal/contas-bancarias');
        $this->assertResponseContains('Poupança');
    }

    public function testSalvarEContinuarTambemCriaAContaPreenchida(): void
    {
        $this->post(self::ABERTURA . '/1', ['nome' => 'Bolso', 'tipo' => 'carteira', 'novo_saldo' => '80,00']);

        $this->assertRedirect(self::ABERTURA . '/2');
        $this->guardarId('bolso', 'Bolso');
        $this->assertSame(8000, $this->saldo('bolso'));
        $this->assertSame(2, $this->passo());
    }

    public function testEnterGuardaEFicaNoPasso(): void
    {
        $this->get(self::ABERTURA . '/1');
        $primeiro = $this->nos($this->pagina(), "//form[contains(@class,'abertura__formulario')]//button[@type='submit']")[0];
        $this->assertSame('adicionar', $primeiro->getAttribute('name'));
        $this->assertSame('se-preenchido', $primeiro->getAttribute('value'));

        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '10,00'], 'nome' => '', 'adicionar' => 'se-preenchido']);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertFlashMessage('Guardado.');
        $this->assertSame(1000, $this->saldo('inter'));
    }

    public function testAdicionarSemNomeMostraOErroEMantemODigitado(): void
    {
        $this->post(self::ABERTURA . '/1', [
            'saldos' => [$this->ids['conta_inter'] => '5.000,00'],
            'nome' => '', 'tipo' => 'carteira', 'novo_saldo' => '80,00', 'adicionar' => '1',
        ]);

        $this->assertResponseOk();
        $this->assertSame(['Dê um nome para a conta.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//details[@id='adicionar'][@open]"));
        $this->assertSame('80,00', $this->nos($this->pagina(), "//input[@name='novo_saldo']")[0]->getAttribute('value'));
        $this->assertSame('5.000,00', $this->nos($this->pagina(), "//input[@name='saldos[{$this->ids['conta_inter']}]']")[0]->getAttribute('value'));
        $this->assertSame('carteira', $this->nos($this->pagina(), "//input[@name='tipo'][@checked]")[0]->getAttribute('value'));
        $this->assertSame(0, $this->saldo('inter'));
    }

    public function testNomeRepetidoMostraOErro(): void
    {
        $this->post(self::ABERTURA . '/1', ['nome' => 'Conta inter', 'tipo' => 'banco', 'banco' => '', 'novo_saldo' => '7,00', 'adicionar' => '1']);

        $this->assertResponseOk();
        $this->assertSame(['Já existe uma conta com esse nome.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='corrigindo']"));
    }

    public function testTirarCartaoSemDividaApaga(): void
    {
        $this->post(self::ABERTURA . '/3', $this->novoCartao());
        $id = (int)$this->conexao->execute('SELECT id FROM cartoes')->fetchColumn(0);

        $this->post(self::ABERTURA . '/3', ['cartoes' => [$id => ['fechada' => '', 'aberta' => '']], 'tirar' => (string)$id]);

        $this->assertFlashMessage('Tirado da Abertura: Cartão A.');
        $this->assertSame(0, $this->contar('cartoes'));
        $this->assertFalse($this->conta('Cartão A'));
    }

    public function testSaldoInvalidoNaoCriaAConta(): void
    {
        $this->post(self::ABERTURA . '/1', ['nome' => 'Bolso', 'tipo' => 'carteira', 'novo_saldo' => 'abc', 'adicionar' => '1']);

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor como 1.234,56.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertFalse($this->conta('Bolso'));
    }

    public function testPasso1SoAceitaBancoECarteira(): void
    {
        $this->post(self::ABERTURA . '/1', ['nome' => 'Tia', 'tipo' => 'pessoa', 'guardado_em_conta_id' => (string)$this->ids['conta_inter'], 'adicionar' => '1']);

        $this->assertResponseOk();
        $this->assertFalse($this->conta('Tia'));
    }

    public function testCorrigirAContaNoProprioPasso(): void
    {
        $id = $this->ids['conta_inter'];
        $this->get(self::ABERTURA . "/1?corrigir=$id");
        $this->assertCount(1, $this->nos($this->pagina(), "//details[@id='adicionar'][@open]"));
        $this->assertSame('Conta inter', $this->nos($this->pagina(), "//input[@name='nome']")[0]->getAttribute('value'));
        $this->assertSame((string)$id, $this->nos($this->pagina(), "//input[@name='corrigindo']")[0]->getAttribute('value'));

        $this->post(self::ABERTURA . '/1', ['corrigindo' => (string)$id, 'nome' => 'Inter novo', 'banco' => 'inter', 'saldos' => [$id => '10,00'], 'adicionar' => '1']);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertFlashMessage('Corrigido: Inter novo.');
        $this->assertSame($id, (int)$this->conta('Inter novo')['id']);
        $this->assertSame(1000, $this->saldo('inter'));
    }

    public function testTirarAContaZeraOSaldoELiberaONome(): void
    {
        $id = $this->ids['conta_inter'];
        $this->post(self::ABERTURA . '/1', ['saldos' => [$id => '5.000,00']]);

        $this->post(self::ABERTURA . '/1', ['tirar' => (string)$id]);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertFlashMessage('Tirado da Abertura: Conta inter.');
        $this->assertSame(0, $this->saldo('inter'));
        $this->assertSame(0, $this->saldo('patrimonio'));
        $this->get(self::ABERTURA . '/1');
        $this->assertCount(2, $this->nos($this->pagina(), "//input[starts-with(@name,'saldos[')]"));

        // O mesmo nome serve de novo.
        $this->post(self::ABERTURA . '/1', ['nome' => 'Conta inter', 'tipo' => 'carteira', 'novo_saldo' => '1,00', 'adicionar' => '1']);
        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertSame('carteira', $this->conta('Conta inter')['tipo']);
    }

    public function testTirarContaSemUsoApaga(): void
    {
        $this->post(self::ABERTURA . '/1', ['tirar' => (string)$this->ids['conta_carteira']]);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertSame([], $this->conexao->execute('SELECT id FROM contas WHERE id = ?', [$this->ids['conta_carteira']])->fetchAll());
    }

    public function testNaoTiraContaComDinheiroDeOutraPessoa(): void
    {
        $id = $this->ids['conta_inter'];
        $this->post(self::ABERTURA . '/1', ['saldos' => [$id => '5.000,00']]);
        $this->post(self::ABERTURA . '/2', ['terceiros' => [$this->ids['conta_mae'] => [$id => '300,00']]]);

        $this->post(self::ABERTURA . '/1', ['tirar' => (string)$id]);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertSame(500000, $this->saldo('inter'));
        $this->assertNull($this->conexao->execute('SELECT * FROM contas WHERE id = ?', [$id])->fetch('assoc')['arquivada_em']);
    }

    public function testNaoTiraContaQueJaTemLancamentoDe2027(): void
    {
        $this->inserir('lancamentos', $this->lancamentoCru());
        $lancamento = (int)$this->conexao->execute('SELECT MAX(id) FROM lancamentos')->fetchColumn(0);
        foreach ([['conta_id', 'conta_inter', -500], ['categoria_id', 'categoria_refeicao', 500]] as [$coluna, $qual, $valor]) {
            $this->inserir('linhas_lancamento', [
                'perfil_id' => $this->ids['perfil_pessoal'], 'lancamento_id' => $lancamento, $coluna => $this->ids[$qual], 'valor_centavos' => $valor,
            ] + ($coluna === 'categoria_id' ? ['competencia' => '2027-01-01'] : []));
        }

        $this->post(self::ABERTURA . '/1', ['tirar' => (string)$this->ids['conta_inter']]);

        $this->assertRedirect(self::ABERTURA . '/1');
        $this->assertFlashMessage('Conta inter já tem lançamentos fora da Abertura. Arquive em Contas bancárias.');
        $this->assertSame(-500, $this->saldo('inter'));
    }

    /**
     * @return array<string, mixed>
     */
    private function lancamentoCru(): array
    {
        return ['perfil_id' => $this->ids['perfil_pessoal'], 'chave_envio' => self::chave(90), 'tipo' => 'gasto', 'data' => '2027-01-10', 'valor_total_centavos' => 500];
    }

    public function testPasso2CriaAPessoaComODinheiroDela(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_bradesco'] => '1.000,00']]);

        $this->post(self::ABERTURA . '/2', [
            'nome' => 'Tia', 'guardado_em_conta_id' => (string)$this->ids['conta_bradesco'], 'novo_valor' => '300,00', 'adicionar' => '1',
        ]);

        $this->assertRedirect(self::ABERTURA . '/2');
        $this->assertSame('pessoa', $this->conta('Tia')['tipo']);
        $this->guardarId('tia', 'Tia');
        $this->assertSame(-30000, $this->saldo('tia'));
        $this->assertSame(-70000, $this->saldo('patrimonio'));
    }

    public function testPasso2MaisDoQueOSaldoNaoCriaAPessoa(): void
    {
        $this->post(self::ABERTURA . '/2', [
            'nome' => 'Tia', 'guardado_em_conta_id' => (string)$this->ids['conta_bradesco'], 'novo_valor' => '300,00', 'adicionar' => '1',
        ]);

        $this->assertResponseOk();
        $this->assertFlashMessage('O que é de Tia em Conta bradesco passa do saldo dela em 31/12/2026.');
        $this->assertFalse($this->conta('Tia'));
        $this->assertSame('Tia', $this->nos($this->pagina(), "//input[@name='nome']")[0]->getAttribute('value'));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='corrigindo']"));
    }

    public function testPasso3CriaOCartaoEPedeAFatura(): void
    {
        // Mesmo no "Salvar e continuar": falta a fatura do cartão que acabou de nascer.
        $this->post(self::ABERTURA . '/3', $this->novoCartao());

        $this->assertRedirect(self::ABERTURA . '/3');
        $this->assertFlashMessage('Adicionado: Cartão A. Agora informe quanto ele devia.');
        $this->get(self::ABERTURA . '/3');
        $this->assertCount(2, $this->nos($this->pagina(), "//input[starts-with(@name,'cartoes[')]"));
        $this->get('/pessoal/cartoes');
        $this->assertResponseContains('Cartão A');
    }

    public function testCorrigirETirarOCartao(): void
    {
        $this->post(self::ABERTURA . '/3', $this->novoCartao());
        $id = (int)$this->conexao->execute('SELECT id FROM cartoes')->fetchColumn(0);
        $this->guardarId('cartao', 'Cartão A');
        $this->post(self::ABERTURA . '/3', ['cartoes' => [$id => ['fechada' => '1.000,00', 'aberta' => '300,00']]]);
        $this->assertRedirect(self::ABERTURA . '/4');

        $this->get(self::ABERTURA . "/3?corrigir=$id");
        $this->assertSame('5.000,00', $this->nos($this->pagina(), "//input[@name='limite']")[0]->getAttribute('value'));

        $this->post(self::ABERTURA . '/3', ['tirar' => (string)$id]);
        $this->assertFlashMessage('Tirado da Abertura: Cartão A.');
        $this->assertSame(0, $this->saldo('cartao'));
        $this->get(self::ABERTURA . '/3');
        $this->assertCount(0, $this->nos($this->pagina(), "//input[starts-with(@name,'cartoes[')]"));
    }

    public function testCartaoComParceladaPedeParaTirarACompraAntes(): void
    {
        $this->post(self::ABERTURA . '/3', $this->novoCartao());
        $id = (int)$this->conexao->execute('SELECT id FROM cartoes')->fetchColumn(0);
        $this->post(self::ABERTURA . '/compras', [
            'chave_envio' => self::chave(7), 'cartao_id' => (string)$id, 'descricao' => 'Geladeira',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'data' => '2026-10-25', 'valor_parcela' => '240,00', 'total' => '12', 'faltam' => '10',
        ]);

        $this->post(self::ABERTURA . '/3', ['tirar' => (string)$id]);

        $this->assertFlashMessage('Cartão A já tem lançamentos fora da Abertura ou compras no passo 4. Tire as compras antes.');
    }

    public function testPasso5CriaOInvestimentoComOSaldo(): void
    {
        $this->post(self::ABERTURA . '/5', [
            'nome' => 'Reserva', 'banco' => 'inter', 'tipo' => 'porquinho', 'resgate' => 'no_dia', 'objetivo_id' => '', 'vence_em' => '',
            'pessoa_conta_id' => (string)$this->ids['conta_mae'], 'parte_pessoa' => '25', 'novo_saldo' => '1.000,00', 'adicionar' => '1',
        ]);

        $this->assertRedirect(self::ABERTURA . '/5');
        $this->guardarId('reserva', 'Reserva');
        $this->assertSame(100000, $this->saldo('reserva'));
        $this->assertSame(-25000, $this->saldo('mae'));

        $id = (int)$this->conexao->execute('SELECT id FROM investimentos')->fetchColumn(0);
        $this->post(self::ABERTURA . '/5', ['tirar' => (string)$id]);
        $this->assertFlashMessage('Tirado da Abertura: Reserva.');
        $this->assertSame(0, $this->saldo('reserva'));
        $this->assertSame(0, $this->saldo('mae'));
    }

    public function testPasso6CriaCorrigeETiraAContaFixa(): void
    {
        $this->get(self::ABERTURA . '/6?tipo=assinatura');
        $this->assertCount(1, $this->nos($this->pagina(), "//details[@id='adicionar'][@open]"));
        $this->assertSame('assinatura', $this->nos($this->pagina(), "//input[@name='tipo']")[0]->getAttribute('value'));

        $dados = [
            'tipo' => 'conta_fixa', 'nome' => 'Aluguel', 'valor' => '1.500,00', 'dia_vencimento' => '10',
            'conta_id' => (string)$this->ids['conta_inter'], 'categoria_id' => (string)$this->ids['categoria_refeicao'],
        ];
        $this->post(self::ABERTURA . '/6', $dados + ['adicionar' => '1']);
        $this->assertRedirect(self::ABERTURA . '/6');
        $this->assertFlashMessage('Adicionado: Aluguel.');
        $id = (int)$this->conexao->execute('SELECT id FROM recorrencias')->fetchColumn(0);

        $this->get(self::ABERTURA . "/6?corrigir=$id");
        $this->assertSame('Aluguel', $this->nos($this->pagina(), "//input[@name='nome']")[0]->getAttribute('value'));
        $this->post(self::ABERTURA . '/6', ['corrigindo' => (string)$id, 'nome' => 'Aluguel novo', 'adicionar' => '1'] + $dados);
        $this->assertFlashMessage('Corrigido: Aluguel novo.');

        $this->post(self::ABERTURA . '/6', ['tirar' => (string)$id]);
        $this->assertRedirect(self::ABERTURA . '/6');
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testOndeEPagaDizOQueECadaUm(): void
    {
        $this->post(self::ABERTURA . '/3', $this->novoCartao());

        foreach ([self::ABERTURA . '/6?tipo=conta_fixa', '/pessoal/contas-fixas/nova'] as $endereco) {
            $this->get($endereco);
            $grupos = array_map(fn($grupo): string => $grupo->getAttribute('label'), $this->nos($this->pagina(), "//select[@name='conta_id']/optgroup"));
            $this->assertSame(['Sai da conta ou da carteira na hora', 'Entra na fatura do cartão de crédito'], $grupos, $endereco);
            $this->assertSame(
                ['Conta inter (banco)', 'Conta bradesco (banco)', 'Conta carteira (dinheiro vivo)', 'Cartão A (cartão de crédito)'],
                $this->textos($this->pagina(), "//select[@name='conta_id']/optgroup/option"),
                $endereco,
            );
        }
    }

    public function testTravadaNaoCadastraNemTira(): void
    {
        $this->post(self::ABERTURA . '/7');

        $this->get(self::ABERTURA . '/1');
        $this->assertCount(0, $this->nos($this->pagina(), "//details[@id='adicionar']"));
        $this->post(self::ABERTURA . '/1', ['nome' => 'Bolso', 'tipo' => 'carteira', 'adicionar' => '1']);
        $this->assertFlashMessage('A Abertura está travada. Reabra para mudar.');
        $this->assertFalse($this->conta('Bolso'));
        $this->post(self::ABERTURA . '/1', ['tirar' => (string)$this->ids['conta_carteira']]);
        $this->assertNotFalse($this->conta('Conta carteira'));
    }

    public function testNaoTiraContaDeOutroPerfil(): void
    {
        $this->post(self::ABERTURA . '/1', ['tirar' => (string)$this->ids['conta_vr']]);

        $this->assertNotFalse($this->conta('Conta da empresa'));
        $this->assertNull($this->conta('Conta da empresa')['arquivada_em']);
    }

    public function testInicioDizEmQuePassoParou(): void
    {
        $this->post(self::ABERTURA . '/1', ['saldos' => [$this->ids['conta_inter'] => '10,00']]);

        $this->get('/pessoal');

        $this->assertSame(['Falta terminar a Abertura'], $this->textos($this->pagina(), "//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertResponseContains('Você parou no passo 2 de 7');

        // Do passo 3 em diante o Início já funciona, mas continua lembrando até travar.
        $this->post(self::ABERTURA . '/2');
        $this->get('/pessoal');
        $this->assertSame(['Falta terminar a Abertura'], $this->textos($this->pagina(), "//*[contains(@class,'aviso-fixo__titulo')]"));
        $this->post(self::ABERTURA . '/7');
        $this->get('/pessoal');
        $this->assertResponseNotContains('Falta terminar a Abertura');
    }

    public function testNovaContaExplicaOsTresTipos(): void
    {
        $this->get('/pessoal/contas-bancarias/nova');

        $this->assertSame(
            ['Conta corrente, digital ou poupança', 'Dinheiro vivo, em notas e moedas', 'Dinheiro de outra pessoa guardado com você'],
            $this->textos($this->pagina(), "//label[contains(@class,'escolha__opcao')]//span[contains(@class,'escolha__ajuda')]"),
        );
        foreach (['/pessoal/cartoes/novo', '/pessoal/investimentos/novo'] as $url) {
            $this->assertCount(1, $this->nos($this->pagina(), "//main//a[@href='$url']"));
        }
    }

    public function testPasso5PerguntaSeJaEstavaNoSaldoDaContaEDesconta(): void
    {
        $inter = (string)$this->ids['conta_inter'];
        $this->post(self::ABERTURA . '/1', ['saldos' => [$inter => '5.000,00']]);
        $novo = ['nome' => 'Reserva', 'banco' => 'inter', 'tipo' => 'porquinho', 'resgate' => 'no_dia', 'objetivo_id' => '', 'vence_em' => '', 'novo_saldo' => '3.000,00', 'adicionar' => '1'];

        // Sem resposta, não grava: contaria duas vezes sem ninguém perceber.
        $this->post(self::ABERTURA . '/5', $novo + ['novo_conta' => '']);
        $this->assertResponseOk();
        $this->assertFalse($this->conta('Reserva'));
        $this->assertResponseContains('Diga se este dinheiro já estava no saldo de uma conta.');

        $this->post(self::ABERTURA . '/5', $novo + ['novo_conta' => $inter]);
        $this->assertRedirect(self::ABERTURA . '/5');
        $this->guardarId('reserva', 'Reserva');
        $this->assertSame([200000, 300000], [$this->saldo('inter'), $this->saldo('reserva')]);

        // O passo mostra a conta feita e a resposta guardada.
        $id = (int)$this->conexao->execute('SELECT id FROM investimentos')->fetchColumn(0);
        $this->get(self::ABERTURA . '/5');
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='investimentos[$id][conta]']/option[@selected][@value='$inter']"));
        $this->assertStringContainsString(
            'Conta inter: R$ 5.000,00 no passo 1, menos R$ 3.000,00 investidos. Na conta ficam R$ 2.000,00.',
            str_replace("\u{a0}", ' ', html_entity_decode($this->pagina())),
        );
        // E o passo 1 continua com o total digitado, explicando o que sobra.
        $this->get(self::ABERTURA . '/1');
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='saldos[$inter]'][@value='5.000,00']"));
        $this->assertStringContainsString('ficam R$ 2.000,00', str_replace("\u{a0}", ' ', html_entity_decode($this->pagina())));

        $this->post(self::ABERTURA . '/5', ['investimentos' => [$id => ['saldo' => '3.000,00', 'aplicado' => '', 'conta' => 'fora']]]);
        $this->assertSame([500000, 300000], [$this->saldo('inter'), $this->saldo('reserva')]);
    }

    public function testPasso5SemSaldoEmContaNaoPergunta(): void
    {
        $this->get(self::ABERTURA . '/5');

        $this->assertSame([], $this->nos($this->pagina(), "//select[@name='novo_conta']"));
    }

    public function testTirarInvestimentoDevolveOValorParaAConta(): void
    {
        $inter = (string)$this->ids['conta_inter'];
        $this->post(self::ABERTURA . '/1', ['saldos' => [$inter => '5.000,00']]);
        $this->post(self::ABERTURA . '/5', [
            'nome' => 'Reserva', 'banco' => 'inter', 'tipo' => 'porquinho', 'resgate' => 'no_dia', 'objetivo_id' => '', 'vence_em' => '',
            'novo_saldo' => '3.000,00', 'novo_conta' => $inter, 'adicionar' => '1',
        ]);
        $id = (string)$this->conexao->execute('SELECT id FROM investimentos')->fetchColumn(0);

        $this->post(self::ABERTURA . '/5', ['tirar' => $id]);

        $this->assertSame(500000, $this->saldo('inter'));
    }
}
