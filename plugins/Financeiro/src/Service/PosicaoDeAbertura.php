<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\PerfilAberto;

/**
 * A posição de 31/12/2026 do perfil aberto (HU-14 e HU-32), lida dos lançamentos da Abertura:
 *
 * - o saldo de cada conta (passo 1) e o dinheiro de cada pessoa guardado em cada conta (2);
 * - a dívida de cada cartão na fatura fechada e na aberta (3);
 * - as compras parceladas de antes de 2027, com as parcelas que faltam (4);
 * - o saldo de cada aplicação (5), com a parte de outra pessoa fora do que é meu. A que já
 *   estava no saldo digitado no passo 1 sai dele: `saldos` é o digitado, `totalContas` é o que
 *   fica nas contas;
 * - o patrimônio inicial: contas e aplicações (o que é meu) menos os terceiros e toda a
 *   dívida do cartão, inclusive as parcelas que faltam (Arquitetura, patrimônio líquido);
 * - o passo atual e se está travada.
 */
final class PosicaoDeAbertura
{
    use LocatorAwareTrait;

    /**
     * Quantos passos a Abertura tem. O último é o conferir, que trava.
     */
    public const PASSOS = 8;

    /**
     * @return array{
     *     saldos: array<int, int>,
     *     terceiros: array<int, array<int, int>>,
     *     cartoes: array<int, array{fechada: int, aberta: int}>,
     *     parceladas: list<array{id: int, versao: int, descricao: string|null, cartao_id: int, categoria_id: int|null, data: \Cake\I18n\Date, parcela: int, total: int, faltam: int, falta_pagar: int}>,
     *     investimentos: array<int, int>,
     *     separado: array<int, int>,
     *     investidoDaConta: array<int, int>,
     *     lancamentos: array{saldos: array<int, \Financeiro\Model\Entity\Lancamento>, terceiros: array<int, array<int, \Financeiro\Model\Entity\Lancamento>>, cartoes: array<int, array<string, \Financeiro\Model\Entity\Lancamento>>, investimentos: array<int, \Financeiro\Model\Entity\Lancamento>},
     *     totalContas: int,
     *     totalTerceiros: int,
     *     totalCartoes: int,
     *     totalParcelas: int,
     *     totalInvestimentos: int,
     *     patrimonio: int,
     *     passo: int,
     *     travada: bool
     * }
     */
    public function ler(): array
    {
        $tipos = $this->fetchTable('Financeiro.Contas')->find()
            ->select(['id', 'tipo'])
            ->all()
            ->combine('id', 'tipo')
            ->toArray();
        $comSaldo = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo());
        $cartaoDaConta = $this->fetchTable('Financeiro.Cartoes')->find()->all()->combine('conta_id', 'id')->toArray();
        $investimentoDaConta = $this->fetchTable('Financeiro.Investimentos')->find()->all()->combine('conta_id', 'id')->toArray();
        $faturas = $this->fetchTable('Financeiro.Faturas')->find()->all()->indexBy('id')->toArray();
        $cartoes = $this->fetchTable('Financeiro.Cartoes')->find()->all()->indexBy('id')->toArray();

        $lancamentos = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where(['Lancamentos.tipo' => TipoLancamento::Abertura->value, 'Lancamentos.deleted_at IS' => null])
            ->orderBy(['Lancamentos.id' => 'ASC'])
            ->all();

        $saldos = [];
        $terceiros = [];
        $porCartao = [];
        $investimentos = [];
        // Investimento => a conta em cujo saldo ele já estava, e quanto saiu de cada conta assim.
        $separado = [];
        $investidoDaConta = [];
        $deTerceirosNasAplicacoes = 0;
        $doLancamento = ['saldos' => [], 'terceiros' => [], 'cartoes' => [], 'investimentos' => []];
        foreach ($lancamentos as $lancamento) {
            $aplicacao = null;
            foreach ($lancamento->linhas as $linha) {
                $aplicacao ??= $investimentoDaConta[$linha->conta_id] ?? null;
            }
            foreach ($lancamento->linhas as $linha) {
                $tipo = $tipos[$linha->conta_id] ?? null;
                $guardadaEm = $linha->guardado_em_conta_id;
                if ($guardadaEm !== null && isset($investimentoDaConta[$guardadaEm])) {
                    $deTerceirosNasAplicacoes += -$linha->valor_centavos;
                } elseif ($guardadaEm !== null) {
                    $terceiros[$linha->conta_id][$guardadaEm] = -$linha->valor_centavos;
                    $doLancamento['terceiros'][$linha->conta_id][$guardadaEm] = $lancamento;
                } elseif ($aplicacao !== null && in_array($tipo, $comSaldo, true)) {
                    $separado[$aplicacao] = $linha->conta_id;
                    $investidoDaConta[$linha->conta_id] = ($investidoDaConta[$linha->conta_id] ?? 0) - $linha->valor_centavos;
                } elseif (in_array($tipo, $comSaldo, true)) {
                    $saldos[$linha->conta_id] = $linha->valor_centavos;
                    $doLancamento['saldos'][$linha->conta_id] = $lancamento;
                } elseif ($tipo === TipoConta::Cartao->value && isset($cartaoDaConta[$linha->conta_id], $faturas[$linha->fatura_id])) {
                    $cartaoId = $cartaoDaConta[$linha->conta_id];
                    $qual = $this->qualFatura($cartoes[$cartaoId], $faturas[$linha->fatura_id]->mes);
                    $porCartao[$cartaoId] ??= ['fechada' => 0, 'aberta' => 0];
                    // Soma: se o ciclo do cartão mudou depois do passo 3, dois valores podem cair
                    // na mesma fatura, e o patrimônio não pode perder nenhum deles.
                    $porCartao[$cartaoId][$qual] += -$linha->valor_centavos;
                    $doLancamento['cartoes'][$cartaoId][$qual] = $lancamento;
                } elseif ($tipo === TipoConta::Investimento->value && isset($investimentoDaConta[$linha->conta_id])) {
                    $id = $investimentoDaConta[$linha->conta_id];
                    $investimentos[$id] = $linha->valor_centavos;
                    $doLancamento['investimentos'][$id] = $lancamento;
                }
            }
        }

