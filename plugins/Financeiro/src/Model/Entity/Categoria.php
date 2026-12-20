<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Categoria ou subcategoria de um perfil. O perfil_id vem do perfil aberto, nunca do formulário.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int|null $categoria_pai_id
 * @property string $grupo
 * @property string $nome
 * @property string|null $icone
 * @property string|null $cor
 * @property int $ordem
 * @property \Cake\I18n\DateTime|null $arquivada_em
 */
class Categoria extends Entity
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
