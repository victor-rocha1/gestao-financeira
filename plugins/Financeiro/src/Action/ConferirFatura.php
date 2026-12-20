<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Model\Entity\Fatura;

/**
 * Conferir a fatura com o banco (HU-17; Arquitetura, Cartões): guarda o total que o aplicativo
 * do banco mostra, para a tela mostrar a diferença. Campo vazio apaga o total guardado. Fatura
 * que ainda não existe é criada com as datas do ciclo.
 */
final class ConferirFatura
{
    use LocatorAwareTrait;

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException Valor inválido ou cartão
     *   que não é do perfil aberto.
     */
    public function executar(int $cartaoId, Date $mes, string $total): Fatura
    {
        $total = trim($total);
        $centavos = $total === '' ? null : Dinheiro::deTexto($total);
        if ($total !== '' && $centavos === null) {
            throw new LancamentoRecusadoException('Informe o total como está no aplicativo do banco, por exemplo 1.321,00.');
        }
        /** @var \Financeiro\Model\Entity\Cartao|null $cartao */
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->where(['Cartoes.id' => $cartaoId])->first();
        if ($cartao === null) {
            throw new LancamentoRecusadoException('Cartão não encontrado.');
        }
        /** @var \Financeiro\Model\Table\FaturasTable $faturas */
        $faturas = $this->fetchTable('Financeiro.Faturas');

        /** @var \Financeiro\Model\Entity\Fatura */
        return $faturas->getConnection()->transactional(function () use ($faturas, $cartao, $mes, $centavos): Fatura {
            $fatura = $faturas->garantir($cartao, $mes);
            $fatura->set('total_informado_centavos', $centavos);

            /** @var \Financeiro\Model\Entity\Fatura */
            return $faturas->saveOrFail($fatura);
        });
    }
}
