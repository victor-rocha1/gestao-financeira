<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela reservas (página Banco de dados, no Notion): dinheiro separado dentro de uma conta.
 */
class CriarReservas extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('reservas', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Dinheiro separado dentro de uma conta',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('conta_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Onde está'])
            ->addColumn('nome', 'string', ['limit' => 80, 'null' => false, 'comment' => 'Para que serve'])
            ->addColumn('valor_centavos', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Valor separado'])
            ->addColumn('encerrada_em', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Quando deixou de valer'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'reservas_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'reservas_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('reservas')->drop()->save();
    }
}
