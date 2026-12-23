<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\MovimentarConta;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Configurações do Pessoal (HU-37): preferências, valores ocultos no Início, tema, aviso de
 * vencimento, prazo do livre, pessoas e dados. Dados fictícios.
 */
class PreferenciasTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LancamentosDeExemploTrait;
    use LerHtmlTrait;

    private const TELA = '/pessoal/configuracoes';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->conexao->update('perfis', ['abertura_passo' => 8, 'abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_pessoal']]);
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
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
     * @return array<string, mixed>
     */
    private function usuario(): array
    {
        return (array)$this->conexao->execute('SELECT * FROM users WHERE id = ?', [$this->ids['usuario']])->fetch('assoc');
    }

    private function preferir(string $campo, mixed $valor): void
    {
        $this->conexao->update('users', [$campo => $valor], ['id' => $this->ids['usuario']]);
    }

    private function contaAvulsa(string $nome, int $centavos, string $vence): void
    {
        $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => $nome,
            'valor_centavos' => $centavos,
            'vence_em' => $vence,
            'competencia' => substr($vence, 0, 7) . '-01',
            'categoria_id' => $this->ids['categoria_refeicao'],
        ]);
    }

    /**
     * @return array<string, string> Nome do interruptor => aria-checked.
     */
    private function interruptores(): array
    {
        $estados = [];
        foreach ($this->nos($this->pagina(), "//button[@role='switch']") as $botao) {
            $estados[trim((string)$botao->getAttribute('aria-label'))] = $botao->getAttribute('aria-checked');
        }

        return $estados;
    }

    public function testMostraOEstadoDeCadaPreferencia(): void
    {
        $this->get(self::TELA);

        $this->assertResponseOk();
        $this->assertSame([
            'Abrir com valores ocultos' => 'false',
            'Tema escuro' => 'false',
            'Seguir o aparelho' => 'false',
            'Avisar três dias antes do vencimento' => 'true',
        ], $this->interruptores());
        $this->assertSame(['O 5º dia útil do mês seguinte'], $this->textos($this->pagina(), "//select[@name='livre_ate']/option[@selected]"));
        $this->assertStringNotContainsString('próxima etapa', $this->pagina());
    }

    /**
     * @return array<string, array{string, string, mixed}>
     */
    public static function escolhas(): array
    {
        return [
            'valores ocultos' => ['valores_ocultos', '1', 1],
            'tema escuro' => ['tema', 'escuro', 'escuro'],
            'tema do aparelho' => ['tema', 'sistema', 'sistema'],
            'sem aviso' => ['dias_aviso_vencimento', '', null],
        ];
    }

    #[DataProvider('escolhas')]
    public function testGravaAPreferenciaESoEla(string $campo, string $enviado, mixed $gravado): void
    {
        $antes = $this->usuario();

        $this->post(self::TELA . '/preferencias', [$campo => $enviado, 'email' => 'outro@exemplo.invalido', 'versao_sessao' => '9']);

        $this->assertRedirect(self::TELA);
        $depois = $this->usuario();
        $this->assertEquals($gravado, $depois[$campo]);
        unset($antes[$campo], $depois[$campo], $antes['updated_at'], $depois['updated_at']);
        $this->assertSame($antes, $depois);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidas(): array
    {
        return [
            'tema que não existe' => ['tema', 'roxo'],
            'tema em lista' => ['tema', ['escuro']],
            'dias demais' => ['dias_aviso_vencimento', '400'],
            'dias em texto' => ['dias_aviso_vencimento', 'dois'],
            'ocultos em texto' => ['valores_ocultos', 'talvez'],
            'prazo que não existe' => ['livre_ate', 'nunca'],
        ];
    }

    #[DataProvider('invalidas')]
    public function testRecusaOQueNaoExiste(string $campo, mixed $valor): void
    {
        $antes = $this->usuario();

        $this->post(self::TELA . '/preferencias', [$campo => $valor]);

        $this->assertRedirect(self::TELA);
        $this->assertFlashMessage('Não foi possível guardar a preferência. Tente de novo.');
        $this->assertSame($antes, $this->usuario());
    }

    public function testCalcularOLivreAte(): void
    {
        $this->post(self::TELA . '/preferencias', ['livre_ate' => 'fim_do_mes']);

        $this->assertRedirect(self::TELA);
        $this->assertSame('fim_do_mes', $this->conexao->execute('SELECT livre_ate FROM perfis WHERE id = ?', [$this->ids['perfil_pessoal']])->fetchColumn(0));
        $this->assertNotSame('fim_do_mes', $this->conexao->execute('SELECT livre_ate FROM perfis WHERE id = ?', [$this->ids['perfil_vr']])->fetchColumn(0));
    }

    public function testTemaNoHtml(): void
    {
        foreach (['claro' => '', 'escuro' => 'escuro', 'sistema' => 'sistema'] as $tema => $esperado) {
            $this->preferir('tema', $tema);

            $this->get(self::TELA);

            $atributo = $esperado === '' ? '' : ' data-tema="' . $esperado . '"';
            $this->assertStringContainsString('<html lang="pt-BR"' . $atributo . '>', $this->pagina(), $tema);
            $this->assertCount($tema === 'sistema' ? 1 : 0, $this->nos($this->pagina(), "//script[contains(@src,'/js/tema.js')]"), $tema);
        }
    }

    public function testAbreOInicioComValoresOcultos(): void
    {
        $this->receita(123456, '2027-05-05');
        $this->gasto($this->ids['categoria_refeicao'], 6543, '2027-05-06');
        $this->contaAvulsa('Conta de exemplo', 7700, '2027-05-15');
        $this->preferir('valores_ocultos', 1);

        $this->get('/pessoal');

        $principal = implode(' ', $this->textos($this->pagina(), '//main'));
        $this->assertStringContainsString('R$ ••••', $principal);
        // Nenhum valor vai na página, nem escondido: nem em R$, nem em centavos num atributo.
        $this->assertDoesNotMatchRegularExpression('/R\$\s*(<[^>]*>\s*)*\d/', $this->pagina());
        foreach (['1.234,56', '123456', '65,43', '6543', '77,00', '7700'] as $valor) {
            $this->assertStringNotContainsString($valor, $this->pagina());
        }
        $olho = "//form[@action='/pessoal/configuracoes/valores']//button";
        $this->assertSame('Mostrar valores', $this->nos($this->pagina(), $olho)[0]->getAttribute('aria-label'));
    }

    public function testOOlhoGuardaAEscolhaSemMudarAPreferencia(): void
    {
        $this->preferir('valores_ocultos', 1);

        $this->post('/pessoal/configuracoes/valores', ['ocultos' => '0']);

        $this->assertRedirect('/pessoal');
        $this->assertSession(['ocultos' => false, 'em' => Chronos::now()->getTimestamp()], 'Valores');
        $this->assertEquals(1, $this->usuario()['valores_ocultos']);
    }

    public function testAEscolhaDoOlhoVoltaAPreferenciaDepoisDeMeiaHora(): void
    {
        $this->receita(123456, '2027-05-05');
        $this->preferir('valores_ocultos', 1);
        $agora = Chronos::now()->getTimestamp();

        $this->session(['Valores' => ['ocultos' => false, 'em' => $agora - 60]]);
        $this->get('/pessoal');
        $this->assertStringContainsString('1.234,56', implode(' ', $this->textos($this->pagina(), '//main')));
        $olho = $this->nos($this->pagina(), "//form[@action='/pessoal/configuracoes/valores']//button");
        $this->assertSame('Ocultar valores', $olho[0]->getAttribute('aria-label'));

        $this->session(['Valores' => ['ocultos' => false, 'em' => $agora - 1801]]);
        $this->get('/pessoal');
        $this->assertStringNotContainsString('1.234,56', $this->pagina());
    }

    public function testMudarAPreferenciaEsqueceAEscolhaDoOlho(): void
    {
        $this->session(['Valores' => ['ocultos' => false, 'em' => Chronos::now()->getTimestamp()]]);

        $this->post(self::TELA . '/preferencias', ['valores_ocultos' => '1']);

        $this->assertSession(null, 'Valores');
    }

    public function testComValoresOcultosOLancarNaoMostraOLivre(): void
    {
        $this->receita(123456, '2027-05-05');
        $this->preferir('valores_ocultos', 1);

        $this->get('/pessoal/lancar');

        $this->assertCount(0, $this->nos($this->pagina(), '//*[@data-livre]'));
    }

    public function testAvisaOQueVenceEmTresDias(): void
    {
        $this->receita(123456, '2027-05-05');
        $this->contaAvulsa('Vence no limite', 1000, '2027-05-17');
        $this->contaAvulsa('Vence depois', 2000, '2027-05-18');

        $this->get('/pessoal');

        $aviso = implode(' ', $this->textos($this->pagina(), "//*[contains(@class,'aviso-fixo')]"));
        $this->assertStringContainsString('Vence no limite', $aviso);
        $this->assertStringContainsString('em 3 dias', $aviso);
        $this->assertStringNotContainsString('Vence depois', $aviso);
    }

    public function testSemAvisoQuandoDesligado(): void
    {
        $this->receita(123456, '2027-05-05');
        $this->contaAvulsa('Vence no limite', 1000, '2027-05-17');
        $this->preferir('dias_aviso_vencimento', null);

        $this->get('/pessoal');

        $this->assertCount(0, $this->nos($this->pagina(), "//*[contains(@class,'aviso-fixo')]"));
    }

    public function testPessoasMostraQuemGuardaDinheiroEQuanto(): void
    {
        (new MovimentarConta($this->gravar()))->entrada([
            'valor_centavos' => 90000,
            'data' => new Date('2027-05-05'),
            'descricao' => null,
            'chave_envio' => self::chave(900),
            'conta_id' => $this->ids['conta_bradesco'],
            'categoria_id' => null,
            'pessoa_id' => $this->ids['conta_mae'],
        ]);

        $this->get(self::TELA);

        $bloco = "//section[.//h2[.='Pessoas']]";
        $this->assertSame(['Sua mãe'], $this->textos($this->pagina(), $bloco . "//*[contains(@class,'linha__titulo')]"));
        $this->assertSame(['Guarda dinheiro no bradesco'], $this->textos($this->pagina(), $bloco . "//*[contains(@class,'linha__descricao')]"));
        $this->assertSame(['R$ 900,00'], $this->textos($this->pagina(), $bloco . "//*[contains(@class,'linha__valor')]"));
    }

    public function testDadosMostraAAberturaEAsCategorias(): void
    {
        $bloco = "//section[.//h2[.='Dados']]";
        $this->conexao->update('perfis', ['abertura_passo' => 4, 'abertura_concluida_em' => null], ['id' => $this->ids['perfil_pessoal']]);

        $this->get(self::TELA);

        $this->assertCount(1, $this->nos($this->pagina(), $bloco . "//a[@href='/pessoal/abertura'][.//*[.='Abertura de janeiro de 2027']][.//*[.='Passo 4 de 7']]"));
        $this->assertCount(1, $this->nos($this->pagina(), $bloco . "//a[@href='/pessoal/categorias'][.//*[.='Categorias']][.//*[.='1 de gastos']]"));

        $this->conexao->update('perfis', ['abertura_passo' => 8, 'abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_pessoal']]);
        $this->get(self::TELA);
        $this->assertCount(1, $this->nos($this->pagina(), $bloco . "//a[@href='/pessoal/abertura'][.//*[.='Concluída']]"));
    }
}
