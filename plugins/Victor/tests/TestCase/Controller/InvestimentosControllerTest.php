<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use Financeiro\Test\TestCase\View\Element\MenuTest;

/**
 * Investimentos em /pessoal/investimentos (HU-21): a lista, o cadastro com a aplicação
 * inicial, a edição, arquivar, reativar, excluir e o Desfazer. Hoje é 14 de maio de 2027.
 * Dados fictícios.
 */
class InvestimentosControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private const ENDERECO = '/pessoal/investimentos';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->ids['objetivo'] = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'objetivo',
            'nome' => 'Objetivo de exemplo',
        ]);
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
     * @return list<string>
     */
    private function textos(string $xpath): array
    {
        return array_map(
            fn($no): string => trim((string)preg_replace('/\s+/u', ' ', $no->textContent)),
            $this->nos($this->pagina(), $xpath),
        );
    }

    /**
     * @return array<string, string>
     */
    private function formulario(array $troca = []): array
    {
        return $troca + [
            'chave_envio' => self::chave(5),
            'nome' => 'Aplicação de exemplo',
            'banco' => 'inter',
            'tipo' => 'cdb',
            'objetivo_id' => (string)$this->ids['objetivo'],
            'resgate' => 'no_dia',
            'vence_em' => '',
            'valor' => '500,00',
            'conta_origem_id' => (string)$this->ids['conta_inter'],
            'data' => '2027-05-10',
        ];
    }

    private function cadastrar(array $troca = []): int
    {
        $this->post(self::ENDERECO . '/novo', $this->formulario($troca));

        return (int)$this->conexao->execute('SELECT MAX(id) FROM investimentos')->fetchColumn(0);
    }

    public function testSemInvestimentoConvidaACadastrar(): void
    {
        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Investimentos'], $this->textos('//h1'));
        $this->assertSame(['Nenhum investimento ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[contains(@class,'estado-vazio')]//a[@href='/pessoal/investimentos/novo']"));
        $this->assertSame(['Investimentos'], $this->textos(MenuTest::LATERAL . "[@aria-current='page']"));
        $this->assertResponseNotContains('Em breve');
    }

    public function testFormularioNovoTemOsCamposEAChave(): void
    {
        $this->get(self::ENDERECO . '/novo');

        $this->assertResponseOk();
        $this->assertSame(['Novo investimento'], $this->textos('//h1'));
        foreach (['nome', 'banco', 'tipo', 'objetivo_id', 'resgate', 'vence_em', 'valor', 'conta_origem_id', 'data', 'chave_envio'] as $campo) {
            $this->assertCount(1, $this->nos($this->pagina(), "//form//*[@name='$campo']"), $campo);
        }
        $this->assertSame(['Objetivo de exemplo'], $this->textos("//select[@name='objetivo_id']/option[@value!='']"));
        $this->assertSame(['Conta inter', 'Conta bradesco', 'Conta carteira'], $this->textos("//select[@name='conta_origem_id']/option[@value!='']"));
        $this->assertSame(['2027-05-14'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='data']")));
    }

    public function testCadastraEMostraNaListaComOSaldo(): void
    {
        $id = $this->cadastrar();

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Investimento cadastrado.');
        $this->assertSame(-50000, $this->saldo('inter'));
        $this->get(self::ENDERECO);
        $this->assertSame(
            ['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 500,00 + R$ 0,00'],
            $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"),
        );
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/investimentos/$id']"));
    }

    public function testEnvioRepetidoNaoDuplica(): void
    {
        $this->cadastrar();
        $this->post(self::ENDERECO . '/novo', $this->formulario(['nome' => 'Aplicação repetida']));

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Este investimento já foi cadastrado.');
        $this->assertSame(1, $this->contar('investimentos'));
    }

    public function testComErroVoltaAoFormularioComODigitado(): void
    {
        $this->post(self::ENDERECO . '/novo', $this->formulario(['nome' => '', 'valor' => 'dez']));

        $this->assertResponseOk();
        $this->assertFlashMessage('Não foi salvo. Confira 2 campos.');
        $this->assertSame(['dez'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='valor']")));
        $this->assertSame(self::chave(5), $this->nos($this->pagina(), "//input[@name='chave_envio']")[0]->getAttribute('value'));
        $this->assertSame(0, $this->contar('investimentos'));
    }

    public function testEditaSemMexerNoSaldo(): void
    {
        $id = $this->cadastrar();

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseOk();
        $this->assertSame(['Aplicação de exemplo'], array_map(fn($no): string => $no->getAttribute('value'), $this->nos($this->pagina(), "//input[@name='nome']")));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='valor']"));

        $this->post(self::ENDERECO . "/$id/editar", ['nome' => 'Aplicação renomeada', 'banco' => '', 'tipo' => 'acao', 'objetivo_id' => '', 'resgate' => 'outro', 'vence_em' => '']);

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Investimento salvo.');
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação renomeada Ação R$ 500,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-outros-titulo']//a[contains(@class,'linha')]"));
    }

    public function testObjetivoArquivadoNaoSePerdeAoSalvar(): void
    {
        $id = $this->cadastrar();
        $this->conexao->execute('UPDATE categorias SET arquivada_em = ? WHERE id = ?', ['2027-05-12 10:00:00', $this->ids['objetivo']]);

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertSame(['Objetivo de exemplo (arquivado)'], $this->textos("//select[@name='objetivo_id']/option[@selected]"));

        $this->post(self::ENDERECO . "/$id/editar", ['nome' => 'Aplicação renomeada', 'banco' => 'inter', 'tipo' => 'cdb', 'objetivo_id' => (string)$this->ids['objetivo'], 'resgate' => 'no_dia', 'vence_em' => '']);

        $this->assertRedirect(self::ENDERECO);
        $this->assertSame($this->ids['objetivo'], (int)$this->conexao->execute('SELECT objetivo_id FROM investimentos WHERE id = ?', [$id])->fetchColumn(0));
    }

    public function testTipoQueSaiuDaListaApareceComoOutro(): void
    {
        $this->cadastrar(['valor' => '']);
        $this->conexao->execute("UPDATE investimentos SET tipo = 'tipo_antigo'");

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 0,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"));
        $id = (int)$this->conexao->execute('SELECT MAX(id) FROM investimentos')->fetchColumn(0);
        $this->get(self::ENDERECO . "/$id");
        $this->assertResponseOk();
        $this->assertSame(['Outro'], $this->textos("//dl[contains(@class,'detalhe__dados')]/div[dt='Tipo']/dd"));
    }

    private function rendimento(int $investimento, int $centavos, string $data): void
    {
        // A requisição anterior fecha o perfil: a gravação direta precisa dele aberto.
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $conta = (int)$this->conexao->execute('SELECT conta_id FROM investimentos WHERE id = ?', [$investimento])->fetchColumn(0);
        $categoria = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos ' . $data]);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(60 + (int)substr($data, -2)),
            'tipo' => 'rendimento',
            'data' => $data,
            'valor_total_centavos' => abs($centavos),
            'linhas' => [
                ['conta_id' => $conta, 'valor_centavos' => $centavos],
                ['categoria_id' => $categoria, 'valor_centavos' => -$centavos, 'competencia' => substr($data, 0, 8) . '01'],
            ],
        ]);
    }

    public function testTopoBancosEEvolucao(): void
    {
        $inter = $this->cadastrar(['data' => '2027-03-10']);
        $this->rendimento($inter, 1250, '2027-05-12');
        $this->cadastrar(['chave_envio' => self::chave(6), 'nome' => 'Aplicação no Bradesco', 'banco' => 'bradesco', 'tipo' => 'fundo_imobiliario', 'objetivo_id' => '', 'resgate' => 'outro', 'valor' => '300,00', 'conta_origem_id' => (string)$this->ids['conta_bradesco'], 'data' => '2027-04-01']);

        $this->get(self::ENDERECO);

        $this->assertResponseOk();
        $this->assertSame(['Saldos informados por você em 12 de maio'], $this->textos("//p[contains(@class,'topo__subtitulo')]"));
        $this->assertSame(['Seu saldo', 'Você aplicou', 'Rendeu até agora'], $this->textos("//*[contains(@class,'investimentos__painel')]//dt"));
        $this->assertSame(['R$ 812,50', 'R$ 800,00', '+ R$ 12,50'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $this->assertSame(['No Inter, R$ 512,50', 'No Bradesco, R$ 300,00', 'Evolução do seu saldo'], $this->textos("//h2[contains(@class,'secao__titulo')]"));
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 512,50 + R$ 12,50'], $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"));
        $this->assertSame(['Aplicação no Bradesco Fundo imobiliário R$ 300,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-bradesco-titulo']//a[contains(@class,'linha')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//section[@aria-labelledby='banco-bradesco-titulo']//span[contains(@class,'linha__icone--bradesco')]/i[contains(@class,'ph-trend-up')]"));
        $this->assertSame(['jan', 'fev', 'mar', 'abr', 'mai'], $this->textos("//*[contains(@class,'grafico-linha__meses')]/li"));
        $this->assertSame(
            'Seu saldo no fim de cada mês: jan R$ 0,00, fev R$ 0,00, mar R$ 500,00, abr R$ 800,00, mai R$ 812,50.',
            $this->nos($this->pagina(), "//svg[contains(@class,'grafico-linha__plano')]")[0]->getAttribute('aria-label'),
        );
    }

    public function testDetalheComRegistrosESobre(): void
    {
        $id = $this->cadastrar(['vence_em' => '2029-01-02', 'resgate' => 'no_vencimento']);
        $this->rendimento($id, 2300, '2027-05-12');

        $this->get(self::ENDERECO . "/$id");

        $this->assertResponseOk();
        $this->assertSame(['Aplicação de exemplo'], $this->textos('//h1'));
        $this->assertSame(['Banco Inter, CDB'], $this->textos("//p[contains(@class,'topo__subtitulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[contains(@class,'topo__voltar')][@href='/pessoal/investimentos']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/investimentos/$id/editar']"));
        $this->assertSame(['R$ 523,00', 'R$ 500,00', '+ R$ 23,00 (4,6%)'], $this->textos("//*[contains(@class,'investimentos__painel')]//dd"));
        $this->assertSame(
            ['Saldo atualizado 12 de maio R$ 523,00 + R$ 23,00', 'Aporte 10 de maio, da Conta inter R$ 500,00'],
            $this->textos("//section[@aria-labelledby='registros-titulo']//*[contains(@class,'linha')][not(ancestor::*[contains(@class,'linha')])]"),
        );
        $this->assertSame(
            ['Objetivo Objetivo de exemplo', 'Tipo CDB', 'Resgate No vencimento', 'Vence em 2 de janeiro de 2029', 'Rendimento Bruto, informado por você'],
            $this->textos("//dl[contains(@class,'detalhe__dados')]/div"),
        );
        $this->assertSame(['Investimentos'], $this->textos(MenuTest::LATERAL . "[@aria-current='page']"));
    }

    public function testDetalheSemRegistro(): void
    {
        $id = $this->cadastrar(['valor' => '']);

        $this->get(self::ENDERECO . "/$id");

        $this->assertResponseOk();
        $this->assertSame(['Nenhum registro ainda.'], $this->textos("//*[contains(@class,'investimentos__nada')]"));
    }

    public function testComSaldoNaoArquiva(): void
    {
        $id = $this->cadastrar();

        $this->post(self::ENDERECO . "/$id/arquivar");

        $this->assertRedirect(self::ENDERECO . "/$id/editar");
        $this->assertFlashMessage('Esta aplicação ainda tem saldo: resgate tudo antes de arquivar.');
    }

    public function testSemSaldoArquivaEReativa(): void
    {
        $id = $this->cadastrar(['valor' => '']);

        $this->post(self::ENDERECO . "/$id/arquivar");
        $this->assertRedirect(self::ENDERECO);
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia, arquivado'], $this->textos("//section[@aria-labelledby='arquivados-titulo']//a[contains(@class,'linha')]"));
        $this->assertSame(['Nenhum investimento ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));

        $this->post(self::ENDERECO . "/$id/reativar");
        $this->assertFlashMessage('Investimento reativado.');
        $this->get(self::ENDERECO);
        $this->assertCount(0, $this->nos($this->pagina(), "//section[@aria-labelledby='arquivados-titulo']"));
    }

    public function testExcluirPedeConfirmacao(): void
    {
        $id = $this->cadastrar();

        $this->get(self::ENDERECO . "/$id/editar");

        $this->assertCount(1, $this->nos($this->pagina(), "//button[@data-modal='confirmar-excluir']"));
        $this->assertSame(
            ['Manter investimento', 'Excluir investimento'],
            $this->textos("//dialog[@id='confirmar-excluir']//form[@action='/pessoal/investimentos/$id/excluir']//button"),
        );
    }

    public function testExcluiDevolveODinheiroEDesfazVoltaComoEstava(): void
    {
        $id = $this->cadastrar();

        $this->post(self::ENDERECO . "/$id/excluir");

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Investimento excluído.');
        $this->assertSame("/pessoal/investimentos/$id/restaurar", $this->_requestSession->read('Flash.flash.0.params.desfazer'));
        $this->assertSame(0, $this->saldo('inter'));
        $this->get(self::ENDERECO);
        $this->assertSame(['Nenhum investimento ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//section[@aria-labelledby='arquivados-titulo']"));
        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseCode(404);

        $this->post(self::ENDERECO . "/$id/restaurar");

        $this->assertRedirect(self::ENDERECO);
        $this->assertFlashMessage('Exclusão desfeita.');
        $this->assertSame(-50000, $this->saldo('inter'));
        $this->get(self::ENDERECO);
        $this->assertSame(['Aplicação de exemplo Objetivo de exemplo, sai no mesmo dia R$ 500,00 + R$ 0,00'], $this->textos("//section[@aria-labelledby='banco-inter-titulo']//a[contains(@class,'linha')]"));
    }

    public function testAcoesSoPorPost(): void
    {
        $id = $this->cadastrar();

        foreach (['arquivar', 'reativar', 'excluir', 'restaurar'] as $acao) {
            $this->get(self::ENDERECO . "/$id/$acao");
            $this->assertResponseCode(404, $acao);
        }
    }

    public function testInvestimentoDeOutroPerfilDa404(): void
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'investimento', 'nome' => 'Aplicação da empresa']);
        $id = $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia']);

        $this->get(self::ENDERECO . "/$id/editar");
        $this->assertResponseCode(404);
        $this->get(self::ENDERECO . "/$id");
        $this->assertResponseCode(404);
        $this->post(self::ENDERECO . "/$id/excluir");
        $this->assertResponseCode(404);
    }
}
