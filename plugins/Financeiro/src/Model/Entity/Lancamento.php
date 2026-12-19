<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use Cake\ORM\Entity;

/**
 * Uma operação: o quê, quando e quanto. As linhas dizem de onde saiu e para onde foi.
 * Só a Action GravarLancamento grava.
 *
 * @property int $id
 * @property int $perfil_id
 * @property string $chave_envio
 * @property string $tipo
 * @property \Cake\I18n\Date $data
 * @property string|null $descricao
 * @property int $parcelas
 * @property int $valor_total_centavos
 * @property int $versao
 * @property \Cake\I18n\DateTime|null $deleted_at
 * @property array<\Financeiro\Model\Entity\LinhaLancamento> $linhas
 */
class Lancamento extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
    ];
}
