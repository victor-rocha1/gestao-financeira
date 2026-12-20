<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * HU-07: a conta de uma pessoa (a mãe) diz em qual conta do perfil o dinheiro dela fica
 * guardado. É o padrão dos lançamentos dela, que guardam o lugar em cada linha.
 */
class GuardadoNaContaDaPessoa extends BaseMigration
{
    /**
     * Acrescenta a coluna e a chave estrangeira composta com o perfil.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('contas')
            ->addColumn('guardado_em_conta_id', 'biginteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'after' => 'banco',
                'comment' => 'Na conta de uma pessoa: onde o dinheiro dela fica guardado',
            ])
            ->addForeignKey(['perfil_id', 'guardado_em_conta_id'], 'contas', ['perfil_id', 'id'], [
                'constraint' => 'contas_guardado_em_conta_id_fk',
                'delete' => 'RESTRICT',
                'update' => 'RESTRICT',
            ])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('contas')
            ->dropForeignKey(['perfil_id', 'guardado_em_conta_id'], 'contas_guardado_em_conta_id_fk')
            ->removeColumn('guardado_em_conta_id')
            ->update();
    }
}
