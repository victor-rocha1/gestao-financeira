<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tabela lancamentos (página Banco de dados, no Notion): cada operação: o quê, quando e, se parcelada, em quantas vezes.
 */
class CriarLancamentos extends BaseMigration
{
    /**
     * Cria a tabela.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('lancamentos', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
            'comment' => 'Cada operação: o quê, quando e, se parcelada, em quantas vezes',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'identity' => true, 'comment' => 'Identificador'])
            ->addColumn('perfil_id', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Perfil do registro'])
            ->addColumn('chave_envio', 'char', ['limit' => 36, 'null' => false, 'comment' => 'Identificador do formulário. Impede gravar duas vezes e liga os dois lados entre perfis'])
            ->addColumn('tipo', 'string', ['limit' => 30, 'null' => false, 'comment' => 'gasto, receita, transferencia, compra_cartao, pagamento_fatura, reembolso, estorno, aporte, resgate, rendimento, movimento_terceiro, retirada_socio, aporte_socio, ajuste ou abertura'])
            ->addColumn('data', 'date', ['null' => false, 'comment' => 'Data da operação. Na compra antiga da abertura, a data real'])
            ->addColumn('descricao', 'string', ['limit' => 160, 'null' => true, 'default' => null, 'comment' => 'Opcional. O nome da loja vai aqui'])
            ->addColumn('parcelas', 'tinyinteger', ['signed' => false, 'null' => false, 'default' => 1, 'comment' => 'Quantidade de parcelas da compra. 1 para à vista'])
            ->addColumn('valor_total_centavos', 'biginteger', ['signed' => false, 'null' => false, 'comment' => 'Valor total, como foi digitado'])
            ->addColumn('versao', 'integer', ['signed' => false, 'null' => false, 'default' => 1, 'comment' => 'Sobe a cada edição. Evita sobrescrever outro aparelho'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Exclusão reversível'])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Criado em'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null, 'comment' => 'Alterado em'])
            ->addIndex(['perfil_id', 'id'], ['name' => 'lancamentos_perfil_id_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'chave_envio'], ['name' => 'lancamentos_perfil_id_chave_envio_unico', 'unique' => true])
            ->addIndex(['perfil_id', 'data'], ['name' => 'lancamentos_perfil_id_data_idx'])
            ->addForeignKey('perfil_id', 'perfis', 'id', ['constraint' => 'lancamentos_perfil_fk', 'delete' => 'RESTRICT', 'update' => 'RESTRICT'])
            ->addCheckConstraint('parcelas >= 1', ['name' => 'lancamentos_parcelas_validas'])
            ->create();
    }

    /**
     * Apaga a tabela (rollback).
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('lancamentos')->drop()->save();
    }
}
