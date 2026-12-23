<?php
declare(strict_types=1);

namespace Financeiro\Model\Table;

use Cake\I18n\Date;
use Cake\ORM\Table;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Model\Entity\Fatura;
use Financeiro\Service\CicloDoCartao;

/**
 * Faturas dos cartões de um perfil. As regras ficam no FaturasDoCartao e no CicloDoCartao.
 *
 * @method \Financeiro\Model\Entity\Fatura get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
/**
 * Faturas dos cartões (uma por cartão e mês). As datas vêm do ciclo do cartão quando a fatura
 * nasce (CicloDoCartao).
 */
class FaturasTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('faturas');
        $this->setEntityClass('Financeiro.Fatura');
        $this->addBehavior('Financeiro.PorPerfil');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
    }

    /**
     * A fatura do cartão no mês; se ainda não existe, é criada com as datas do ciclo.
     */
    public function garantir(Cartao $cartao, Date $mes): Fatura
    {
        $mes = $mes->firstOfMonth();
        /** @var \Financeiro\Model\Entity\Fatura|null $fatura */
        $fatura = $this->find()->where([
            $this->aliasField('cartao_id') => $cartao->id,
            $this->aliasField('mes') => $mes,
        ])->first();
        if ($fatura !== null) {
            return $fatura;
        }
        $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);

        /** @var \Financeiro\Model\Entity\Fatura */
        return $this->saveOrFail($this->newEntity([
            'cartao_id' => $cartao->id,
            'mes' => $mes,
            'fecha_em' => $ciclo->fechamento($mes),
            'vence_em' => $ciclo->vencimento($mes),
        ]));
    }
}
