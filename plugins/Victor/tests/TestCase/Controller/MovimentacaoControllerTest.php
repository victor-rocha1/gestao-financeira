<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\PagarFatura;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarConta;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Detalhe, edição e exclusão de uma movimentação (HU-12). Dados fictícios.
 */
class MovimentacaoControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const LISTA = '/pessoal/movimentacoes';

    private ?Chronos $antes = null;

    private int $gasto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        $this->conexao->update('categorias', ['nome' => 'Restaurantes', 'icone' => 'fork-knife', 'cor' => 'rosa'], ['id' => $this->ids['categoria_refeicao']]);
        $this->ids['refeicao'] = $this->inserir('categorias', ['perfil_id' => $pessoal, 'grupo' => 'gasto', 'categoria_pai_id' => $this->ids['categoria_refeicao'], 'nome' => 'Refeição']);
        $this->conexao->update('contas', ['nome' => 'Inter'], ['id' => $this->ids['conta_inter']]);
        $this->gasto = (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => 8200,
            'categoria_id' => $this->ids['refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-03'),
            'descricao' => 'Jantar de aniversário',
            'chave_envio' => self::chave(1),
        ])->id;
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
     * @param array<string, mixed> $troca
     * @return array<string, mixed>
     */
    private function edicao(array $troca = []): array
    {
        return $troca + [
            'versao' => '1',
            'valor' => '90,00',
            'categoria_id' => (string)$this->ids['refeicao'],
            'conta_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-03',
            'descricao' => 'Jantar de aniversário',
        ];
    }

    public function testListaAbreODetalhe(): void
    {
        $this->get(self::LISTA);

        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'movimentacao')][@href='" . self::LISTA . "/{$this->gasto}']"));
    }

    public function testDetalheComEditarExcluirEHistorico(): void
    {
        $this->post(self::LISTA . "/{$this->gasto}/editar", $this->edicao(['descricao' => 'Jantar']));

        $this->get(self::LISTA . "/{$this->gasto}");

        $this->assertResponseOk();
        // A gaveta abre sobre a lista; o h1 da tela continua o de Movimentações.
        $this->assertSame(['Refeição'], $this->textos($this->pagina(), "//dialog[contains(@class,'gaveta')]//h2[contains(@class,'gaveta__titulo')]"));
        $this->assertSame(['R$ 90,00'], $this->textos($this->pagina(), "//*[contains(@class,'detalhe__valor')]"));
        $this->assertSame(['Descrição', 'Data', 'Conta', 'Categoria', 'De quem é'], $this->textos($this->pagina(), "//dl[contains(@class,'detalhe__dados')]/div/dt"));
        $this->assertSame(['Jantar', '3 de maio de 2027', 'Inter', 'Restaurantes', 'Meu'], $this->textos($this->pagina(), "//dl[contains(@class,'detalhe__dados')]/div/dd"));
        // O histórico diz o que mudou (HU-36).
        $this->assertSame(['Valor alterado de R$ 82,00 para R$ 90,00', 'Descrição alterada', 'Lançado'], $this->textos($this->pagina(), "//*[contains(@class,'detalhe__historico')]//*[contains(@class,'linha__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::LISTA . "/{$this->gasto}/editar'][contains(.,'Editar gasto')]"));
        // Excluir pede confirmação e mostra o efeito no saldo antes.
        $this->assertCount(1, $this->nos($this->pagina(), "//dialog//form[@action='" . self::LISTA . "/{$this->gasto}/excluir']//input[@name='versao'][@value='2']"));
        $this->assertStringContainsString('O saldo de Inter passa de -R$ 90,00 para R$ 0,00.', $this->pagina());
    }

    public function testEditarDe82Para90EDesfazer(): void
    {
        $this->get(self::LISTA . "/{$this->gasto}/editar");
        $this->assertResponseOk();
        $this->assertSame('82,00', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
        $this->assertSame(['Salvar alterações'], $this->textos($this->pagina(), "//form[contains(@class,'lancar')]//button[@type='submit']"));

        $this->post(self::LISTA . "/{$this->gasto}/editar", $this->edicao());

        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Alterações salvas');
        $this->assertSame("/pessoal/lancamentos/{$this->gasto}/desfazer-edicao", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(-9000, $this->saldo('inter'));

        $this->configRequest(['headers' => ['Referer' => 'http://localhost' . self::LISTA]]);
        $this->post("/pessoal/lancamentos/{$this->gasto}/desfazer-edicao");
        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Alteração desfeita.');
        $this->assertSame(-8200, $this->saldo('inter'));
    }

    public function testEdicaoEmDoisAparelhos(): void
    {
        $this->post(self::LISTA . "/{$this->gasto}/editar", $this->edicao());
        $this->post(self::LISTA . "/{$this->gasto}/editar", $this->edicao(['valor' => '70,00']));

        $this->assertResponseOk();
        $this->assertFlashMessage('Este lançamento foi alterado em outro aparelho. Atualize a página para ver a versão atual.');
        $this->assertSame(-9000, $this->saldo('inter'));
    }

    public function testEdicaoComErroMostraOsCampos(): void
    {
        $this->post(self::LISTA . "/{$this->gasto}/editar", $this->edicao(['valor' => '']));

        $this->assertResponseOk();
        $this->assertSame(['Informe um valor maior que zero.'], $this->textos($this->pagina(), "//*[contains(@class,'campo__erro')]"));
        $this->assertSame(-8200, $this->saldo('inter'));
    }

    public function testExcluirEDesfazer(): void
    {
        $this->post(self::LISTA . "/{$this->gasto}/excluir", ['versao' => '1']);

        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Movimentação excluída.');
        $this->assertSame("/pessoal/lancamentos/{$this->gasto}/restaurar", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(0, $this->saldo('inter'));
        // O registro fica no histórico.
        $this->assertSame(1, $this->contar('lancamentos'));

        $this->post("/pessoal/lancamentos/{$this->gasto}/restaurar");
        $this->assertFlashMessage('Exclusão desfeita.');
        $this->assertSame(-8200, $this->saldo('inter'));
    }

    public function testExcluidoNaoAbreODetalhe(): void
    {
        $this->post(self::LISTA . "/{$this->gasto}/excluir", ['versao' => '1']);

        $this->get(self::LISTA . "/{$this->gasto}");

        $this->assertResponseCode(404);
    }

    public function testDeOutroPerfilDa404(): void
    {
        $vr = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_vr'], 'grupo' => 'gasto', 'nome' => 'Gasto da empresa']);
        PerfilAberto::definir($this->ids['perfil_vr']);
        $daEmpresa = (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => 100, 'categoria_id' => $vr, 'conta_id' => $this->ids['conta_vr'],
            'data' => new Date('2027-05-10'), 'descricao' => null, 'chave_envio' => self::chave(8),
        ])->id;
        PerfilAberto::limpar();

        foreach ([self::LISTA . "/$daEmpresa", self::LISTA . "/$daEmpresa/editar", self::LISTA . '/999999'] as $endereco) {
            $this->get($endereco);
            $this->assertResponseCode(404, $endereco);
        }
        $this->post(self::LISTA . "/$daEmpresa/excluir", ['versao' => '1']);
        $this->assertResponseCode(404);
    }

    private function transferir(int $centavos): int
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $id = (new MovimentarConta(new GravarLancamento(new Date('2027-05-14'))))->transferir([
            'valor_centavos' => $centavos, 'origem_id' => $this->ids['conta_inter'], 'destino_id' => $this->ids['conta_bradesco'],
            'data' => new Date('2027-05-10'), 'descricao' => null, 'chave_envio' => self::chave(9),
        ])->id;
        PerfilAberto::limpar();

        return $id;
    }

    /**
     * HU-36 (A2): a transferência se edita na gaveta; trocar a conta devolve o valor à antiga, e
     * o histórico diz o que mudou.
     */
    public function testEditarTransferenciaNaGaveta(): void
    {
        $id = $this->transferir(1000);

        $this->get(self::LISTA . "/$id");
        $this->assertResponseOk();
        $this->assertStringNotContainsString('Para corrigir, exclua e lance de novo.', $this->pagina());
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::LISTA . "/$id/editar'][contains(.,'Editar transferência')]"));

        $this->get(self::LISTA . "/$id/editar");
        $this->assertResponseOk();
        $this->assertSame(['Editar transferência'], $this->textos($this->pagina(), "//dialog[contains(@class,'gaveta')]//h2[contains(@class,'gaveta__titulo')]"));
        $this->assertSame('10,00', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
        $this->assertSame((string)$this->ids['conta_bradesco'], $this->nos($this->pagina(), "//select[@name='destino_id']/option[@selected]")[0]->getAttribute('value'));
        $this->assertSame(['Salvar transferência'], $this->textos($this->pagina(), "//form[contains(@class,'lancar')]//button[@type='submit']"));

        $this->post(self::LISTA . "/$id/editar", [
            'versao' => '1',
            'valor' => '15,00',
            'origem_id' => (string)$this->ids['conta_inter'],
            'destino_id' => (string)$this->ids['conta_carteira'],
            'data' => '2027-05-10',
            'descricao' => '',
        ]);

        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Alterações salvas');
        $this->assertSame("/pessoal/lancamentos/$id/desfazer-edicao", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(-8200 - 1500, $this->saldo('inter'));
        $this->assertSame(0, $this->saldo('bradesco'));
        $this->assertSame(1500, $this->saldo('carteira'));

        $this->get(self::LISTA . "/$id");
        $this->assertSame(
            ['Valor alterado de R$ 10,00 para R$ 15,00', 'Destino alterado de Conta bradesco para Conta carteira', 'Lançado'],
            $this->textos($this->pagina(), "//*[contains(@class,'detalhe__historico')]//*[contains(@class,'linha__titulo')]"),
        );
    }

    /**
     * Entrada, retirada, ajuste e aplicação abrem cada um com o seu formulário.
     */
    public function testCadaTipoAbreOSeuFormulario(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $gravar = new GravarLancamento(new Date('2027-05-14'));
        $movimentar = new MovimentarConta($gravar);
        $base = ['data' => new Date('2027-05-12'), 'descricao' => null, 'pessoa_id' => null, 'categoria_id' => null];
        $entrada = $movimentar->entrada(['valor_centavos' => 30000, 'conta_id' => $this->ids['conta_bradesco'], 'pessoa_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave(20)] + $base)->id;
        $retirada = $movimentar->retirada(['valor_centavos' => 5000, 'conta_id' => $this->ids['conta_bradesco'], 'destino_id' => $this->ids['conta_mae'], 'pessoa_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave(21)] + $base)->id;
        $ajuste = $movimentar->ajustar(['conta_id' => $this->ids['conta_inter'], 'saldo_centavos' => 0, 'motivo' => 'Outro motivo', 'descricao' => null, 'data' => new Date('2027-05-14'), 'chave_envio' => self::chave(22)])->id;
        $investimento = (new CadastrarInvestimento($gravar, new Date('2027-05-14')))->criar([
            'nome' => 'Aplicação de exemplo', 'banco' => 'inter', 'tipo' => 'cdb', 'objetivo_id' => '', 'resgate' => 'no_dia',
            'vence_em' => '', 'valor' => '100,00', 'conta_origem_id' => (string)$this->ids['conta_inter'], 'data' => '2027-05-02', 'chave_envio' => self::chave(23),
        ]);
        $aporte = (new AplicarOuResgatar($gravar, new Date('2027-05-14')))->aplicar([
            'valor_centavos' => 2000, 'data' => new Date('2027-05-13'), 'descricao' => null, 'conta_id' => $this->ids['conta_inter'],
            'investimento_id' => $investimento->id, 'chave_envio' => self::chave(24),
        ])->id;
        PerfilAberto::limpar();

        $esperados = [
            $entrada => ['Editar entrada', 'Salvar entrada', 'de_quem', (string)$this->ids['conta_mae']],
            $retirada => ['Editar retirada', 'Salvar retirada', 'destino_id', (string)$this->ids['conta_mae']],
            $ajuste => ['Editar ajuste', 'Salvar ajuste', null, null],
            $aporte => ['Editar aplicação', 'Salvar aplicação', 'conta_id', (string)$this->ids['conta_inter']],
        ];
        foreach ($esperados as $id => [$titulo, $botao, $campo, $valor]) {
            $this->get(self::LISTA . "/$id/editar");
            $this->assertResponseOk($titulo);
            $this->assertSame([$titulo], $this->textos($this->pagina(), "//dialog[contains(@class,'gaveta')]//h2[contains(@class,'gaveta__titulo')]"), $titulo);
            $this->assertSame([$botao], $this->textos($this->pagina(), "//form[contains(@class,'lancar')]//button[@type='submit']"), $titulo);
            if ($campo !== null) {
                $escolhida = $this->nos($this->pagina(), "//select[@name='$campo']//option[@selected]");
                $this->assertCount(1, $escolhida, $titulo);
                $this->assertSame($valor, $escolhida[0]->getAttribute('value'), $titulo);
            }
        }
        // O ajuste começa com o saldo de hoje (o Inter ficou em zero e depois aplicou R$ 120,00).
        $this->get(self::LISTA . "/$ajuste/editar");
        $this->assertSame('-120,00', $this->nos($this->pagina(), "//input[@name='saldo']")[0]->getAttribute('value'));
        $this->post(self::LISTA . "/$ajuste/editar", ['versao' => '1', 'saldo' => '10,00', 'descricao' => 'Tarifa devolvida']);
        $this->assertRedirect(self::LISTA);
        $this->assertSame(1000, $this->saldo('inter'));
    }

    /**
     * Recusada pela Action, a edição fica na gaveta com o motivo.
     */
    public function testRetiradaMaiorQueODisponivelFicaNaGaveta(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $movimentar = new MovimentarConta(new GravarLancamento(new Date('2027-05-14')));
        $base = ['data' => new Date('2027-05-12'), 'descricao' => null, 'categoria_id' => null, 'pessoa_id' => $this->ids['conta_mae']];
        $movimentar->entrada(['valor_centavos' => 30000, 'conta_id' => $this->ids['conta_bradesco'], 'chave_envio' => self::chave(30)] + $base);
        $retirada = $movimentar->retirada(['valor_centavos' => 5000, 'conta_id' => $this->ids['conta_bradesco'], 'destino_id' => $this->ids['conta_mae'], 'chave_envio' => self::chave(31)] + $base)->id;
        PerfilAberto::limpar();

        $this->post(self::LISTA . "/$retirada/editar", [
            'versao' => '1',
            'valor' => '300,01',
            'conta_id' => (string)$this->ids['conta_bradesco'],
            'de_quem' => (string)$this->ids['conta_mae'],
            'destino_id' => (string)$this->ids['conta_mae'],
            'data' => '2027-05-12',
            'descricao' => '',
        ]);

        $this->assertResponseOk();
        $this->assertFlashMessage('Maior que o disponível: R$ 300,00 dela nesta conta.');
        $this->assertSame(['Editar retirada'], $this->textos($this->pagina(), "//dialog[contains(@class,'gaveta')]//h2[contains(@class,'gaveta__titulo')]"));
        $this->assertSame(25000, $this->saldo('bradesco'));
    }

    /**
     * O que não tem forma conhecida (aqui, uma entrada dividida em duas categorias) continua
     * pedindo para excluir e lançar de novo.
     */
    public function testSemFormaConhecidaSeCorrigeExcluindo(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $outra = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'entrada', 'nome' => 'Outra entrada']);
        $id = (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(40),
            'tipo' => 'receita',
            'data' => '2027-05-10',
            'descricao' => null,
            'valor_total_centavos' => 1000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => 1000],
                ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -600, 'competencia' => '2027-05-01'],
                ['categoria_id' => $outra, 'valor_centavos' => -400, 'competencia' => '2027-05-01'],
            ],
        ])->id;
        PerfilAberto::limpar();

        $this->get(self::LISTA . "/$id");

        $this->assertResponseOk();
        $this->assertStringContainsString('Para corrigir, exclua e lance de novo.', $this->pagina());
        $this->assertCount(0, $this->nos($this->pagina(), "//a[contains(@href,'/editar')]"));
        $this->get(self::LISTA . "/$id/editar");
        $this->assertResponseCode(404);
    }

    /**
     * A compra se exclui na fatura, onde as parcelas de faturas fechadas ficam travadas (HU-20).
     */
    public function testCompraNoCartaoNaoSeExcluiELevaAFatura(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo', 'banco' => 'inter']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 150000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
        // 3 parcelas: abril e maio já fecharam (dia 8); junho está aberta.
        $compra = (new LancarCompraNoCartao(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => 9000,
            'categoria_id' => $this->ids['refeicao'],
            'cartao_id' => $cartao,
            'parcelas' => 3,
            'data' => new Date('2027-04-02'),
            'descricao' => null,
            'chave_envio' => self::chave(9),
        ])->id;
        PerfilAberto::limpar();
        $naFatura = "/pessoal/cartoes/$cartao/faturas/2027-06/compras/$compra";

        $this->get(self::LISTA . "/$compra");

        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@id='detalhe-movimentacao']//a[@href='$naFatura']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//dialog[@id='confirmar-excluir']"));
        $this->get($naFatura);
        $this->assertResponseOk();

        $this->post(self::LISTA . "/$compra/excluir", ['versao' => '1']);

        $this->assertRedirect($naFatura);
        $this->assertFlashMessage('Compra no cartão se exclui na fatura.');
        $this->assertSame(1, (int)$this->conexao->execute('SELECT COUNT(*) FROM lancamentos WHERE id = ? AND deleted_at IS NULL', [$compra])->fetchColumn(0));
    }

    private function dividido(): int
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $id = (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
            'valor_centavos' => 30000,
            'categoria_id' => $this->ids['refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-10'),
            'descricao' => null,
            'chave_envio' => self::chave(40),
            'pessoa_id' => $this->ids['conta_mae'],
            'parte_centavos' => 10000,
        ])->id;
        PerfilAberto::limpar();

        return $id;
    }

    private function naCategoria(): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(l.valor_centavos), 0) FROM linhas_lancamento l
             JOIN lancamentos x ON x.id = l.lancamento_id AND x.deleted_at IS NULL
             WHERE l.categoria_id = ?',
            [$this->ids['refeicao']],
        )->fetchColumn(0);
    }

    public function testGastoDivididoMostraAParteEEditaComOHistorico(): void
    {
        $id = $this->dividido();

        $this->get(self::LISTA . "/$id");
        $this->assertContains('Meu, com R$ 100,00 de Conta mae', $this->textos($this->pagina(), "//dl[contains(@class,'detalhe__dados')]/div/dd"));

        $this->get(self::LISTA . "/$id/editar");
        $this->assertSame((string)$this->ids['conta_mae'], $this->nos($this->pagina(), "//select[@name='de_quem']/option[@selected]")[0]->getAttribute('value'));
        $this->assertSame('100,00', $this->nos($this->pagina(), "//input[@name='parte']")[0]->getAttribute('value'));

        $this->post(self::LISTA . "/$id/editar", $this->edicao([
            'valor' => '300,00', 'data' => '2027-05-10', 'descricao' => '',
            'de_quem' => (string)$this->ids['conta_mae'], 'parte' => '120,00',
        ]));
        $this->assertRedirect(self::LISTA);
        $this->assertSame(12000, $this->saldo('mae'));

        $this->get(self::LISTA . "/$id");
        $this->assertSame(['Parte de Conta mae alterada de R$ 100,00 para R$ 120,00', 'Lançado'], $this->textos($this->pagina(), "//*[contains(@class,'detalhe__historico')]//*[contains(@class,'linha__titulo')]"));
    }

    public function testRecebiDeVoltaDaLojaAbateACategoria(): void
    {
        $this->get(self::LISTA . "/{$this->gasto}");
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='" . self::LISTA . "/{$this->gasto}/devolver'][contains(.,'Recebi de volta')]"));

        $this->get(self::LISTA . "/{$this->gasto}/devolver");
        $this->assertResponseOk();
        $this->assertSame(['Recebi de volta'], $this->textos($this->pagina(), "//dialog[contains(@class,'gaveta')]//h2[contains(@class,'gaveta__titulo')]"));
        $this->assertSame('82,00', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
        $this->assertSame(['A loja ou quem me reembolsou'], $this->textos($this->pagina(), "//select[@name='quem']/option"));

        $this->post(self::LISTA . "/{$this->gasto}/devolver", [
            'chave_envio' => self::chave(41), 'quem' => 'loja', 'valor' => '20,00',
            'onde' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14', 'descricao' => '',
        ]);

        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Recebido de volta, R$ 20,00');
        $this->assertSame(-6200, $this->saldo('inter'));
        $this->assertSame(6200, $this->naCategoria());
        $this->get(self::LISTA);
        $this->assertContains('Estorno. Refeição', $this->textos($this->pagina(), "//*[@class='movimentacao__detalhe']"));
    }

    public function testRecebiDeVoltaDaPessoaAbateOQueElaDeve(): void
    {
        $id = $this->dividido();

        $this->get(self::LISTA . "/$id/devolver");
        $this->assertSame(['A loja ou quem me reembolsou', 'Conta mae, a parte dela'], $this->textos($this->pagina(), "//select[@name='quem']/option"));

        $this->post(self::LISTA . "/$id/devolver", [
            'chave_envio' => self::chave(42), 'quem' => (string)$this->ids['conta_mae'], 'valor' => '100,01',
            'onde' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14', 'descricao' => '',
        ]);
        $this->assertResponseOk();
        $this->assertFlashMessage('Maior que o que Conta mae deve: R$ 100,00.');

        $this->post(self::LISTA . "/$id/devolver", [
            'chave_envio' => self::chave(42), 'quem' => (string)$this->ids['conta_mae'], 'valor' => '100,00',
            'onde' => (string)$this->ids['conta_inter'], 'data' => '2027-05-14', 'descricao' => '',
        ]);
        $this->assertRedirect(self::LISTA);
        $this->assertSame(0, $this->saldo('mae'));
        $this->assertSame(-28200, $this->saldo('inter'));
        $this->get(self::LISTA);
        $this->assertContains('Conta mae devolveu', $this->textos($this->pagina(), "//*[@class='movimentacao__titulo']"));
    }

    public function testSoGastoRecebeDeVolta(): void
    {
        $id = $this->transferir(1000);

        $this->get(self::LISTA . "/$id");
        $this->assertStringNotContainsString('Recebi de volta', $this->pagina());
        $this->get(self::LISTA . "/$id/devolver");
        $this->assertResponseCode(404);
    }

    /**
     * O pagamento de fatura se corrige pelo valor: o restante que passou para a próxima se acerta.
     */
    public function testCorrigeOValorDoPagamentoDaFatura(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 150000, 'dia_fechamento' => 8, 'dia_vencimento' => 16,
        ]);
        $gravar = new GravarLancamento(new Date('2027-05-14'));
        (new LancarCompraNoCartao($gravar))->executar([
            'valor_centavos' => 60000, 'categoria_id' => $this->ids['refeicao'], 'cartao_id' => $cartao, 'parcelas' => 1,
            'data' => new Date('2027-05-05'), 'descricao' => null, 'chave_envio' => self::chave(41),
        ]);
        $antes = $this->saldo('inter');
        $id = (new PagarFatura($gravar))->executar($cartao, new Date('2027-05-01'), [
            'valor_centavos' => 4000, 'conta_id' => $this->ids['conta_inter'], 'data' => new Date('2027-05-14'),
            'juros_centavos' => 0, 'juros_categoria_id' => null, 'chave_envio' => self::chave(42),
        ])['pagamento']->id;
        PerfilAberto::limpar();

        $this->get(self::LISTA . "/$id/editar");
        $this->assertResponseOk();
        $this->assertSame('40,00', $this->nos($this->pagina(), "//input[@name='valor']")[0]->getAttribute('value'));
        $this->post(self::LISTA . "/$id/editar", ['versao' => '1', 'valor' => '900,00']);
        $this->assertResponseOk();
        $this->assertStringContainsString('Maior que o que falta pagar: R$ 600,00.', $this->pagina());
        $this->post(self::LISTA . "/$id/editar", ['versao' => '1', 'valor' => '400,00']);

        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Valor corrigido: R$ 400,00');
        $this->assertSame($antes - 40000, $this->saldo('inter'));
        $this->post("/pessoal/lancamentos/$id/desfazer-edicao");
        $this->assertSame($antes - 4000, $this->saldo('inter'));
    }

    public function testSaldoDeAberturaLevaATelaDele(): void
    {
        $id = $this->inserir('lancamentos', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'abertura', 'data' => '2026-12-31', 'valor_total_centavos' => 1000,
            'chave_envio' => self::chave(43), 'versao' => 1, 'parcelas' => 1,
        ]);

        $this->get(self::LISTA . "/$id");

        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/abertura'][contains(.,'Corrigir saldo inicial')]"));
        $this->assertStringNotContainsString('exclua e lance de novo', $this->pagina());
    }
}
