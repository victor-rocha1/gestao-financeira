<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * HU-25: parte de uma aplicação pode ser de outra pessoa. Aqui fica só de quem é e quanto por
 * cento; o dinheiro dela são as linhas da conta dela, guardadas na conta da aplicação.
 */
class ParteDePessoaNoInvestimento extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->table('investimentos')
            ->addColumn('pessoa_conta_id', 'biginteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'after' => 'objetivo_id',
                'comment' => 'Conta da pessoa que tem parte na aplicação. Vazio: é toda sua',
            ])
            ->addColumn('parte_pessoa', 'tinyinteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'after' => 'pessoa_conta_id',
                'comment' => 'Quanto por cento é da pessoa, de 1 a 99',
            ])
            ->addForeignKey(['perfil_id', 'pessoa_conta_id'], 'contas', ['perfil_id', 'id'], [
                'constraint' => 'investimentos_pessoa_conta_id_fk',
                'delete' => 'RESTRICT',
                'update' => 'RESTRICT',
            ])
            ->update();
        $this->execute(
            'ALTER TABLE investimentos ADD CONSTRAINT investimentos_parte_com_pessoa CHECK (
                (pessoa_conta_id IS NULL AND parte_pessoa IS NULL)
                OR (pessoa_conta_id IS NOT NULL AND parte_pessoa IS NOT NULL AND parte_pessoa BETWEEN 1 AND 99)
            )',
        );
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->execute('ALTER TABLE investimentos DROP CONSTRAINT investimentos_parte_com_pessoa');
        $this->table('investimentos')
            ->dropForeignKey(['perfil_id', 'pessoa_conta_id'], 'investimentos_pessoa_conta_id_fk')
            ->removeColumn('parte_pessoa')
            ->removeColumn('pessoa_conta_id')
            ->update();
    }
}
