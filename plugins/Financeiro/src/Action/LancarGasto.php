<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;

/**
 * Lançar gasto (HU-09): a conta perde o valor e a categoria recebe, no mês da data.
 * Quem grava é a GravarLancamento (tudo ou nada, envio repetido recusado).
 *
 * Dividido com uma pessoa (HU-36; Arquitetura, regra 8), com `pessoa_id` e `parte_centavos`: a
 * categoria recebe só a sua parte, e a conta da pessoa recebe a dela, que é o que ela deve.
 */
final class LancarGasto
{
    use LocatorAwareTrait;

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
        // Dividido com uma pessoa (HU-36): a parte dela vira o que ela deve, fora da categoria.
        $pessoa = $gasto['pessoa_id'] ?? null;
        $parte = $pessoa === null ? 0 : (int)($gasto['parte_centavos'] ?? 0);
        if ($pessoa !== null && ($parte <= 0 || $parte >= $valor)) {
            throw new LancamentoRecusadoException('A parte dela precisa ser maior que zero e menor que o valor.');
        }
        if ($pessoa !== null && !$this->fetchTable('Financeiro.Contas')->pessoaAtiva($pessoa)) {
            throw new LancamentoRecusadoException('Escolha de quem é.');
        }
        $linhas = [
            [
                'categoria_id' => $gasto['categoria_id'],
                'valor_centavos' => $valor - $parte,
                'competencia' => $gasto['data']->firstOfMonth(),
            ],
            ['conta_id' => $gasto['conta_id'], 'valor_centavos' => -$valor],
        ];
        if ($pessoa !== null) {
            $linhas[] = ['conta_id' => $pessoa, 'valor_centavos' => $parte];
        }

        return [
            'tipo' => TipoLancamento::Gasto->value,
            'data' => $gasto['data'],
            'descricao' => $gasto['descricao'],
            'valor_total_centavos' => $valor,
            'linhas' => $linhas,
        ];
    }
}
