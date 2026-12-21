<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Aplicação (HU-21): tipo, objetivo, resgate e vencimento. O nome e o banco ficam na conta do
 * tipo investimento, e o saldo vem dos registros dessa conta. O perfil_id vem do perfil aberto.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $conta_id
 * @property int|null $objetivo_id
 * @property string $tipo
 * @property string $resgate
 * @property \Cake\I18n\Date|null $vence_em
 * @property int $aplicado_inicial_centavos
 * @property int $rendimento_anterior_centavos
 * @property \Cake\I18n\DateTime|null $excluida_em
 * @property \Financeiro\Model\Entity\Conta|null $conta
 * @property \Financeiro\Model\Entity\Categoria|null $objetivo
 */
class Investimento extends Entity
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