        $parceladas = $this->parceladas($cartaoDaConta);
        $totalContas = array_sum($saldos) - array_sum($investidoDaConta);
        $totalTerceiros = array_sum(array_map('array_sum', $terceiros));
        $totalParcelas = array_sum(array_column($parceladas, 'falta_pagar'));
        $totalCartoes = array_sum(array_map('array_sum', $porCartao)) + $totalParcelas;
        $totalInvestimentos = array_sum($investimentos) - $deTerceirosNasAplicacoes;
        $perfil = $this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id());

        return [
            'saldos' => $saldos,
            'terceiros' => $terceiros,
            'cartoes' => $porCartao,
            'parceladas' => $parceladas,
            'investimentos' => $investimentos,
            'separado' => $separado,
            'investidoDaConta' => $investidoDaConta,
            'lancamentos' => $doLancamento,
            'totalContas' => $totalContas,
            'totalTerceiros' => $totalTerceiros,
            'totalCartoes' => $totalCartoes,
            'totalParcelas' => $totalParcelas,
            'totalInvestimentos' => $totalInvestimentos,
            'patrimonio' => $totalContas - $totalTerceiros + $totalInvestimentos - $totalCartoes,
            'passo' => (int)$perfil->get('abertura_passo'),
            'travada' => $perfil->get('abertura_concluida_em') !== null,
        ];
    }

    /**
     * "fechada" ou "aberta": a fatura da dívida de abertura de um cartão.
     */
    private function qualFatura(\Financeiro\Model\Entity\Cartao $cartao, Date $mes): string
    {
        $ciclo = new CicloDoCartao($cartao->dia_fechamento, $cartao->dia_vencimento);

        return $mes->firstOfMonth()->lessThan($ciclo->faturaDaCompra(new Date(GravarLancamento::ABERTURA))) ? 'fechada' : 'aberta';
    }

    /**
     * Compras no cartão de antes de 2027, que só a Abertura grava (passo 4).
     *
     * @param array<int, int> $cartaoDaConta
     * @return list<array{id: int, versao: int, descricao: string|null, cartao_id: int, categoria_id: int|null, data: \Cake\I18n\Date, parcela: int, total: int, faltam: int, falta_pagar: int}>
     */
    private function parceladas(array $cartaoDaConta): array
    {
        $compras = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where([
                'Lancamentos.tipo' => TipoLancamento::CompraCartao->value,
                'Lancamentos.deleted_at IS' => null,
                'Lancamentos.data <' => new Date(GravarLancamento::INICIO),
            ])
            ->orderBy(['Lancamentos.id' => 'ASC'])
            ->all();
        $lista = [];
        foreach ($compras as $compra) {
            $noCartao = array_values(array_filter($compra->linhas, fn($linha): bool => isset($cartaoDaConta[$linha->conta_id])));
            if ($noCartao === []) {
                continue;
            }
            $lista[] = [
                'id' => $compra->id,
                'versao' => $compra->versao,
                'descricao' => $compra->descricao,
                'cartao_id' => $cartaoDaConta[$noCartao[0]->conta_id],
                'categoria_id' => array_values(array_filter($compra->linhas, fn($linha): bool => $linha->categoria_id !== null))[0]->categoria_id ?? null,
                'data' => $compra->data,
                'parcela' => -$noCartao[0]->valor_centavos,
                'total' => $compra->parcelas,
                'faltam' => count($noCartao),
                'falta_pagar' => -array_sum(array_map(fn($linha): int => $linha->valor_centavos, $noCartao)),
            ];
        }

        return $lista;
    }
}
