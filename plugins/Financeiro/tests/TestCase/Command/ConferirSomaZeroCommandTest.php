<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\I18n\Date;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * bin/cake financeiro conferir_soma_zero (HT-07): a rotina diária confere todos os perfis e
 * avisa (log de erro e saída com erro, que o cron manda por e-mail). Valores fictícios.
 */
class ConferirSomaZeroCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        Log::drop('teste');
        Log::setConfig('teste', ['className' => ArrayLog::class, 'levels' => ['error']]);
    }

    protected function tearDown(): void
    {
        Log::drop('teste');
        $this->apagarDados();
        parent::tearDown();
    }

    public function testTudoCertoSaiSemErro(): void
    {
        (new GravarLancamento(new Date('2027-01-15')))->criar($this->despesa());
        PerfilAberto::limpar();

        $this->exec('financeiro conferir_soma_zero');

        $this->assertExitSuccess();
        $this->assertOutputContains('Todos os lançamentos somam zero.');
    }

    public function testAvisaOQueNaoSomaZero(): void
    {
        $errado = (new GravarLancamento(new Date('2027-01-15')))->criar($this->despesa());
        $this->inserir('linhas_lancamento', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'lancamento_id' => $errado->id,
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => -1,
        ]);
        // No VR também: o comando confere todos os perfis, não para no primeiro.
        $vr = $this->inserir('lancamentos', [
            'perfil_id' => $this->ids['perfil_vr'],
            'chave_envio' => self::chave(8),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
        ]);
        $this->inserir('linhas_lancamento', [
            'perfil_id' => $this->ids['perfil_vr'],
            'lancamento_id' => $vr,
            'conta_id' => $this->ids['conta_vr'],
            'valor_centavos' => -100,
        ]);
        PerfilAberto::limpar();

        $this->exec('financeiro conferir_soma_zero');

        $this->assertExitError();
        $this->assertErrorContains('Perfil pessoal (' . $this->ids['perfil_pessoal'] . '): lançamento ' . $errado->id);
        $this->assertErrorContains('Perfil vr (' . $this->ids['perfil_vr'] . '): lançamento ' . $vr . ' tem 1 linha(s)');
        $this->assertErrorContains('2 lançamento(s)');
        /** @var \Cake\Log\Engine\ArrayLog $log */
        $log = Log::engine('teste');
        $this->assertStringContainsString('não somam zero', implode("\n", $log->read()));
        $this->assertFalse(PerfilAberto::definido(), 'O comando deixou um perfil aberto.');
    }
}
