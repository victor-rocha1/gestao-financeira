<?php
declare(strict_types=1);

namespace App\Test\TestCase\Copia;

use App\Copia\CopiaDeSeguranca;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;

/**
 * As cópias que ficam (7 diárias, 4 semanais e 12 mensais) e o aviso quando a diária falha ou
 * para de ser feita (HT-08).
 */
class RetencaoEFalhaTest extends TestCase
{
    use PastaDeCopiasTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->abrirPastaDeCopias();
    }

    protected function tearDown(): void
    {
        Configure::write('debug', true);
        $this->fecharPastaDeCopias();
        parent::tearDown();
    }

    private function dia(string $quando): DateTime
    {
        return new DateTime($quando, 'America/Sao_Paulo');
    }

    /**
     * @return list<string> Os dias das diárias que ficaram, da mais nova para a mais antiga.
     */
    private function dias(): array
    {
        return array_map(
            fn(array $copia): string => $copia['quando']->format('Y-m-d'),
            array_values(array_filter((new CopiaDeSeguranca())->listar(), fn(array $copia): bool => $copia['tipo'] === 'diaria')),
        );
    }

    public function testUmAnoEMeioDeCopiasDiariasFicaComSeteQuatroEDoze(): void
    {
        $copia = new CopiaDeSeguranca();
        for ($dia = $this->dia('2027-01-01 03:00:00'); $dia->format('Y-m-d') <= '2028-06-14'; $dia = $dia->addDays(1)) {
            $copia->guardar('x', $dia, 'diaria');
            $copia->limpar($dia);
        }

        $this->assertSame([
            // As sete últimas.
            '2028-06-14', '2028-06-13', '2028-06-12', '2028-06-11', '2028-06-10', '2028-06-09', '2028-06-08',
            // A última de cada uma das quatro semanas antes delas (a semana acaba no domingo).
            '2028-06-07', '2028-06-04', '2028-05-28', '2028-05-21',
            // A última de cada um dos doze meses antes delas: a da última semana que acabou no mês.
            '2028-05-14', '2028-04-30', '2028-03-26', '2028-02-27', '2028-01-30', '2027-12-26',
            '2027-11-28', '2027-10-31', '2027-09-26', '2027-08-29', '2027-07-25', '2027-06-27',
        ], $this->dias());
    }

    public function testUmaPausaNasCopiasNaoApagaAsQueRestam(): void
    {
        $copia = new CopiaDeSeguranca();
        $copia->guardar('x', $this->dia('2027-02-10 03:00:00'), 'diaria');
        $copia->guardar('x', $this->dia('2027-12-10 03:00:00'), 'diaria');
        $copia->limpar($this->dia('2027-12-10 03:00:00'));

        $this->assertSame(['2027-12-10', '2027-02-10'], $this->dias());
    }

    public function testAsOutrasCopiasSaemDepoisDeTrintaDiasESoElas(): void
    {
        $copia = new CopiaDeSeguranca();
        $agora = $this->dia('2027-05-14 03:00:00');
        foreach (['baixada', 'antes', 'enviada'] as $tipo) {
            touch($copia->guardar('x', $this->dia('2027-01-10 08:00:00'), $tipo), $agora->subDays(31)->getTimestamp());
            touch($copia->guardar('x', $this->dia('2027-01-11 08:00:00'), $tipo), $agora->subDays(29)->getTimestamp());
        }
        $estranho = $this->pastaDeCopias . DS . 'anotacoes.txt';
        file_put_contents($estranho, 'x');
        touch($estranho, $agora->subDays(400)->getTimestamp());

        $copia->limpar($agora);

        $this->assertSame(
            ['copia-2027-01-11-080000-antes.copia', 'copia-2027-01-11-080000-baixada.copia', 'copia-2027-01-11-080000-enviada.copia'],
            $this->arquivosDeCopia(),
        );
        $this->assertFileExists($estranho);
    }

    public function testAvisaAFalhaAteAProximaCopiaDarCerto(): void
    {
        $copia = new CopiaDeSeguranca();
        $agora = $this->dia('2027-05-14 09:00:00');
        $this->assertNull($copia->problema($agora));

        $copia->registrarFalha('Disco cheio.', $this->dia('2027-05-14 03:00:00'));
        $this->assertSame('A cópia de 14 de maio falhou. Disco cheio.', $copia->problema($agora));

        $copia->esquecerFalha();
        $this->assertNull($copia->problema($agora));
    }

    public function testEmProducaoAvisaQuandoAsDiariasParam(): void
    {
        Configure::write('debug', false);
        $copia = new CopiaDeSeguranca();
        $this->assertSame('Nenhuma cópia diária foi feita ainda.', $copia->problema($this->dia('2027-05-14 09:00:00')));

        $copia->guardar('x', $this->dia('2027-05-13 03:00:00'), 'diaria');
        $copia->guardar('x', $this->dia('2027-05-14 08:00:00'), 'baixada');
        $this->assertNull($copia->problema($this->dia('2027-05-14 15:00:00')));
        $this->assertSame('A última cópia diária foi em 13 de maio.', $copia->problema($this->dia('2027-05-14 15:00:01')));
    }
}
