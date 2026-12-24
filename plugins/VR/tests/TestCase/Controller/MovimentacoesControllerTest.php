<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Movimentações da empresa (HU-33 F5; Figma: Co-vr-movimentac-o-es): a mesma tela do Pessoal,
 * só com os lançamentos da empresa; a retirada do sócio se exclui nos dois perfis. Valores
 * fictícios.
 */
class MovimentacoesControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $empresa = (string)Configure::read('identidade.empresa.nome');
        $vr = $this->ids['perfil_vr'];
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $vr]);
        $this->ids['projetos'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
        $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'entrada', 'nome' => 'Retirada da ' . $empresa]);
        $gravar = new GravarLancamento(new Date('2027-05-14'));
        $this->gravarNoPerfil($this->ids['perfil_pessoal'], fn() => $gravar->criar($this->despesa(1000, 'inter', 70)));
        $this->gravarNoPerfil($vr, fn() => $gravar->criar([
            'chave_envio' => self::chave(90),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'descricao' => 'Entrada da empresa',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_vr'], 'valor_centavos' => 100000],
                ['categoria_id' => $this->ids['projetos'], 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]));
        $this->ids['retirada'] = $this->gravarNoPerfil($vr, fn() => (new MovimentarSocio($gravar, $vr, $this->ids['perfil_pessoal'], 'Retirada da ' . $empresa, 'Colocado na ' . $empresa))
            ->retirar([
                'chave_envio' => self::chave(91),
                'valor_centavos' => 30000,
                'data' => new Date('2027-05-10'),
                'descricao' => 'Retirada de teste',
                'conta_id' => $this->ids['conta_vr'],
                'pessoal_conta_id' => $this->ids['conta_inter'],
            ])->id);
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

    private function gravarNoPerfil(int $perfil, callable $operacao): mixed
    {
        PerfilAberto::definir($perfil);

        return $operacao();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    public function testListaSoOsLancamentosDaEmpresa(): void
    {
        $this->get('/vr/movimentacoes');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertStringContainsString('Entrada da empresa', $html);
        $this->assertStringContainsString('Retirada de teste', $html);
        $this->assertStringNotContainsString('Categoria refeicao', $html);
        $this->assertStringNotContainsString('Em breve', $html);
        $this->assertSame([], $this->nos($html, "//main//a[starts-with(@href,'/pessoal/movimentacoes/')]"));
        $this->assertNotSame([], $this->nos($html, "//main//a[@href='/vr/movimentacoes/{$this->ids['retirada']}']"));
    }

    public function testCadaPerfilVeOSeuLadoDaRetirada(): void
    {
        $this->get('/vr/movimentacoes');
        $this->assertStringContainsString('Retirada do sócio', $this->pagina());
        $this->assertStringNotContainsString('retirada_socio', $this->pagina());

        $this->get('/pessoal/movimentacoes');
        $this->assertStringContainsString('Retirada da ' . Configure::read('identidade.empresa.nome'), $this->pagina());
        $this->assertStringNotContainsString('retirada_socio', $this->pagina());
    }

    public function testExcluirARetiradaTiraOsDoisLados(): void
    {
        $this->assertSame(70000, $this->saldo('vr'));
        $this->assertSame(29000, $this->saldo('inter'));

        $this->post("/vr/movimentacoes/{$this->ids['retirada']}/excluir", ['versao' => '1']);

        $this->assertRedirect('/vr/movimentacoes');
        $this->assertFlashMessage('Movimentação excluída.');
        $this->assertSame(100000, $this->saldo('vr'));
        $this->assertSame(-1000, $this->saldo('inter'));
    }

    public function testNoPessoalARetiradaSoSeExcluiPelaEmpresa(): void
    {
        $pessoal = (int)$this->conexao->execute(
            "SELECT id FROM lancamentos WHERE perfil_id = ? AND tipo = 'retirada_socio'",
            [$this->ids['perfil_pessoal']],
        )->fetch('assoc')['id'];

        $this->post("/pessoal/movimentacoes/$pessoal/excluir", ['versao' => '1']);

        $this->assertFlashMessage('Esta retirada ou aporte também está no outro perfil: mude pela tela da empresa, que muda os dois.');
        $this->assertSame(29000, $this->saldo('inter'));
    }

    public function testCorrigirOValorDaRetiradaMudaOsDoisPerfis(): void
    {
        $id = $this->ids['retirada'];
        $this->get("/vr/movimentacoes/$id");
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/vr/movimentacoes/$id/editar'][contains(.,'Corrigir valor')]"));

        $this->post("/vr/movimentacoes/$id/editar", ['versao' => '1', 'valor' => '30,00']);

        $this->assertRedirect('/vr/movimentacoes');
        $this->assertSame(97000, $this->saldo('vr'));
        $this->assertSame(3000 - 1000, $this->saldo('inter'));
        // Uma tela antiga não grava por cima.
        $this->post("/vr/movimentacoes/$id/editar", ['versao' => '1', 'valor' => '50,00']);
        $this->assertSame(97000, $this->saldo('vr'));
    }
}
