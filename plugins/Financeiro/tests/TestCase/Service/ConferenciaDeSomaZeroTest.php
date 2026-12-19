<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\ConferenciaDeSomaZero;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Rotina diária (HT-07): acha os lançamentos do perfil aberto cujas linhas não somam zero.
 * O erro é posto à mão no banco, porque a Action nunca o deixaria passar. Valores fictícios.
 */
class ConferenciaDeSomaZeroTest extends TestCase
{
    use DadosDoPerfilTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function estragar(int $lancamento): void
    {
        $this->inserir('linhas_lancamento', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'lancamento_id' => $lancamento,
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => -1,
        ]);
    }

    public function testTudoCertoNaoAchaNada(): void
    {
        (new GravarLancamento(new Date('2027-01-15')))->criar($this->despesa());

        $this->assertSame([], (new ConferenciaDeSomaZero())->lancamentosQueNaoSomamZero());
    }

    public function testAchaOLancamentoQueNaoSomaZero(): void
    {
        $gravar = new GravarLancamento(new Date('2027-01-15'));
        $gravar->criar($this->despesa());
        $errado = $gravar->criar($this->despesa(5000, 'bradesco', 2));
        $this->estragar($errado->id);

        $this->assertSame(
            [$errado->id => ['soma' => -1, 'linhas' => 3]],
            (new ConferenciaDeSomaZero())->lancamentosQueNaoSomamZero(),
        );
    }

    /**
     * Lançamento sem linhas, ou com uma só, também é aviso: as linhas sumiram por fora.
     */
    public function testAchaLancamentoComMenosDeDuasLinhas(): void
    {
        $sem = $this->inserir('lancamentos', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'chave_envio' => self::chave(7),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'valor_total_centavos' => 100,
        ]);

        $this->assertSame(
            [$sem => ['soma' => 0, 'linhas' => 0]],
            (new ConferenciaDeSomaZero())->lancamentosQueNaoSomamZero(),
        );
    }

    public function testSoOlhaOPerfilAberto(): void
    {
        $errado = (new GravarLancamento(new Date('2027-01-15')))->criar($this->despesa());
        $this->estragar($errado->id);
        PerfilAberto::definir($this->ids['perfil_vr']);

        $this->assertSame([], (new ConferenciaDeSomaZero())->lancamentosQueNaoSomamZero());
    }
}
