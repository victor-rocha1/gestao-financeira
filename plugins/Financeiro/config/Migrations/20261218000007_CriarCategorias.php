<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela categorias (página Banco de dados, no Notion): gastos, entradas e objetivos, com subcategorias.
 */
class CriarCategorias extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('categorias', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Gastos, entradas e objetivos, com subcategorias',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('categoria_pai_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Vazio na categoria principal'])
            ->addColumn('grupo', 'string', ['limit' => 20, 'null' => false, 'comment' => 'gasto, entrada, rendimento, ajuste ou objetivo'])
            ->addColumn('nome', 'string', ['limit' => 60, 'null' => false, 'comment' => 'Nome'])
            ->addColumn('icone', 'string', ['limit' => 40, 'null' => true, 'default' => null, 'comment' => 'Nome do ícone Phosphor, como car. Vazio na subcategoria: usa o da principal'])
            ->addColumn('cor', 'string', ['limit' => 20, 'null' => true, 'default' => null, 'comment' => 'azul, verde, roxo, rosa, laranja, petroleo ou cinza. Vazio na subcategoria: usa a da principal'])
            ->addColumn('ordem', 'smallinteger', ['signed' => false, 'null' => false, 'default' => 0, 'comment' => 'Posição na lista'])
            ->addColumn('arquivada_em', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Sai do formulário, mantém o histórico'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'id'], ['name' => 'categorias_perfil_id_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'grupo', 'categoria_pai_id', 'nome'], ['name' => 'categorias_perfil_id_grupo_categoria_pai_id_nome_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'categorias_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'categoria_pai_id'], 'categorias', ['perfil_id', 'id'], ['constraint' => 'categorias_categoria_pai_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('categorias')->drop()->save();
    }
}
