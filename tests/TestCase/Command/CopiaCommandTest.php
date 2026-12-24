<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Copia\CopiaDeSeguranca;
use App\Test\TestCase\Copia\PastaDeCopiasTrait;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * bin/cake copia diaria e bin/cake copia restaurar (HT-08). Dados fictícios.
 */
class CopiaCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use DadosDoPerfilTrait;
    use PastaDeCopiasTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->abrirPastaDeCopias();
        $this->criarDados();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        $this->fecharPastaDeCopias();
        parent::tearDown();
    }

    public function testADiariaGuardaACopiaLimpaAsAntigasEEsqueceAFalha(): void
    {
        $copia = new CopiaDeSeguranca();
        // 19 dias seguidos: em qualquer dia do ano, sobram dias da mesma semana para limpar.
        foreach (range(2, 20) as $dias) {
            $copia->guardar('x', DateTime::now()->subYears(2)->subDays($dias), 'diaria');
        }
        $copia->registrarFalha('Teste.', DateTime::now());

        $this->exec('copia diaria');

        $this->assertExitSuccess();
        $this->assertOutputContains('Cópia feita: copia-');
        $nova = $copia->listar()[0];
        $this->assertSame('diaria', $nova['tipo']);
        $this->assertNotEmpty($copia->ler($nova['caminho'])['tabelas']['perfis']['linhas']);
        $this->assertLessThan(20, count($copia->listar()));
        $this->assertNull($copia->problema(DateTime::now()));
    }

    public function testAFalhaSaiComErroEViraAviso(): void
    {
        Configure::write('Copia.chave', '');

        $this->exec('copia diaria');

        $this->assertExitError();
        $this->assertErrorContains('COPIA_CHAVE');
        $this->assertStringContainsString('falhou', (string)(new CopiaDeSeguranca())->problema(DateTime::now()));
        $this->assertSame([], $this->arquivosDeCopia());
    }

    public function testRestaurarMostraOQueMudaESoTrocaComAConfirmacao(): void
    {
        $caminho = (new CopiaDeSeguranca())->gerar(DateTime::now(), 'diaria');
        $this->conexao->update('contas', ['nome' => 'Nome trocado'], ['id' => $this->ids['conta_inter']]);
        $nome = fn(): string => (string)$this->conexao->execute('SELECT nome FROM contas WHERE id = ?', [$this->ids['conta_inter']])->fetchColumn(0);

        $this->exec('copia restaurar ' . $caminho, ['n']);
        $this->assertExitSuccess();
        $this->assertOutputContains('Conta inter (pessoal): R$ 0,00 -> R$ 0,00');
        $this->assertOutputContains('Nada mudou.');
        $this->assertSame('Nome trocado', $nome());

        $this->exec('copia restaurar ' . $caminho, ['s']);
        $this->assertExitSuccess();
        $this->assertSame('Conta inter', $nome());
    }

    public function testRestaurarRecusaUmArquivoQueNaoECopia(): void
    {
        $this->exec('copia restaurar ' . ROOT . DS . 'composer.json');

        $this->assertExitError();
        $this->assertErrorContains('não é uma cópia de segurança');
    }
}
