<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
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
        $this->assertSame(['Alterado', 'Lançado'], $this->textos($this->pagina(), "//*[contains(@class,'detalhe__historico')]//*[contains(@class,'linha__titulo')]"));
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

    public function testTransferenciaSeCorrigeExcluindo(): void
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $id = (new MovimentarConta(new GravarLancamento(new Date('2027-05-14'))))->transferir([
            'valor_centavos' => 1000, 'origem_id' => $this->ids['conta_inter'], 'destino_id' => $this->ids['conta_bradesco'],
            'data' => new Date('2027-05-10'), 'descricao' => null, 'chave_envio' => self::chave(9),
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
}
