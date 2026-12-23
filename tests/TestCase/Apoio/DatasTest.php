<?php
declare(strict_types=1);

namespace App\Test\TestCase\Apoio;

use App\Apoio\Datas;
use Cake\I18n\Date;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DatasTest extends TestCase
{
    public function testDataValida(): void
    {
        $this->assertSame('2028-02-29', Datas::deTexto('2028-02-29')?->format('Y-m-d'));
    }

    public function testDatePassaComoEsta(): void
    {
        $data = new Date('2027-05-14');

        $this->assertSame($data, Datas::deTexto($data));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidas(): array
    {
        return [
            'mês 13' => ['2027-13-01'],
            'dia 31 de fevereiro' => ['2027-02-31'],
            '29 de fevereiro sem ano bissexto' => ['2027-02-29'],
            'formato brasileiro' => ['14/05/2027'],
            'vazio' => [''],
            'nulo' => [null],
            'lista' => [['2027-05-14']],
        ];
    }

    #[DataProvider('invalidas')]
    public function testInvalidaFicaNula(mixed $valor): void
    {
        $this->assertNull(Datas::deTexto($valor));
    }
    /**
     * @return array<string, array{string, string}>
     */
    public static function quintosDiasUteis(): array
    {
        return [
            'junho de 2027, como no Figma' => ['2027-06-01', '2027-06-07'],
            'novembro de 2027, com Finados numa terça' => ['2027-11-01', '2027-11-08'],
            'setembro de 2027, com o 7 numa terça' => ['2027-09-01', '2027-09-08'],
            'abril de 2026, com a Sexta-feira Santa no dia 3' => ['2026-04-01', '2026-04-08'],
            'janeiro de 2028, começando num sábado' => ['2028-01-01', '2028-01-07'],
        ];
    }

    #[DataProvider('quintosDiasUteis')]
    public function testQuintoDiaUtil(string $mes, string $esperado): void
    {
        $this->assertSame($esperado, Datas::diaUtil(new Date($mes), 5)->format('Y-m-d'));
    }

    public function testPascoaDeVariosAnos(): void
    {
        foreach (['2027-03-26', '2028-04-14', '2029-03-30', '2030-04-19'] as $sexta) {
            $this->assertTrue(Datas::feriado(new Date($sexta)), $sexta);
        }
        $this->assertFalse(Datas::feriado(new Date('2027-03-25')));
    }
}
