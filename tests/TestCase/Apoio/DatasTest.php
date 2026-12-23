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
}
