<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Conta fixa, fatura, aplicação ou assinatura do checklist do mês (HU-31).
 */
class Recorrencia extends Entity
{
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'perfil_id' => false,
    ];
}
