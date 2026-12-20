<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Conta de um perfil. O perfil_id vem do perfil aberto, nunca do formulário.
 *
 * @property int $id
 * @property int $perfil_id
 * @property string $tipo
 * @property string $nome
 * @property string|null $banco
 * @property int|null $guardado_em_conta_id
 * @property bool $entra_no_livre
 * @property \Cake\I18n\Date|null $conferida_em
 * @property \Cake\I18n\DateTime|null $arquivada_em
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
