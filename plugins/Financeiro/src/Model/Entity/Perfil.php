<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Perfil de um usuário. O código aparece no endereço e o nome vem de config/identidade.php.
 */
class Perfil extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'user_id' => false,
    ];
}
