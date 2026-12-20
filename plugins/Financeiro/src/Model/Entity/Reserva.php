<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Dinheiro separado dentro de uma conta. O perfil_id vem do perfil aberto, nunca do formulário.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $conta_id
 * @property string $nome
 * @property int $valor_centavos
 * @property \Cake\I18n\DateTime|null $encerrada_em
 */
class Reserva extends Entity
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
