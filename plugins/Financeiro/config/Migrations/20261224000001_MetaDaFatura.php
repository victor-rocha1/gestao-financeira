<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * HU-27: a meta de quanto a fatura do cartão pode dar por mês, à parte do limite do banco.
 */
class MetaDaFatura extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('cartoes')
            ->addColumn('meta_fatura_centavos', 'biginteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'after' => 'limite_centavos',
                'comment' => 'Quanto a fatura pode dar por mês. Vazio: sem meta',
            ])
            ->update();
    }
}
