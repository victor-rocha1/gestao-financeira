<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use App\Copia\CopiaDeSeguranca;
use Cake\Database\Exception\MissingConnectionException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Financeiro\Action\DefinirLimite;
use Financeiro\Service\AvisosDeVencimento;
use Financeiro\Service\CalculadoraDinheiroLivre;
use Financeiro\Service\ChecklistDoMes;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Service\PainelDoMes;
use Financeiro\Service\PosicaoDeAbertura;
use Financeiro\Service\SaldosDasContas;
use PDOException;

/**
 * O que o Início do Pessoal mostra (HU-35; Figma: Co-dashboard), lido uma vez só: o dinheiro
 * livre, o resumo do mês e o checklist (HU-31). O Início usa, e o Lançar também, quando abre
 * por cima dele (D3). Sem o banco, volta só com `erro` (Figma: Co-estado-erro).
 */
trait DadosDoInicio
{
    /**
     * O mês, como no Figma ("Maio de 2027"); o item aceso no menu diz que é o Início.
     */
    protected function tituloDoInicio(Date $hoje): string
    {
        return Formatador::formatarMes($hoje->year, $hoje->month);
    }

    /**
     * @return array<string, mixed>
     */
    protected function dadosDoInicio(Date $hoje): array
    {
        try {
            // Enquanto os passos 1 e 2 da Abertura (HU-14) não estiverem feitos, o Início leva até ela.
            $abertura = (new PosicaoDeAbertura())->ler();
            if ($abertura['passo'] < 3) {
                return ['abertura' => true, 'passo' => $abertura['passo'], 'comecou' => $abertura['passo'] > 1 || $abertura['saldos'] !== []];
            }
            $saldos = (new SaldosDasContas())->resumo();
            $contasAPagar = new ContasAPagarDoMes();
            $leitura = $contasAPagar->ler($hoje);
            $listaDeInvestimentos = new ListaDeInvestimentos();
            $investimentos = $listaDeInvestimentos->ativos();
            $livre = (new CalculadoraDinheiroLivre())->ler($hoje, $leitura, $saldos, $investimentos);
            $painel = new PainelDoMes($hoje);
            $seu = array_sum(array_map(
                fn(array $item): int => (int)$item['saldo'] - (int)($item['parte']['saldo'] ?? 0),
                $investimentos,
            ));
            // Do mês, só as contas que vencem neste mês (as atrasadas já estão no livre).
            $doMes = array_sum(array_map(
                fn(array $item): int => $item['competencia']->equals($hoje->firstOfMonth()) ? (int)$item['valor'] : 0,
                $leitura['pendentes'],
            ));

            return [
                'abertura' => false,
                'erro' => false,
                // Dos passos 3 ao 7 o Início já funciona, mas lembra que falta terminar.
                'passoDaAbertura' => $abertura['travada'] ? null : min(7, $abertura['passo']),
                'hoje' => $hoje,
                'livre' => $livre,
                'problemaDaCopia' => (new CopiaDeSeguranca())->problema(DateTime::now()),
                'avisos' => (new AvisosDeVencimento())->ler($hoje, $this->request->getAttribute('preferencias')['dias_aviso_vencimento'] ?? null, $leitura),
                // As pessoas cadastradas: com uma só, as telas dizem "Da sua mãe".
                'pessoas' => count($saldos['pessoas']),
                'gastos' => $painel->gastos($doMes),
                'cartoes' => $painel->cartoes(),
                'bancos' => $painel->bancos($saldos),
                'rendimentos' => $painel->rendimentos(),
                'proximos' => $painel->proximos($contasAPagar->grupos($hoje, $leitura)),
                'categorias' => $painel->ondeMaisGastei(),
                'patrimonio' => $painel->patrimonio($saldos, $seu),
                // Antes de 2027 o checklist mostra janeiro, o primeiro mês das contas cadastradas.
                'checklist' => (new ChecklistDoMes($hoje))->ler(DefinirLimite::primeiroMes($hoje)),
            ];
        } catch (PDOException | MissingConnectionException) {
            return ['abertura' => false, 'erro' => true];
        }
    }
}
