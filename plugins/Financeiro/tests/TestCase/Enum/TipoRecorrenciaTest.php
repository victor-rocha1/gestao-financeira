<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Enum;

use Cake\TestSuite\TestCase;
use Financeiro\Enum\TipoRecorrencia;

class TipoRecorrenciaTest extends TestCase
{
    public function testValoresDoBanco(): void
    {
        $this->assertSame(['conta_fixa', 'fatura', 'aplicacao', 'assinatura'], array_column(TipoRecorrencia::cases(), 'value'));
    }

    public function testRotulosEAjudasDizemOQueECadaTipo(): void
    {
        $this->assertSame(
            ['Conta do mês', 'Fatura do cartão', 'Guardar dinheiro', 'Assinatura'],
            array_map(fn(TipoRecorrencia $tipo): string => $tipo->rotulo(), TipoRecorrencia::cases()),
        );
        $this->assertSame('Cobrada sozinha: filmes, música, aplicativos', TipoRecorrencia::Assinatura->ajuda());
    }

    public function testSoAAssinaturaNaoTemCaixa(): void
    {
        $this->assertSame(
            [true, true, true, false],
            array_map(fn(TipoRecorrencia $tipo): bool => $tipo->temCaixa(), TipoRecorrencia::cases()),
        );
    }
}
