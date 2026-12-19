<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Uma ponta do lançamento: uma conta ou uma categoria, com o valor positivo ou negativo.
 * Só a Action GravarLancamento grava.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $lancamento_id
 * @property int|null $conta_id
 * @property int|null $categoria_id
 * @property int $valor_centavos
 * @property \Cake\I18n\Date|null $competencia
 * @property int|null $fatura_id
 * @property int|null $parcela
 * @property int|null $guardado_em_conta_id
 */
class LinhaLancamento extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
    ];
}
