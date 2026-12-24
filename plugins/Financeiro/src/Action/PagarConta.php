<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\LivreNoCaixa;

/**
 * "Já paguei" e "Separado para impostos" dos Pagamentos (HU-33 F6; Figma: Co-vr-pagamentos e
 * Co-vr-pagar-contabilidade). Pagar grava o gasto da conta fixa (pela LancarGasto ou, no cartão,
 * pela LancarCompraNoCartao) e a linha do mês em `contas_a_pagar` com o lançamento, tudo ou nada.
 * Separar soma o valor à reserva "Impostos", que já fica fora do livre. O sistema só registra: o
 * pagamento é feito no banco.
 */
final class PagarConta
{
    use LocatorAwareTrait;

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * @param array{conta_id: int, data: \Cake\I18n\Date, chave_envio: string, competencia?: \Cake\I18n\Date|null, valor_centavos?: int} $dados
     *   Sem `competencia`, a conta deste mês; com ela, a de um mês atrasado.
     */
    public function pagar(int $recorrencia, array $dados): Lancamento
    {
        $item = (new ContasAPagarDoMes())->daRecorrencia($recorrencia, $this->hoje, $dados['competencia'] ?? null);
        if ($item === null) {
            throw new LancamentoRecusadoException('Esta conta já foi paga ou não vence neste mês.');
        }

        return $this->gravarPagamento($item, $dados);
    }

    /**
     * "Já paguei" da conta avulsa (HU-34 C5): o gasto e o lançamento na linha dela.
     *
     * @param array{conta_id: int, data: \Cake\I18n\Date, chave_envio: string, valor_centavos?: int} $dados
     */
    public function pagarAvulsa(int $id, array $dados): Lancamento
    {
        $item = (new ContasAPagarDoMes())->daAvulsa($id, $this->hoje);
        if ($item === null) {
            throw new LancamentoRecusadoException('Esta conta já foi paga ou foi cancelada.');
        }

        return $this->gravarPagamento($item, $dados);
    }

    /**
     * @param array<string, mixed> $item Da ContasAPagarDoMes.
     * @param array<string, mixed> $dados
     */
    private function gravarPagamento(array $item, array $dados): Lancamento
    {
        if (!$this->fetchTable('Financeiro.Categorias')->exists(['Categorias.id' => $item['categoria_id'], 'Categorias.arquivada_em IS' => null])) {
            throw new LancamentoRecusadoException('A categoria desta conta está arquivada. Reative em Categorias para pagar.');
        }

        return $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional(function () use ($item, $dados): Lancamento {
            $gasto = [
                // O valor pago (a conta de luz que veio maior); a linha guarda o previsto.
                'valor_centavos' => $dados['valor_centavos'] ?? $item['valor'],
                'categoria_id' => $item['categoria_id'],
                'data' => $dados['data'],
                'descricao' => $item['nome'],
                'chave_envio' => $dados['chave_envio'],
            ];
            // Cobrada no cartão: entra na fatura, e o dinheiro da conta não muda.
            $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->where(['Cartoes.conta_id' => (int)$dados['conta_id']])->first();
            $lancamento = $cartao === null
                ? (new LancarGasto($this->gravar))->executar($gasto + ['conta_id' => $dados['conta_id']])
                : (new LancarCompraNoCartao($this->gravar))->executar($gasto + ['cartao_id' => (int)$cartao->id, 'parcelas' => 1]);
            $contas = $this->fetchTable('Financeiro.ContasAPagar');
            if ($item['id'] !== null) {
                // O pagamento anterior foi desfeito: a linha do mês passa a apontar para o novo.
                $linha = $contas->get($item['id']);
                $linha->patch(['lancamento_id' => $lancamento->id, 'conta_id' => $dados['conta_id']]);
                $contas->saveOrFail($linha);

                return $lancamento;
            }
            $contas->saveOrFail($contas->newEntity([
                'recorrencia_id' => $item['recorrencia_id'],
                'nome' => $item['nome'],
                'categoria_id' => $item['categoria_id'],
                'conta_id' => $dados['conta_id'],
                'valor_centavos' => $item['valor'],
                'competencia' => $item['competencia'],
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

    /**
     * Corrige o que foi separado a mais: tira da reserva "Impostos", e o valor volta ao livre.
     */
    public function tirarDosImpostos(int $valor): void
    {
        if ($valor <= 0) {
            throw new LancamentoRecusadoException('Informe um valor maior que zero.');
        }
        $reservas = $this->fetchTable('Financeiro.Reservas');
        $reservas->getConnection()->transactional(function () use ($reservas, $valor): void {
            $reserva = $this->reservaDosImpostos();
            $separado = (int)$reserva?->get('valor_centavos');
            if ($reserva === null || $valor > $separado) {
                throw new LancamentoRecusadoException('Maior que o separado para impostos: ' . Formatador::formatarMoeda($separado) . '.');
            }
            $reserva->set('valor_centavos', $separado - $valor);
            $reservas->saveOrFail($reserva);
        });
    }

    private function reservaDosImpostos(): ?EntityInterface
    {
        return $this->fetchTable('Financeiro.Reservas')->find()
            ->where(['Reservas.nome' => GravarSaldoInicial::RESERVA, 'Reservas.encerrada_em IS' => null])
            ->orderBy(['Reservas.id' => 'ASC'])
            ->first();
    }

    private function somarNaReserva(int $conta, int $valor): void
    {
        $livre = (new LivreNoCaixa())->ler($this->hoje)['livre'];
        if ($valor > $livre) {
            throw new LancamentoRecusadoException('Maior que o livre no caixa.');
        }
        $reservas = $this->fetchTable('Financeiro.Reservas');
        $reserva = $this->reservaDosImpostos();
        if ($reserva === null) {
            $reserva = $reservas->newEntity(['conta_id' => $conta, 'nome' => GravarSaldoInicial::RESERVA, 'valor_centavos' => 0], ['accessibleFields' => ['*' => true]]);
        }
        $reserva->set('valor_centavos', (int)$reserva->get('valor_centavos') + $valor);
        $reservas->saveOrFail($reserva);
    }
}
