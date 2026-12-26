<?php
declare(strict_types=1);

namespace VR\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Início da empresa (HU-33 F4; Figma: Co-vr-ini-cio e Co-vr-ini-cio-sem-lanc-amentos): o livre
 * no caixa, o mês, os próximos pagamentos e as categorias. Valores fictícios.
 */
class InicioDaEmpresaTest extends TestCase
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
        // A conta fixa fica numa categoria sem gasto no mês: um gasto na categoria dela a marcaria paga.
        $this->ids['contabilidade'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Contabilidade']);
        $this->ids['projetos'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
        $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'entrada', 'nome' => 'Retirada da ' . $this->empresa]);
        PerfilAberto::limpar();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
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

    private function movimentarOMes(): void
    {
        $vr = $this->ids['perfil_vr'];
        PerfilAberto::definir($vr);
        $gravar = new GravarLancamento(new Date('2027-05-14'));
        $gravar->criar([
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
        (new LancarGasto($gravar))->executar([
            'valor_centavos' => 21000,
            'categoria_id' => $this->ids['ferramentas'],
            'conta_id' => $this->ids['conta_vr'],
            'data' => new Date('2027-05-05'),
            'descricao' => null,
            'chave_envio' => self::chave(91),
        ]);
        (new MovimentarSocio($gravar, $vr, $this->ids['perfil_pessoal'], 'Retirada da ' . $this->empresa, 'Colocado na ' . $this->empresa))->retirar([
            'chave_envio' => self::chave(92),
            'valor_centavos' => 30000,
            'data' => new Date('2027-05-10'),
            'descricao' => null,
            'conta_id' => $this->ids['conta_vr'],
            'pessoal_conta_id' => $this->ids['conta_inter'],
        ]);
        $this->inserir('recorrencias', [
            'perfil_id' => $vr,
            'nome' => 'Contabilidade',
            'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['contabilidade'],
            'conta_id' => $this->ids['conta_vr'],
            'valor_centavos' => 18000,
            'dia_vencimento' => 17,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);
        $this->inserir('reservas', ['perfil_id' => $vr, 'conta_id' => $this->ids['conta_vr'], 'nome' => 'Impostos', 'valor_centavos' => 5000]);
        PerfilAberto::limpar();
    }

    public function testSemLancamentoMostraOEstadoVazioEOLivre(): void
    {
        $this->get('/vr');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertStringContainsString('Livre no caixa da ' . $this->empresa, $html);
        $this->assertStringContainsString('Nada lançado em maio', $html);
        $this->assertNotSame([], $this->nos($html, "//a[@href='/vr/lancar']"));
        $this->assertStringNotContainsString('Próximos pagamentos', $html);
    }

    public function testMostraOLivreOMesEOsProximosPagamentos(): void
    {
        $this->movimentarOMes();

        $this->get('/vr');

        $this->assertResponseOk();
        $html = $this->pagina();
        // Saldo 1.000 − 210 − 300 = 490; livre = 490 − 180 (a pagar) − 50 (impostos) = 260.
        $this->assertSame(['R$ 260,00'], $this->textos($html, "//p[contains(@class,'inicio__livre')]"));
        $this->assertStringContainsString('É o que sobra dos R$ 490,00 da conta', $html);
        // As mesmas cores do Pessoal: azul o livre, marinho o que falta pagar, azul-claro o reservado.
        $this->assertSame(['principal', 'pendentes', 'reservas'], array_map(fn($no): string => (string)preg_replace('/^.*--/', '', $no->getAttribute('class')), $this->nos($html, '//polygon')));
        $this->assertSame(
            ['R$ 1.000,00', 'R$ 210,00', 'R$ 300,00', 'R$ 490,00'],
            $this->textos($html, "//*[contains(@class,'inicio-vr__valor')]"),
        );
        $this->assertStringContainsString('Maio na ' . $this->empresa, $html);
        $this->assertStringContainsString('Contabilidade', $html);
        $this->assertStringContainsString('Em 3 dias', $html);
        $this->assertStringContainsString('Com o que a ' . $this->empresa . ' gastou', $html);
    }

    public function testValoresOcultosEOOlho(): void
    {
        $this->movimentarOMes();
        PerfilAberto::limpar();
        $this->conexao->update('users', ['valores_ocultos' => 1], ['id' => $this->ids['usuario']]);

        $this->get('/vr');

        $this->assertResponseOk();
        $this->assertStringContainsString('R$ ••••', $this->pagina());
        $this->assertDoesNotMatchRegularExpression('/R\$\s*(<[^>]*>\s*)*\d/', $this->pagina());
        $olho = $this->nos($this->pagina(), "//form[@action='/vr/configuracoes/valores']//button");
        $this->assertSame('Mostrar valores', $olho[0]->getAttribute('aria-label'));
    }

    public function testAvisaOQueVenceEmTresDias(): void
    {
        $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_vr'],
            'nome' => 'Vence em dois dias',
            'valor_centavos' => 1000,
            'vence_em' => '2027-05-16',
            'competencia' => '2027-05-01',
            'categoria_id' => $this->ids['ferramentas'],
        ]);

        $this->get('/vr');

        $aviso = implode(' ', $this->textos($this->pagina(), "//*[contains(@class,'aviso-fixo')]"));
        $this->assertStringContainsString('Vence em dois dias, em 2 dias', $aviso);
    }
}
