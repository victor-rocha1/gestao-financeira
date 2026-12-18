<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela orcamentos (página Banco de dados, no Notion): limite por categoria.
 */
class CriarOrcamentos extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('orcamentos', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Limite por categoria',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('categoria_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Categoria principal'])
            ->addColumn('a_partir_de', 'date', ['null' => false, 'comment' => 'Primeiro mês em que vale, no dia 1. Segue valendo até haver outro'])
            ->addColumn('limite_centavos', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Limite por mês. Vazio para sem limite'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['categoria_id', 'a_partir_de'], ['name' => 'orcamentos_categoria_id_a_partir_de_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'orcamentos_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'categoria_id'], 'categorias', ['perfil_id', 'id'], ['constraint' => 'orcamentos_categoria_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addCheckConstraint('DAYOFMONTH(a_partir_de) = 1', ['name' => 'orcamentos_mes_dia_1'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('orcamentos')->drop()->save();
    }
}
