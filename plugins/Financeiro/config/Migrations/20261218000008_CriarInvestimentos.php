<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela investimentos (página Banco de dados, no Notion): dados extras da aplicação.
 */
class CriarInvestimentos extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('investimentos', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Dados extras da aplicação',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('conta_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Conta do tipo investimento'])
            ->addColumn('objetivo_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Categoria do grupo objetivo'])
            ->addColumn('tipo', 'string', ['limit' => 30, 'null' => false, 'comment' => 'cdb, fundo_imobiliario, acao, cripto, porquinho ou outro'])
            ->addColumn('resgate', 'string', ['limit' => 20, 'null' => false, 'comment' => 'no_dia, no_vencimento ou outro'])
            ->addColumn('vence_em', 'date', ['null' => true, 'default' => null, 'comment' => 'Vencimento, quando houver'])
            ->addColumn('aplicado_inicial_centavos', 'biginteger', ['signed' => false, 'null' => false, 'default' => 0, 'comment' => 'Valor aplicado antes de 2027'])
            ->addColumn('rendimento_anterior_centavos', 'biginteger', ['null' => false, 'default' => 0, 'comment' => 'Rendimento antes de 2027. Só informa'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'conta_id'], ['name' => 'investimentos_perfil_id_conta_id_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'investimentos_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'investimentos_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'objetivo_id'], 'categorias', ['perfil_id', 'id'], ['constraint' => 'investimentos_objetivo_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('investimentos')->drop()->save();
    }
}
