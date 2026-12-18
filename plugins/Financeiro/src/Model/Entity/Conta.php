<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Conta de um perfil. O perfil_id vem do perfil aberto, nunca do formulário.
 */
class Conta extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'perfil_id' => false,
    ];
}
