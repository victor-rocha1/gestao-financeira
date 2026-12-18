<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela recorrencias (página Banco de dados, no Notion): regra das contas fixas e assinaturas.
 */
class CriarRecorrencias extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('recorrencias', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Regra das contas fixas e assinaturas',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('nome', 'string', ['limit' => 80, 'null' => false, 'comment' => 'Nome'])
            ->addColumn('tipo', 'string', ['limit' => 20, 'null' => false, 'comment' => 'conta_fixa ou assinatura'])
            ->addColumn('categoria_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Categoria do gasto'])
            ->addColumn('conta_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'De onde costuma sair. Pode ser o cartão'])
            ->addColumn('valor_centavos', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Valor previsto'])
            ->addColumn('valor_varia', 'boolean', ['null' => false, 'default' => false, 'comment' => 'Para contas como energia'])
            ->addColumn('dia_vencimento', 'tinyinteger', ['signed' => false, 'null' => false, 'comment' => 'Dia do mês'])
            ->addColumn('intervalo_meses', 'tinyinteger', ['signed' => false, 'null' => false, 'default' => 1, 'comment' => '1 para mensal, 12 para anual'])
            ->addColumn('inicia_em', 'date', ['null' => false, 'comment' => 'Primeiro mês, no dia 1'])
            ->addColumn('termina_em', 'date', ['null' => true, 'default' => null, 'comment' => 'Último mês, quando houver'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'id'], ['name' => 'recorrencias_perfil_id_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'recorrencias_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'categoria_id'], 'categorias', ['perfil_id', 'id'], ['constraint' => 'recorrencias_categoria_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'recorrencias_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addCheckConstraint('dia_vencimento BETWEEN 1 AND 31', ['name' => 'recorrencias_dia_valido'])
            ->addCheckConstraint('intervalo_meses >= 1', ['name' => 'recorrencias_intervalo_valido'])
            ->addCheckConstraint('DAYOFMONTH(inicia_em) = 1', ['name' => 'recorrencias_inicia_em_dia_1'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('recorrencias')->drop()->save();
    }
}
