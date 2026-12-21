<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * HU-31: o checklist das contas fixas e das assinaturas do mês. O cadastro é a tabela
 * `recorrencias`, que passa a ter também a fatura do cartão (sem categoria) e a aplicação num
 * investimento. A marca feita à mão, quando o pagamento foi por fora do sistema, fica em
 * `recorrencias_marcadas`, uma por recorrência e mês.
 */
class ChecklistDoMes extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        // A chave composta da recorrência para o investimento precisa deste índice.
        $this->table('investimentos')
            ->addIndex(['perfil_id', 'id'], ['name' => 'investimentos_perfil_id_unico', 'unique' => true])
            ->update();

        $this->table('recorrencias')
            ->changeColumn('tipo', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'conta_fixa, fatura, aplicacao ou assinatura',
            ])
            ->changeColumn('categoria_id', 'biginteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'comment' => 'Categoria do gasto. Vazio na fatura e na aplicação',
            ])
            ->addColumn('investimento_id', 'biginteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'after' => 'conta_id',
                'comment' => 'Aplicação que recebe o aporte do mês',
            ])
            ->addForeignKey(['perfil_id', 'investimento_id'], 'investimentos', ['perfil_id', 'id'], [
                'constraint' => 'recorrencias_investimento_id_fk',
                'delete' => 'RESTRICT',
                'update' => 'RESTRICT',
            ])
            ->update();

        $this->table('recorrencias_marcadas', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Conta fixa marcada à mão como paga num mês',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('recorrencia_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Conta fixa marcada'])
            ->addColumn('competencia', 'date', ['null' => false, 'comment' => 'Mês da marca, no dia 1'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Marcada em'])
            ->addIndex(['recorrencia_id', 'competencia'], ['name' => 'recorrencias_marcadas_recorrencia_mes_unico', 'unique' => true])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'recorrencias_marcadas_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'recorrencia_id'], 'recorrencias', ['perfil_id', 'id'], [
                'constraint' => 'recorrencias_marcadas_recorrencia_id_fk',
                'delete' => 'RESTRICT',
                'update' => 'RESTRICT',
            ])
            ->addCheckConstraint('DAYOFMONTH(competencia) = 1', ['name' => 'recorrencias_marcadas_competencia_dia_1'])
            ->create();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('recorrencias_marcadas')->drop()->save();
        $this->table('recorrencias')
            ->dropForeignKey(['perfil_id', 'investimento_id'], 'recorrencias_investimento_id_fk')
            ->removeColumn('investimento_id')
            ->changeColumn('categoria_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Categoria do gasto'])
            ->changeColumn('tipo', 'string', ['limit' => 20, 'null' => false, 'comment' => 'conta_fixa ou assinatura'])
            ->update();
        $this->table('investimentos')->removeIndex(['perfil_id', 'id'])->update();
    }
}
