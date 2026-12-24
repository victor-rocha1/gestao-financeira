<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Cartão de crédito (HU-15): limite, dias de fechamento e vencimento e a conta que paga a
 * fatura. O nome e o banco ficam na conta do tipo cartão. O perfil_id vem do perfil aberto.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $conta_id
 * @property int|null $conta_pagamento_id
 * @property int $limite_centavos
 * @property int|null $meta_fatura_centavos
 * @property int $dia_fechamento
 * @property int $dia_vencimento
 * @property \Financeiro\Model\Entity\Conta|null $conta
 * @property \Financeiro\Model\Entity\Conta|null $conta_pagamento
 */
class Cartao extends Entity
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
