<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Banco;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Migrations\Migrations;

/**
 * Recriar o banco do zero funciona sem erro: desfaz tudo e cria de novo.
 * Termina com o banco migrado, como os outros testes esperam.
 */
class RecriarTest extends TestCase
{
    public function testRecriaDoZeroSemErro(): void
    {
        $migrations = new Migrations(['connection' => 'test']);

        $this->assertTrue($migrations->rollback(['plugin' => 'Financeiro', 'target' => '0']));
        $this->assertTrue($migrations->rollback(['target' => '0']));
        $this->assertSame(['cake_migrations'], $this->tabelas());

        $this->assertTrue($migrations->migrate());
        $this->assertTrue($migrations->migrate(['plugin' => 'Financeiro']));
        $this->assertCount(15, $this->tabelas());
    }

    /**
     * @return list<string>
     */
    private function tabelas(): array
    {
        return ConnectionManager::get('test')->getSchemaCollection()->listTables();
    }
}
