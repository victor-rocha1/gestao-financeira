<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Faturas da empresa (HU-33 F8; Figma: Co-vr-faturas e Ce-vr-faturas): sem cartão, o estado
 * vazio com o cadastro; com cartão, a lista. Valores fictícios.
 */
class FaturasControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_vr']]);
        PerfilAberto::limpar();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    public function testSemCartaoMostraOEstadoVazioComOCadastro(): void
    {
        $this->get('/vr/faturas');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertSame(['Faturas'], $this->textos($html, '//h1'));
        $this->assertSame(
            ['A ' . Configure::read('identidade.empresa.nome') . ' ainda não tem cartão'],
            $this->textos($html, "//*[contains(@class,'estado-vazio__titulo')]"),
        );
        $this->assertNotSame([], $this->nos($html, "//a[@href='/vr/faturas/novo']"));
        $this->assertStringNotContainsString('Em breve', $html);
    }

    public function testCadastraOCartaoDaEmpresa(): void
    {
        $this->get('/vr/faturas/novo');
        $this->assertResponseOk();
        $this->assertSame(['Conta da empresa'], $this->textos($this->pagina(), "//select[@name='conta_pagamento_id']/option[@value!='']"));

        $this->post('/vr/faturas/novo', [
            'nome' => 'Cartão da empresa',
            'banco' => '',
            'limite' => '2.000,00',
            'dia_fechamento' => '3',
            'dia_vencimento' => '10',
            'conta_pagamento_id' => (string)$this->ids['conta_vr'],
        ]);

        $this->assertRedirect('/vr/faturas');
        $cartao = $this->conexao->execute(
            "SELECT c.nome, k.dia_fechamento FROM cartoes k JOIN contas c ON c.id = k.conta_id WHERE c.perfil_id = ?",
            [$this->ids['perfil_vr']],
        )->fetchAll('assoc');
        $this->assertSame([['nome' => 'Cartão da empresa', 'dia_fechamento' => 3]], array_map(
            fn(array $linha): array => ['nome' => $linha['nome'], 'dia_fechamento' => (int)$linha['dia_fechamento']],
            $cartao,
        ));

        $this->get('/vr/faturas');
        $this->assertSame(['Cartão da empresa'], $this->textos($this->pagina(), "//*[contains(@class,'linha__titulo')]"));
    }

    public function testCadastroComErroMostraOCampo(): void
    {
        $this->post('/vr/faturas/novo', ['nome' => '', 'dia_fechamento' => '', 'dia_vencimento' => '', 'conta_pagamento_id' => '']);

        $this->assertResponseOk();
        $this->assertNotSame([], $this->nos($this->pagina(), "//*[contains(@class,'error-message') or contains(@class,'campo__erro')]"));
    }

    public function testNaoMostraOCartaoDoPessoal(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão pessoal']);
        $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'dia_fechamento' => 5,
            'dia_vencimento' => 12,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 0,
        ]);

        $this->get('/vr/faturas');

        $this->assertStringNotContainsString('Cartão pessoal', $this->pagina());
    }
}
