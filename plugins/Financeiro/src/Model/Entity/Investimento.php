<?php
declare(strict_types=1);

namespace Financeiro\Model\Entity;

use App\Apoio\Dinheiro;
use Cake\ORM\Entity;

/**
 * Aplicação (HU-21): tipo, objetivo, resgate e vencimento. O nome e o banco ficam na conta do
 * tipo investimento, e o saldo vem dos registros dessa conta. O perfil_id vem do perfil aberto.
 *
 * Parte dela pode ser de outra pessoa (HU-25): `pessoa_conta_id` e `parte_pessoa` dizem de quem
 * e quanto por cento; o dinheiro são as linhas da conta dela guardadas na conta da aplicação.
 *
 * @property int $id
 * @property int $perfil_id
 * @property int $conta_id
 * @property int|null $objetivo_id
 * @property int|null $pessoa_conta_id
 * @property int|null $parte_pessoa
 * @property string $tipo
 * @property string $resgate
 * @property \Cake\I18n\Date|null $vence_em
 * @property int $aplicado_inicial_centavos
 * @property int $rendimento_anterior_centavos
 * @property \Cake\I18n\DateTime|null $excluida_em
 * @property \Financeiro\Model\Entity\Conta|null $conta
 * @property \Financeiro\Model\Entity\Categoria|null $objetivo
 * @property \Financeiro\Model\Entity\Conta|null $pessoa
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

    /**
     * Quanto de uma mudança no saldo da aplicação é da pessoa: o que falta para ela ficar com a
     * porcentagem dela do saldo novo. Assim a sobra de um centavo não se acumula, e resgatar
     * tudo zera a parte dela. Nunca passa da mudança nem anda para o lado contrário.
     *
     * @param int $variacao Quanto o saldo da aplicação muda (negativo: diminui).
     * @param int $saldo O saldo da aplicação antes.
     * @param int $dela Quanto desse saldo é dela.
     */
    public function parteDaPessoa(int $variacao, int $saldo, int $dela): int
    {
        if ($this->parte_pessoa === null) {
            return 0;
        }
        $novo = Dinheiro::repartir($saldo + $variacao, [$this->parte_pessoa, 100 - $this->parte_pessoa])[0];

        return max(min(0, $variacao), min(max(0, $variacao), $novo - $dela));
    }
}
