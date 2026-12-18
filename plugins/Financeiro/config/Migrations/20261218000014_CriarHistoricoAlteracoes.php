<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela historico_alteracoes (página Banco de dados, no Notion): antes e depois de cada mudança. Só inclusão.
 */
class CriarHistoricoAlteracoes extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('historico_alteracoes', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Antes e depois de cada mudança. Só inclusão',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('user_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Quem mudou. Vazio se foi o sistema'])
            ->addColumn('entidade', 'string', ['limit' => 40, 'null' => false, 'comment' => 'Tabela alterada'])
            ->addColumn('entidade_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Registro alterado'])
            ->addColumn('acao', 'string', ['limit' => 20, 'null' => false, 'comment' => 'criou, editou, excluiu ou desfez'])
            ->addColumn('antes', 'json', ['null' => true, 'default' => null, 'comment' => 'Como estava, com as linhas'])
            ->addColumn('depois', 'json', ['null' => true, 'default' => null, 'comment' => 'Como ficou, com as linhas'])
            ->addColumn('criado_em', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP', 'comment' => 'Quando'])
            ->addIndex(['perfil_id', 'entidade', 'entidade_id'], ['name' => 'historico_alteracoes_perfil_id_entidade_entidade_id_idx'])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'historico_alteracoes_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey('user_id', 'users', 'id', ['constraint' => 'historico_alteracoes_user_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('historico_alteracoes')->drop()->save();
    }
}
