<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Antes e depois de uma mudança. Só inclusão.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int|null $user_id
 * @property string $entidade
 * @property int $entidade_id
 * @property string $acao
 * @property array<string, mixed>|null $antes
 * @property array<string, mixed>|null $depois
 */
class HistoricoAlteracao extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
    ];
}
