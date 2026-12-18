<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Model;

use Cake\TestSuite\TestCase;

/**
 * Trava: toda Table do Financeiro cuja tabela tem perfil_id usa o Behavior PorPerfil.
 * Uma Table nova esquecida sem ele reprova aqui, antes de misturar os perfis.
 */
class PorPerfilEmTodasAsTablesTest extends TestCase
{
    public function testTodaTableComPerfilUsaOBehavior(): void
    {
        $arquivos = glob(dirname(__DIR__, 3) . '/src/Model/Table/*Table.php') ?: [];
        $this->assertNotEmpty($arquivos);

        $semBehavior = [];
        foreach ($arquivos as $arquivo) {
            $tabela = $this->fetchTable('Financeiro.' . basename($arquivo, 'Table.php'));
            if ($tabela->getSchema()->hasColumn('perfil_id') && !$tabela->hasBehavior('PorPerfil')) {
                $semBehavior[] = $tabela::class;
            }
        }

        $this->assertSame([], $semBehavior);
    }

    public function testPerfisNaoUsaOBehavior(): void
    {
        $this->assertFalse($this->fetchTable('Financeiro.Perfis')->hasBehavior('PorPerfil'));
    }
}
