<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Uma conta a pagar de um mês (HU-33 F6).
 *
 * @property int $id
 * @property int $perfil_id
 * @property int|null $recorrencia_id
 * @property string $nome
 * @property string|null $descricao
 * @property int $categoria_id
 * @property int|null $conta_id
 * @property int $valor_centavos
 * @property \Cake\I18n\Date $competencia
 * @property \Cake\I18n\Date $vence_em
 * @property int|null $lancamento_id
 * @property \Cake\I18n\DateTime|null $cancelada_em
 */
class ContaAPagar extends Entity
{
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'perfil_id' => false,
    ];
}
