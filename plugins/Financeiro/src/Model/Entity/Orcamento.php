<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * O limite de uma categoria a partir de um mês, até haver outro mais novo. Limite vazio: a
 * categoria fica sem limite dali em diante. O perfil_id vem do perfil aberto.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $categoria_id
 * @property \Cake\I18n\Date $a_partir_de Sempre o dia 1.
 * @property int|null $limite_centavos
 */
class Orcamento extends Entity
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
