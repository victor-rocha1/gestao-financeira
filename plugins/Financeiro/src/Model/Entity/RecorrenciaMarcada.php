<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Conta fixa marcada à mão como paga num mês (HU-31).
 */
class RecorrenciaMarcada extends Entity
{
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'perfil_id' => false,
    ];
}
