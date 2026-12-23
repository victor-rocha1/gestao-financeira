<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * A conta que pode entrar no sistema (tabela users).
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property int $versao_sessao
 * @property bool $valores_ocultos
 * @property string $tema claro, escuro ou sistema
 * @property int|null $dias_aviso_vencimento Vazio desliga o aviso
 */
class Usuario extends Entity
{
    /**
     * Só nome e e-mail vêm de fora. O google_id é gravado pelo retorno do Google.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'name' => true,
        'email' => true,
    ];

    /**
     * Nunca vai para a sessão nem para a tela.
     *
     * @var array<string>
     */
    protected array $_hidden = ['google_id'];
}
