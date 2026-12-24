<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\MarcaRecusadaException;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Service\ChecklistDoMes;

/**
 * A marca feita à mão no checklist do mês de hoje (HU-31), para a conta paga por fora do
 * sistema. Vale só para o mês. A assinatura não se marca; o item que o lançamento já marcou
 * não se marca nem se desmarca à mão (o registro é o lançamento). Em Contas a pagar (HU-34),
 * a conta atrasada de um mês que passou também se marca ("Já estava paga": lançada em outro
 * mês), inclusive a assinatura.
 */
final class MarcarRecorrencia
{
    use LocatorAwareTrait;

    /**
     * @param \Cake\I18n\Date $hoje
     */
    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @param int $id
     * @param \Cake\I18n\Date|null $competencia Um mês que já passou; sem ele, o de hoje.
     * @return void
     * @throws \Financeiro\Action\Exception\MarcaRecusadaException
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Fora do checklist do mês.
     */
    public function marcar(int $id, ?Date $competencia = null): void
    {
        $mes = $this->mes();
        if ($competencia !== null && !$competencia->firstOfMonth()->lessThan($mes)) {
            throw new MarcaRecusadaException('Só um mês que já passou se marca assim.');
        }
        $mes = $competencia?->firstOfMonth() ?? $mes;
        $item = $this->conferir($id, $mes, $competencia !== null);
        if ($item['origem'] === 'mao') {
            return;
        }
        $marcas = $this->fetchTable('Financeiro.RecorrenciasMarcadas');
        $marca = $marcas->newEntity(['recorrencia_id' => $id, 'competencia' => $mes]);
        $marcas->getConnection()->transactional(fn(): bool => (bool)$marcas->saveOrFail($marca));
    }

    /**
     * @param int $id
     * @return void
     * @throws \Financeiro\Action\Exception\MarcaRecusadaException
     */
    public function desmarcar(int $id): void
    {
        $this->conferir($id, $this->mes(), false);
        $marcas = $this->fetchTable('Financeiro.RecorrenciasMarcadas');
        $marca = $marcas->find()->where(['RecorrenciasMarcadas.recorrencia_id' => $id, 'RecorrenciasMarcadas.competencia' => $this->mes()])->first();
        if ($marca !== null) {
            $marcas->getConnection()->transactional(fn(): bool => $marcas->deleteOrFail($marca));
        }
    }

    /**
     * O item no checklist do mês, se ele aceita a marca à mão.
     *
     * @param bool $atrasada Mês que passou: a assinatura e a conta do cartão também se marcam.
     * @return array<string, mixed>
     */
    private function conferir(int $id, Date $mes, bool $atrasada): array
    {
        $this->fetchTable('Financeiro.Recorrencias')->get($id);
        $checklist = (new ChecklistDoMes($this->hoje))->ler($mes);
        foreach ([...$checklist['contas'], ...$checklist['assinaturas']] as $item) {
            if ($item['id'] !== $id) {
                continue;
            }
            if ($item['tipo'] === TipoRecorrencia::Assinatura && !$atrasada) {
                throw new MarcaRecusadaException('A assinatura não se marca: ela aparece como cobrada quando o lançamento existe.');
            }
            if ($item['origem'] === 'lancamento') {
                throw new MarcaRecusadaException(sprintf('%s já está marcada pelo lançamento de %s.', $item['nome'], Formatador::formatarData($item['quando'])));
            }
            if ($item['origem'] === 'nada') {
                throw new MarcaRecusadaException(sprintf('%s não tem compras neste mês: não há o que pagar.', $item['nome']));
            }
            if (!$atrasada && !ChecklistDoMes::temCaixa($item)) {
                throw new MarcaRecusadaException(sprintf('%s cai no cartão: ela se marca sozinha quando entra na fatura.', $item['nome']));
            }

            return $item;
        }
        throw new MarcaRecusadaException('Esta conta não está no checklist deste mês.');
    }

    /**
     * O mês da marca: o de hoje, ou janeiro de 2027 antes do sistema começar.
     *
     * @return \Cake\I18n\Date
     */
    private function mes(): Date
    {
        return DefinirLimite::primeiroMes($this->hoje);
    }
}
