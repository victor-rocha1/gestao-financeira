<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela cartoes (página Banco de dados, no Notion): dados de crédito. Hoje, só o Inter. O da VR entra quando for definido.
 */
class CriarCartoes extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('cartoes', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Dados de crédito. Hoje, só o Inter. O da VR entra quando for definido',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('conta_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Conta do tipo cartao'])
            ->addColumn('conta_pagamento_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Conta em que a fatura é debitada'])
            ->addColumn('limite_centavos', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Limite. Nunca entra em saldo'])
            ->addColumn('dia_fechamento', 'tinyinteger', ['signed' => false, 'null' => false, 'comment' => 'Dia em que fecha'])
            ->addColumn('dia_vencimento', 'tinyinteger', ['signed' => false, 'null' => false, 'comment' => 'Dia em que vence'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'id'], ['name' => 'cartoes_perfil_id_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'conta_id'], ['name' => 'cartoes_perfil_id_conta_id_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'cartoes_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'cartoes_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_pagamento_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'cartoes_conta_pagamento_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('cartoes')->drop()->save();
    }
}
