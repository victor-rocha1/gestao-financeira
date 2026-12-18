<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela perfis (página Banco de dados, no Notion): perfis do sistema: Pessoal e VR.
 */
class CriarPerfis extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('perfis', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Perfis do sistema: Pessoal e VR',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('user_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Usuário que acessa'])
            ->addColumn('codigo', 'string', ['limit' => 20, 'null' => false, 'comment' => 'pessoal ou vr. Aparece no endereço e define as cores. O nome fica em config/identidade.php'])
            ->addColumn('livre_ate', 'string', ['limit' => 20, 'null' => false, 'default' => 'quinto_dia_util', 'comment' => 'quinto_dia_util no Pessoal, fim_do_mes na VR'])
            ->addColumn('abertura_data', 'date', ['null' => true, 'default' => null, 'comment' => 'Dia da posição inicial, 31/12/2026'])
            ->addColumn('abertura_passo', 'tinyinteger', ['signed' => false, 'null' => false, 'default' => 1, 'comment' => 'Passo atual da abertura, de 1 a 7'])
            ->addColumn('abertura_concluida_em', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Preenchido quando a abertura é travada'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['user_id', 'codigo'], ['name' => 'perfis_user_id_codigo_unico', 'unique' => true])
            ->addForeignKey('user_id', 'users', 'id', ['constraint' => 'perfis_user_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('perfis')->drop()->save();
    }
}
