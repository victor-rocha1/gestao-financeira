<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\TestSuite\IntegrationTestTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Cartões em /pessoal/cartoes (HU-15): a lista, o cadastro, a edição e o arquivamento.
 * Dados fictícios.
 */
class CartoesControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/cartoes';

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
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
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

    public function testListaOsCartoesComDiasELimite(): void
    {
        $id = $this->criarCartao();
        $this->criarCartao('Cartão da empresa', 'perfil_vr');

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Cartão de exemplo'], $this->textos($this->pagina(), "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Fecha dia 8, vence dia 16'], $this->textos($this->pagina(), "//*[contains(@class,'linha__descricao')]"));
        $this->assertResponseContains('R$ 1.500,00');
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/cartoes/$id/editar']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/cartoes/novo']"));
        $this->assertResponseNotContains('Cartão da empresa');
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
}
