<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela contas_a_pagar (página Banco de dados, no Notion): cada conta do mês, gerada ou avulsa.
 */
class CriarContasAPagar extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('contas_a_pagar', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Cada conta do mês, gerada ou avulsa',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('recorrencia_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Regra que gerou. Vazio se for avulsa'])
            ->addColumn('nome', 'string', ['limit' => 80, 'null' => false, 'comment' => 'Nome'])
            ->addColumn('descricao', 'string', ['limit' => 160, 'null' => true, 'default' => null, 'comment' => 'Opcional'])
            ->addColumn('categoria_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Categoria do gasto'])
            ->addColumn('conta_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'De onde deve sair'])
            ->addColumn('valor_centavos', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Valor previsto'])
            ->addColumn('competencia', 'date', ['null' => false, 'comment' => 'Mês da conta, no dia 1'])
            ->addColumn('vence_em', 'date', ['null' => false, 'comment' => 'Vencimento'])
            ->addColumn('lancamento_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Pagamento. Vazio enquanto pendente'])
            ->addColumn('cancelada_em', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Não será cobrada'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['recorrencia_id', 'competencia'], ['name' => 'contas_a_pagar_recorrencia_id_competencia_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'lancamento_id'], ['name' => 'contas_a_pagar_perfil_id_lancamento_id_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'vence_em'], ['name' => 'contas_a_pagar_perfil_id_vence_em_idx'])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'contas_a_pagar_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'recorrencia_id'], 'recorrencias', ['perfil_id', 'id'], ['constraint' => 'contas_a_pagar_recorrencia_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'categoria_id'], 'categorias', ['perfil_id', 'id'], ['constraint' => 'contas_a_pagar_categoria_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'contas_a_pagar_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'lancamento_id'], 'lancamentos', ['perfil_id', 'id'], ['constraint' => 'contas_a_pagar_lancamento_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addCheckConstraint('DAYOFMONTH(competencia) = 1', ['name' => 'contas_a_pagar_competencia_dia_1'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('contas_a_pagar')->drop()->save();
    }
}
