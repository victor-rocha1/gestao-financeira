<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Lançar da empresa (HU-33 F2 e F3; Figma: Co-vr-lanc-ar-gasto, Co-vr-lanc-ar-entrada e
 * Co-vr-lanc-ar-retirada): gasto, entrada, aporte e retirada do sócio, com o Livre no aviso e o
 * Desfazer. Valores fictícios.
 */
class LancamentosControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private ?Chronos $antes = null;

    private string $empresa = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->empresa = (string)Configure::read('identidade.empresa.nome');
        $vr = $this->ids['perfil_vr'];
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $vr]);
        $this->ids['ferramentas'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Ferramentas e assinaturas']);
        $this->ids['projetos'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
        $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'entrada', 'nome' => 'Retirada da ' . $this->empresa]);
        PerfilAberto::definir($vr);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(90),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'descricao' => 'Entrada de teste',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_vr'], 'valor_centavos' => 100000],
                ['categoria_id' => $this->ids['projetos'], 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]);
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
    private function envio(array $troca = []): array
    {
        return $troca + [
            'chave_envio' => self::chave(900),
            'voltar' => '/vr',
            'valor' => '100,00',
            'conta_id' => (string)$this->ids['conta_vr'],
            'data' => '2027-05-14',
            'descricao' => '',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lancamentos(): array
    {
        return $this->conexao->execute(
            'SELECT id, tipo, perfil_id, chave_envio FROM lancamentos WHERE deleted_at IS NULL ORDER BY id',
        )->fetchAll('assoc');
    }

    public function testAbasEAsCategoriasDaEmpresa(): void
    {
        $this->get('/vr/lancar');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertSame(['Gasto', 'Entrada', 'Retirada'], $this->textos($html, "//nav[contains(@class,'abas')]//a"));
        $this->assertCount(3, $this->nos($html, "//nav[contains(@class,'abas')]//a[contains(@href,'?voltar=%2Fvr')]"), 'Trocar de aba não perde a volta.');
        $this->assertStringContainsString('Ferramentas e assinaturas', $html);
        $this->assertStringNotContainsString('Categoria refeicao', $html);
        $this->assertStringNotContainsString('Em breve', $html);
        $this->assertSame(['Salvar gasto'], $this->textos($html, "//button[@type='submit']"));
        // "Livre na empresa depois de salvar": o de agora vem do banco; o Alpine tira o valor digitado.
        $this->assertCount(1, $this->nos($html, "//*[@x-data='livreDepois'][@data-livre='100000'][@data-sinal='-1']"));
        $this->assertStringContainsString('Agora são R$ 1.000,00', $html);
    }

    public function testLancaGastoEAvisaOLivreComDesfazer(): void
    {
        $this->post('/vr/lancar', $this->envio(['categoria_id' => (string)$this->ids['ferramentas']]));

        $this->assertRedirect('/vr');
        $id = (int)end($this->lancamentos())['id'];
        $this->assertSame(['tipo' => 'gasto', 'perfil_id' => $this->ids['perfil_vr']], array_intersect_key(
            $this->conexao->execute('SELECT tipo, perfil_id FROM lancamentos WHERE id = ?', [$id])->fetch('assoc'),
            ['tipo' => 1, 'perfil_id' => 1],
        ));
        $this->assertSame(90000, $this->saldo('vr'));
        $this->assertFlashMessage(sprintf('Ferramentas e assinaturas, R$ 100,00, salvo. Livre no caixa da %s: R$ 900,00', $this->empresa));
        $this->assertSame("/vr/lancamentos/$id/desfazer", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
    }

    public function testValorZeroOuTextoNaoGrava(): void
    {
        foreach (['0,00', 'abc', ''] as $valor) {
            $this->post('/vr/lancar', $this->envio(['valor' => $valor, 'categoria_id' => (string)$this->ids['ferramentas']]));
            $this->assertResponseOk();
            $this->assertCount(1, $this->lancamentos(), "valor $valor");
        }
    }

    public function testCategoriaDoPessoalNaoServeNaEmpresa(): void
    {
        $this->post('/vr/lancar', $this->envio(['categoria_id' => (string)$this->ids['categoria_refeicao']]));

        $this->assertResponseOk();
        $this->assertCount(1, $this->lancamentos());
    }

    public function testEntradaGravaReceitaDaEmpresa(): void
    {
        $this->get('/vr/lancar/entrada');
        $this->assertResponseOk();
        $this->assertSame(['Projetos', 'Aporte do sócio'], $this->textos($this->pagina(), "//label[contains(@class,'chip')]"));

        $this->post('/vr/lancar/entrada', $this->envio(['valor' => '500,00', 'categoria_id' => (string)$this->ids['projetos']]));

        $this->assertRedirect('/vr');
        $this->assertSame('receita', end($this->lancamentos())['tipo']);
        $this->assertSame(150000, $this->saldo('vr'));
        $this->assertFlashMessage(sprintf('Projetos, R$ 500,00, salvo. Livre no caixa da %s: R$ 1.500,00', $this->empresa));
    }

    public function testEnvioRepetidoGravaUmaVez(): void
    {
        $envio = $this->envio(['valor' => '500,00', 'categoria_id' => (string)$this->ids['projetos']]);
        $this->post('/vr/lancar/entrada', $envio);
        $this->post('/vr/lancar/entrada', $envio);

        $this->assertCount(2, $this->lancamentos());
        $this->assertFlashMessage('Este lançamento já foi gravado.');
    }

    public function testRetiradaGravaNosDoisPerfisENaoEGasto(): void
    {
        $this->get('/vr/lancar/retirada');
        $this->assertResponseOk();
        $this->assertStringContainsString('Não é gasto da empresa.', $this->pagina());
        $this->assertNotSame([], $this->nos($this->pagina(), "//select[@name='pessoal_conta_id']/option[@value='{$this->ids['conta_inter']}']"));

        $this->post('/vr/lancar/retirada', $this->envio(['valor' => '300,00', 'pessoal_conta_id' => (string)$this->ids['conta_inter']]));

        $this->assertRedirect('/vr');
        $lancamentos = $this->lancamentos();
        $this->assertSame(['retirada_socio', 'retirada_socio'], array_column(array_slice($lancamentos, 1), 'tipo'));
        $this->assertSame($lancamentos[1]['chave_envio'], $lancamentos[2]['chave_envio']);
        $this->assertSame(70000, $this->saldo('vr'));
        $this->assertSame(30000, $this->saldo('inter'));
        $this->assertFlashMessage(sprintf('Retirada, R$ 300,00, salvo. Livre no caixa da %s: R$ 700,00', $this->empresa));
    }

    public function testRetiradaMaiorQueOSaldoERecusada(): void
    {
        $this->post('/vr/lancar/retirada', $this->envio(['valor' => '5.000,00', 'pessoal_conta_id' => (string)$this->ids['conta_inter']]));

        $this->assertResponseOk();
        $this->assertCount(1, $this->lancamentos());
        $this->assertFlashMessage('Maior que o disponível: R$ 1.000,00 nesta conta.');
    }

    public function testRetiradaSemContaDoPessoalMostraErroNoCampo(): void
    {
        $this->post('/vr/lancar/retirada', $this->envio(['valor' => '300,00', 'pessoal_conta_id' => '']));

        $this->assertResponseOk();
        $this->assertCount(1, $this->lancamentos());
        $this->assertResponseContains('Escolha a conta do perfil Pessoal.');
    }

    public function testAporteSaiDoPessoalEEntraNaEmpresa(): void
    {
        $this->post('/vr/lancar/entrada', $this->envio([
            'valor' => '200,00',
            'categoria_id' => 'aporte',
            'pessoal_conta_id' => (string)$this->ids['conta_inter'],
        ]));

        $this->assertRedirect('/vr');
        $this->assertSame(['aporte_socio', 'aporte_socio'], array_column(array_slice($this->lancamentos(), 1), 'tipo'));
        $this->assertSame(120000, $this->saldo('vr'));
        $this->assertSame(-20000, $this->saldo('inter'));
    }

    public function testDesfazerDaRetiradaTiraOsDoisLados(): void
    {
        $this->post('/vr/lancar/retirada', $this->envio(['valor' => '300,00', 'pessoal_conta_id' => (string)$this->ids['conta_inter']]));
        $id = (int)$this->lancamentos()[1]['id'];

        $this->post("/vr/lancamentos/$id/desfazer");

        $this->assertRedirect();
        $this->assertCount(1, $this->lancamentos());
        $this->assertSame(100000, $this->saldo('vr'));
        $this->assertSame(0, $this->saldo('inter'));
        $this->assertFlashMessage('Lançamento desfeito.');
    }

    public function testDesfazerSoPorPost(): void
    {
        $this->get('/vr/lancamentos/1/desfazer');

        $this->assertResponseCode(404);
    }
}
