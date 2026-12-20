<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;

/**
 * Lançar gasto (HU-09): a conta perde o valor e a categoria recebe, no mês da data.
 * Quem grava é a GravarLancamento (tudo ou nada, envio repetido recusado).
 */
final class LancarGasto
{
    public function __construct(private readonly GravarLancamento $gravar)
    {
    }

    /**
     * @param array{valor_centavos: int, categoria_id: int, conta_id: int, data: \Cake\I18n\Date, descricao: string|null, chave_envio: string} $gasto
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function executar(array $gasto): Lancamento
    {
        return $this->gravar->criar(['chave_envio' => $gasto['chave_envio']] + $this->dados($gasto));
    }

    /**
     * Troca o gasto (HU-12): valor, categoria, conta, data e descrição. A conta antiga recebe
     * o valor de volta e a nova perde, na mesma gravação.
     *
     * @param array{valor_centavos: int, categoria_id: int, conta_id: int, data: \Cake\I18n\Date, descricao: string|null} $gasto
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function editar(int $id, int $versao, array $gasto): Lancamento
    {
        return $this->gravar->editar($id, $versao, $this->dados($gasto));
    }

    /**
     * @param array<string, mixed> $gasto
     * @return array<string, mixed>
     */
    private function dados(array $gasto): array
    {
        $valor = $gasto['valor_centavos'];

        return [
            'tipo' => TipoLancamento::Gasto->value,
            'data' => $gasto['data'],
            'descricao' => $gasto['descricao'],
            'valor_total_centavos' => $valor,
            'linhas' => [
                [
                    'categoria_id' => $gasto['categoria_id'],
                    'valor_centavos' => $valor,
                    'competencia' => $gasto['data']->firstOfMonth(),
                ],
                ['conta_id' => $gasto['conta_id'], 'valor_centavos' => -$valor],
            ],
        ];
    }
}
