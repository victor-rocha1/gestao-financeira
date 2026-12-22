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
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Relatórios da empresa (HU-33 F7; Figma: Co-vr-relato-rios): a mesma tela do Pessoal, com
 * "Sobrou dinheiro na empresa?", "De onde veio o dinheiro?" e "Com o que a empresa gastou?",
 * só com os lançamentos da empresa. Valores fictícios.
 */
class RelatoriosControllerTest extends TestCase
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
        $vr = $this->ids['perfil_vr'];
        $this->conexao->update('perfis', ['abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $vr]);
        $ferramentas = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'gasto', 'nome' => 'Ferramentas e assinaturas']);
        $projetos = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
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
                ['categoria_id' => $projetos, 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]);
        (new LancarGasto($gravar))->executar([
            'valor_centavos' => 21000,
            'categoria_id' => $ferramentas,
            'conta_id' => $this->ids['conta_vr'],
            'data' => new Date('2027-05-05'),
            'descricao' => null,
            'chave_envio' => self::chave(91),
        ]);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $gravar->criar($this->despesa(5000, 'inter', 92));
        PerfilAberto::limpar();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    public function testMesDaEmpresaComAsEntradasEOsGastosDela(): void
    {
        $empresa = (string)Configure::read('identidade.empresa.nome');

        $this->get('/vr/relatorios');

        $this->assertResponseOk();
        $html = (string)$this->_response->getBody();
        $this->assertStringContainsString("Sobrou dinheiro na $empresa?", $html);
        $this->assertStringContainsString('De onde veio o dinheiro?', $html);
        $this->assertStringContainsString("Com o que a $empresa gastou?", $html);
        $this->assertStringContainsString('Projetos', $html);
        $this->assertStringContainsString('Ferramentas e assinaturas', $html);
        $this->assertStringContainsString('só os gastos da empresa', $html);
        $this->assertStringNotContainsString('Categoria refeicao', $html);
        $this->assertStringNotContainsString('Em breve', $html);
        $this->assertSame([], $this->nos($html, "//main//a[starts-with(@href,'/pessoal/movimentacoes?')]"));
    }

    public function testAnoDaEmpresaAbre(): void
    {
        $this->get('/vr/relatorios/ano');

        $this->assertResponseOk();
        $this->assertStringContainsString('Ano todo', (string)$this->_response->getBody());
    }
}
