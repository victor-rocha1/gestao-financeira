<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela contas (página Banco de dados, no Notion): tudo que tem saldo: banco, carteira, cartão, aplicação e o dinheiro da mãe.
 */
class CriarContas extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('contas', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Tudo que tem saldo: banco, carteira, cartão, aplicação e o dinheiro da mãe',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('tipo', 'string', ['limit' => 20, 'null' => false, 'comment' => 'banco, carteira, cartao, investimento, pessoa, socio ou patrimonio_inicial'])
            ->addColumn('nome', 'string', ['limit' => 80, 'null' => false, 'comment' => 'Conta Inter, Carteira, Mãe'])
            ->addColumn('banco', 'string', ['limit' => 30, 'null' => true, 'default' => null, 'comment' => 'inter ou bradesco. Define a arte e as cores'])
            ->addColumn('entra_no_livre', 'boolean', ['null' => false, 'default' => false, 'comment' => 'Se o saldo conta no dinheiro livre'])
            ->addColumn('conferida_em', 'date', ['null' => true, 'default' => null, 'comment' => 'Última conferência com o banco'])
            ->addColumn('arquivada_em', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Sai das listas, mantém o histórico'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'id'], ['name' => 'contas_perfil_id_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'nome'], ['name' => 'contas_perfil_id_nome_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'contas_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('contas')->drop()->save();
    }
}
