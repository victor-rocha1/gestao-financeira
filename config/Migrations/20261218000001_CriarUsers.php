<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela users (página Banco de dados, no Notion): usuários, com as preferências.
 */
class CriarUsers extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('users', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Usuários, com as preferências',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false, 'comment' => 'Nome'])
            ->addColumn('email', 'string', ['limit' => 255, 'null' => false, 'comment' => 'E-mail da conta Google autorizada. Só é conferido na primeira entrada'])
            ->addColumn('google_id', 'string', ['limit' => 255, 'null' => true, 'default' => null, 'encoding' => 'ascii', 'collation' => 'ascii_bin', 'comment' => 'Identificador fixo da conta Google. Vazio até a primeira entrada'])
            ->addColumn('versao_sessao', 'integer', ['signed' => false, 'null' => false, 'default' => 1, 'comment' => 'Aumenta em Sair de todos os aparelhos'])
            ->addColumn('valores_ocultos', 'boolean', ['null' => false, 'default' => false, 'comment' => 'Abrir com valores ocultos'])
            ->addColumn('tema', 'string', ['limit' => 10, 'null' => false, 'default' => 'sistema', 'comment' => 'claro, escuro ou sistema'])
            ->addColumn('dias_aviso_vencimento', 'tinyinteger', ['signed' => false, 'null' => true, 'default' => 3, 'comment' => 'Dias de antecedência do aviso. Vazio desliga'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['email'], ['name' => 'users_email_unico', 'unique' => true])
            ->addIndex(['google_id'], ['name' => 'users_google_id_unico', 'unique' => true])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('users')->drop()->save();
    }
}
