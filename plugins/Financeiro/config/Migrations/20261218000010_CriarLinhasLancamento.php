<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela linhas_lancamento (página Banco de dados, no Notion): de onde saiu e para onde foi. As linhas de um lançamento somam zero.
 */
class CriarLinhasLancamento extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('linhas_lancamento', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'De onde saiu e para onde foi. As linhas de um lançamento somam zero',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('lancamento_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Lançamento'])
            ->addColumn('conta_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Conta movimentada. Vazio se for categoria'])
            ->addColumn('categoria_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Categoria. Vazio se for conta'])
            ->addColumn('valor_centavos', 'biginteger', ['null' => false, 'comment' => 'Positivo ou negativo, nunca zero'])
            ->addColumn('competencia', 'date', ['null' => true, 'default' => null, 'comment' => 'Mês do gasto ou da receita, no dia 1. Obrigatório na categoria'])
            ->addColumn('fatura_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Fatura, nas linhas do cartão'])
            ->addColumn('parcela', 'tinyinteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Número da parcela, nas compras no crédito'])
            ->addColumn('guardado_em_conta_id', 'biginteger', ['signed' => false, 'null' => true, 'default' => null, 'comment' => 'Onde está o dinheiro da mãe: Bradesco ou CDB'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'categoria_id', 'competencia'], ['name' => 'linhas_lancamento_perfil_id_categoria_id_competencia_idx'])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'linhas_lancamento_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'lancamento_id'], 'lancamentos', ['perfil_id', 'id'], ['constraint' => 'linhas_lancamento_lancamento_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'linhas_lancamento_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'categoria_id'], 'categorias', ['perfil_id', 'id'], ['constraint' => 'linhas_lancamento_categoria_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'fatura_id'], 'faturas', ['perfil_id', 'id'], ['constraint' => 'linhas_lancamento_fatura_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addForeignKey(['perfil_id', 'guardado_em_conta_id'], 'contas', ['perfil_id', 'id'], ['constraint' => 'linhas_lancamento_guardado_em_conta_id_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addCheckConstraint('(conta_id IS NULL) <> (categoria_id IS NULL)', ['name' => 'linhas_lancamento_conta_ou_categoria'])
            ->addCheckConstraint('valor_centavos <> 0', ['name' => 'linhas_lancamento_valor_nao_zero'])
            ->addCheckConstraint('categoria_id IS NULL OR competencia IS NOT NULL', ['name' => 'linhas_lancamento_competencia_na_categoria'])
            ->addCheckConstraint('competencia IS NULL OR DAYOFMONTH(competencia) = 1', ['name' => 'linhas_lancamento_competencia_dia_1'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('linhas_lancamento')->drop()->save();
    }
}
