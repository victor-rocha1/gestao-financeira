<?php
declare(strict_types=1);

namespace Financeiro\Action;

use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Service\ListaDeCartoes;

/**
 * A conta fixa e a assinatura cadastradas num cartão entram sozinhas na fatura, no dia da
 * cobrança (HU-31): quem cobra é o cartão, não há o que pagar à mão. Conta do mês do cadastro em
 * diante, inclusive os meses em que o sistema não foi aberto. A que já foi lançada ou marcada à
 * mão não se repete. A que foi desfeita e a que cairia numa fatura fechada e já paga não entram
 * sozinhas: ficam em Contas a pagar.
 */
final class LancarCobrancasDoCartao
{
    use LocatorAwareTrait;

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * @return list<array{nome: string, valor: int, cartao: string}> O que entrou agora.
     */
    public function executar(): array
    {
        $aCobrar = $this->aCobrar();
        if ($aCobrar === []) {
            return [];
        }
        $pagar = new PagarConta($this->gravar, $this->hoje);
        $cartoes = array_column((new ListaDeCartoes())->ativos(), null, 'conta_id');
        $entraram = [];
        foreach ((new ContasAPagarDoMes())->ler($this->hoje)['pendentes'] as $item) {
            $chave = $item['recorrencia_id'] . '|' . $item['competencia']->format('Y-m');
            // Com `id`, a cobrança do mês já existiu e foi desfeita.
            if (!isset($aCobrar[$chave]) || $item['id'] !== null || $item['no_cartao'] === null) {
                continue;
            }
            if ($this->faturaJaPaga($cartoes[$item['conta_id']], $item['vence_em'])) {
                continue;
            }
            try {
                $pagar->pagar((int)$item['recorrencia_id'], [
                    'conta_id' => (int)$item['conta_id'],
                    'data' => $item['vence_em'],
                    'chave_envio' => self::chave($chave),
                    'competencia' => $item['competencia'],
                ]);
                $entraram[] = ['nome' => $item['nome'], 'valor' => $item['valor'], 'cartao' => $item['no_cartao']];
            } catch (EnvioRepetidoException | LancamentoRecusadoException) {
                // Duas telas abertas ao mesmo tempo, ou a categoria arquivada: fica em Contas a pagar.
                continue;
            }
        }

        return $entraram;
    }

    /**
     * A cobrança cairia numa fatura que fechou e já foi paga: entrar nela criaria uma dívida. A
     * aberta, mesmo paga adiantada, continua recebendo.
     */
    private function faturaJaPaga(Cartao $cartao, Date $data): bool
    {
        $faturas = new FaturasDoCartao();
        $mes = $faturas->faturaAberta($cartao, $data);

        return $mes->lessThan($faturas->faturaAberta($cartao, $this->hoje)) && $faturas->quitada($cartao, $mes);
    }

    /**
     * As cobranças cujo dia já chegou e que não têm a linha do mês em `contas_a_pagar`. Uma
     * consulta leve: roda a cada tela.
     *
     * @return array<string, true> "recorrência|AAAA-MM".
     */
    private function aCobrar(): array
    {
        $mes = $this->hoje->firstOfMonth();
        $limite = $mes->subMonths(ContasAPagarDoMes::MESES_ATRASADOS);
        /** @var list<\Financeiro\Model\Entity\Recorrencia> $recorrencias */
        $recorrencias = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->innerJoinWith('Contas', fn(SelectQuery $contas) => $contas->where([
                'Contas.tipo' => TipoConta::Cartao->value,
                'Contas.arquivada_em IS' => null,
            ]))
            ->where([
                'Recorrencias.tipo IN' => [TipoRecorrencia::ContaFixa->value, TipoRecorrencia::Assinatura->value],
                'Recorrencias.created_at IS NOT' => null,
            ])
            ->all()
            ->toList();
        $aCobrar = [];
        foreach ($recorrencias as $recorrencia) {
            for ($competencia = $limite; !$competencia->greaterThan($mes); $competencia = $competencia->addMonths(1)) {
                if (
                    ContasAPagarDoMes::valeNoMes($recorrencia, $competencia)
                    && !ContasAPagarDoMes::vencimento($recorrencia, $competencia)->greaterThan($this->hoje)
                ) {
                    $aCobrar[$recorrencia->id . '|' . $competencia->format('Y-m')] = true;
                }
            }
        }
        if ($aCobrar === []) {
            return [];
        }
        $registradas = $this->fetchTable('Financeiro.ContasAPagar')->find()
            ->where([
                'ContasAPagar.recorrencia_id IN' => array_unique(array_map(intval(...), array_keys($aCobrar))),
                'ContasAPagar.competencia >=' => $limite,
            ])
            ->all();
        foreach ($registradas as $linha) {
            unset($aCobrar[$linha->recorrencia_id . '|' . $linha->competencia->format('Y-m')]);
        }

        return $aCobrar;
    }

    /**
     * A mesma cobrança tem sempre a mesma chave de envio: dois pedidos juntos gravam uma vez só.
     */
    private static function chave(string $cobranca): string
    {
        $hash = md5('cobranca-no-cartao|' . $cobranca);

        return sprintf('%s-%s-4%s-8%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 13, 3), substr($hash, 17, 3), substr($hash, 20, 12));
    }
}
