<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * HU-21: excluir um investimento é reversível. A linha fica, marcada com a hora da exclusão,
 * e o Desfazer devolve o investimento e os registros dele.
 */
class InvestimentoExcluido extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->table('investimentos')
            ->addColumn('excluida_em', 'timestamp', [
                'null' => true,
                'default' => null,
                'after' => 'rendimento_anterior_centavos',
                'comment' => 'Quando foi excluído. Vazio: ativo ou arquivado',
            ])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('investimentos')->removeColumn('excluida_em')->update();
    }
}
