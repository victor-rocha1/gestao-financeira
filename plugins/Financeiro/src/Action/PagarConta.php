<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\LivreNoCaixa;

/**
 * "Já paguei" e "Separado para impostos" dos Pagamentos (HU-33 F6; Figma: Co-vr-pagamentos e
 * Co-vr-pagar-contabilidade). Pagar grava o gasto da conta fixa (pela LancarGasto) e a linha do
 * mês em `contas_a_pagar` com o lançamento, tudo ou nada. Separar soma o valor à reserva
 * "Impostos", que já fica fora do livre. O sistema só registra: o pagamento é feito no banco.
 */
final class PagarConta
{
    use LocatorAwareTrait;

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * @param array{conta_id: int, data: \Cake\I18n\Date, chave_envio: string} $dados
     */
    public function pagar(int $recorrencia, array $dados): Lancamento
    {
        $item = (new ContasAPagarDoMes())->daRecorrencia($recorrencia, $this->hoje);
        if ($item === null) {
            throw new LancamentoRecusadoException('Esta conta já foi paga ou não vence neste mês.');
        }

        return $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(function () use ($item, $dados): Lancamento {
            $lancamento = (new LancarGasto($this->gravar))->executar([
                'valor_centavos' => $item['valor'],
                'categoria_id' => $item['categoria_id'],
                'conta_id' => $dados['conta_id'],
                'data' => $dados['data'],
                'descricao' => $item['nome'],
                'chave_envio' => $dados['chave_envio'],
            ]);
            $contas = $this->fetchTable('Financeiro.ContasAPagar');
            if ($item['id'] !== null) {
                // O pagamento anterior foi desfeito: a linha do mês passa a apontar para o novo.
                $linha = $contas->get($item['id']);
                $linha->set(['lancamento_id' => $lancamento->id, 'conta_id' => $dados['conta_id']]);
                $contas->saveOrFail($linha);

                return $lancamento;
            }
            $contas->saveOrFail($contas->newEntity([
                'recorrencia_id' => $item['recorrencia_id'],
                'nome' => $item['nome'],
                'categoria_id' => $item['categoria_id'],
                'conta_id' => $dados['conta_id'],
                'valor_centavos' => $item['valor'],
                'competencia' => $this->hoje->firstOfMonth(),
                'vence_em' => $item['vence_em'],
                'lancamento_id' => $lancamento->id,
            ], ['accessibleFields' => ['*' => true]]));

            return $lancamento;
        });
    }

    /**
     * Soma o valor à reserva "Impostos" da conta (criada se faltar). Não passa do livre.
     */
    public function separarParaImpostos(int $conta, int $valor): void
    {
        if ($valor <= 0) {
            throw new LancamentoRecusadoException('Informe um valor maior que zero.');
        }
        $this->fetchTable('Financeiro.Reservas')->getConnection()->transactional(function () use ($conta, $valor): void {
            $this->somarNaReserva($conta, $valor);
        });
    }

    private function somarNaReserva(int $conta, int $valor): void
    {
        $livre = (new LivreNoCaixa())->ler($this->hoje)['livre'];
        if ($valor > $livre) {
            throw new LancamentoRecusadoException('Maior que o livre no caixa.');
        }
        $reservas = $this->fetchTable('Financeiro.Reservas');
        $reserva = $reservas->find()
            ->where(['Reservas.nome' => GravarSaldoInicial::RESERVA, 'Reservas.encerrada_em IS' => null])
            ->orderBy(['Reservas.id' => 'ASC'])
            ->first();
        if ($reserva === null) {
            $reserva = $reservas->newEntity(['conta_id' => $conta, 'nome' => GravarSaldoInicial::RESERVA, 'valor_centavos' => 0], ['accessibleFields' => ['*' => true]]);
        }
        $reserva->set('valor_centavos', (int)$reserva->get('valor_centavos') + $valor);
        $reservas->saveOrFail($reserva);
    }
}
