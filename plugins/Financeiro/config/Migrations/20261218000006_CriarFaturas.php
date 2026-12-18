<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela faturas (página Banco de dados, no Notion): uma por cartão e mês.
 */
class CriarFaturas extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('faturas', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Uma por cartão e mês',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('cartao_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Cartão'])
            ->addColumn('mes', 'date', ['null' => false, 'comment' => 'Mês da fatura, sempre no dia 1'])
            ->addColumn('fecha_em', 'date', ['null' => false, 'comment' => 'Fechamento, pode ser ajustado'])
            ->addColumn('vence_em', 'date', ['null' => false, 'comment' => 'Vencimento, pode ser ajustado'])
            ->addColumn('total_informado_centavos', 'biginteger', ['null' => true, 'default' => null, 'comment' => 'Total no aplicativo do banco, para conferir'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'id'], ['name' => 'faturas_perfil_id_unico', 'unique' => true])
            ->addIndex(['cartao_id', 'mes'], ['name' => 'faturas_cartao_id_mes_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'faturas_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'cartao_id'], 'cartoes', ['perfil_id', 'id'], ['constraint' => 'faturas_cartao_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addCheckConstraint('DAYOFMONTH(mes) = 1', ['name' => 'faturas_mes_dia_1'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('faturas')->drop()->save();
    }
}
