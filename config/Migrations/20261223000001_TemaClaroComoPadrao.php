<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * HU-37: o claro é o padrão (Design: o escuro só por escolha). Até aqui o tema não tinha tela, então
 * todo "sistema" gravado veio do padrão antigo, e não de uma escolha.
 */
class TemaClaroComoPadrao extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->trocarPadrao('claro');
        $this->execute("UPDATE users SET tema = 'claro' WHERE tema = 'sistema'");
    }

    /**
     * Só o padrão volta: depois da tela, "claro" pode ser escolha.
     *
     * @return void
     */
    public function down(): void
    {
        $this->trocarPadrao('sistema');
    }

    private function trocarPadrao(string $tema): void
    {
        $this->table('users')
            ->changeColumn('tema', 'string', ['limit' => 10, 'null' => false, 'default' => $tema, 'comment' => 'claro, escuro ou sistema'])
            ->update();
    }
}
