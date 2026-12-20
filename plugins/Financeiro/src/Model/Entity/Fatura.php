<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Fatura de um cartão. O perfil_id vem do perfil aberto, nunca do formulário.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $cartao_id
 * @property \Cake\I18n\Date $mes Sempre no dia 1: o mês em que vence.
 * @property \Cake\I18n\Date $fecha_em
 * @property \Cake\I18n\Date $vence_em
 * @property int|null $total_informado_centavos O total no aplicativo do banco (HU-17).
 */
class Fatura extends Entity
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
