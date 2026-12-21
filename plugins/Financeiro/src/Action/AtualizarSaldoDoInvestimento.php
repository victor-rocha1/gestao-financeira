<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Service\SaldosDasContas;

/**
 * Atualizar o saldo de um investimento (HU-23), por categoria: o aplicativo do banco mostra o
 * saldo de cada uma (Casa ou carro, Viagens...). O saldo copiado, menos o saldo de agora da
 * categoria, entra como rendimento (positivo ou negativo) num lançamento só, com a categoria
 * principal do grupo rendimento. Não é receita. Com mais de uma aplicação na categoria, a
 * diferença se reparte pelo saldo de cada uma; na que tem parte de outra pessoa (HU-25), a parte
 * dela no que rendeu é dela, e só o resto entra como rendimento seu. Grava pela GravarLancamento (envio repetido recusado).
 *
 * Só o último saldo informado se exclui: tirar um do meio deixaria errados os que vieram depois.
 * Arquivada, nada muda: reative antes.
 *
 * A categoria de rendimento, quando falta, nasce na mesma transação do lançamento: se ele for
 * recusado, ela não fica.
 */
final class AtualizarSaldoDoInvestimento
{
    use LocatorAwareTrait;

    /**
     * Nome da categoria do rendimento, criada se o perfil ainda não tiver uma do grupo `rendimento`.
     */
    public const CATEGORIA = 'Rendimentos';

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * @param string $categoria A chave "tipo.banco" de ListaDeInvestimentos::atualizaveis().
     * @param int $saldoCentavos O saldo da categoria no aplicativo do banco, hoje.
     * @throws \Financeiro\Action\Exception\InvestimentoRecusadoException
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function atualizar(string $categoria, int $saldoCentavos, string $chaveEnvio): Lancamento
    {
        $grupo = (new ListaDeInvestimentos())->atualizaveis()[$categoria] ?? null;
        if ($grupo === null) {
            throw new InvestimentoRecusadoException('Nenhuma aplicação ativa com dinheiro nesta categoria: lance a aplicação antes de atualizar o saldo.');
        }
        $diferenca = $saldoCentavos - $grupo['saldo'];
        if ($diferenca === 0) {
            throw new InvestimentoRecusadoException(sprintf(
                'É o mesmo saldo de agora: não rendeu nada desde %s.',
                Formatador::formatarData($grupo['desde']),
            ));
        }
        $aplicacoes = [];
        foreach ((new ListaDeInvestimentos())->ativos() as $item) {
            $aplicacoes[$item['investimento']->id] = $item;
        }
        $linhas = [];
        $meu = $diferenca;
        foreach (Dinheiro::repartir($diferenca, $grupo['aplicacoes']) as $id => $parte) {
            if ($parte === 0) {
                continue;
            }
            $investimento = $aplicacoes[$id]['investimento'];
            $linhas[] = ['conta_id' => $investimento->conta_id, 'valor_centavos' => $parte];
            $dela = $investimento->parteDaPessoa($parte, $aplicacoes[$id]['saldo'], $aplicacoes[$id]['parte']['saldo'] ?? 0);
            if ($dela !== 0) {
                $linhas[] = ['conta_id' => $investimento->pessoa_conta_id, 'valor_centavos' => -$dela, 'guardado_em_conta_id' => $investimento->conta_id];
                $meu -= $dela;
            }
        }
        /** @var \Financeiro\Model\Table\CategoriasTable $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias');

        return $categorias->getConnection()->transactional(function () use ($categorias, $chaveEnvio, $grupo, $diferenca, $linhas, $meu): Lancamento {
            // Sem parte minha (um centavo que coube a ela), não há rendimento meu a lançar.
            if ($meu !== 0) {
                $linhas[] = [
                    'categoria_id' => $categorias->principalDoGrupo('rendimento', self::CATEGORIA),
                    'valor_centavos' => -$meu,
                    'competencia' => $this->hoje->firstOfMonth(),
                ];
            }

            return $this->gravar->criar([
                'chave_envio' => $chaveEnvio,
                'tipo' => TipoLancamento::Rendimento->value,
                'data' => $this->hoje,
                'descricao' => $grupo['nome'],
                'valor_total_centavos' => abs($diferenca),
                'linhas' => $linhas,
            ]);
        });
    }

    /**
     * Exclui o último saldo informado; a GravarLancamento guarda o histórico para o Desfazer.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Excluída ou de outro perfil.
     * @throws \Financeiro\Action\Exception\InvestimentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function excluir(int $investimentoId, int $lancamentoId): Lancamento
    {
        $this->conferirUltimo($investimentoId, $lancamentoId);
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get($lancamentoId, contain: ['Linhas']);
        // O saldo de uma categoria com mais de uma aplicação sai de todas: vale a mesma regra em cada uma.
        $contas = array_filter(array_map(fn($linha): ?int => $linha->conta_id, $lancamento->linhas));
        $aplicacoes = $this->fetchTable('Financeiro.Investimentos')->find('naoExcluidos')
            ->where(['Investimentos.conta_id IN' => $contas, 'Investimentos.id !=' => $investimentoId])
            ->all();
        foreach ($aplicacoes as $outra) {
            $this->conferirUltimo((int)$outra->get('id'), $lancamentoId);
        }
        if ((new SaldosDasContas())->faltariaDaPessoa($lancamentoId, false)) {
            throw new InvestimentoRecusadoException(AplicarOuResgatar::DELA_JA_USADO);
        }

        return $this->gravar->excluir($lancamento->id, $lancamento->versao);
    }

    /**
     * O Desfazer dos avisos passa pela GravarLancamento, como o de qualquer lançamento. Se for
     * um saldo, recusa quando o que veio depois nas aplicações dele contou com ele (ao tirar)
     * ou sem ele (ao devolver):
     *
     * - outro saldo informado: sempre;
     * - um resgate: ao tirar e, se o saldo caiu, ao devolver (a aplicação ficaria negativa);
     * - ao devolver, um lançamento com data de antes dele: já estaria no saldo informado.
     *
     * @param string $operacao excluir (desfazer o que salvou) ou restaurar (desfazer a exclusão).
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function conferirDesfazer(Lancamento $lancamento, string $operacao): void
    {
        if ($lancamento->tipo !== TipoLancamento::Rendimento->value) {
            return;
        }
        $rendeu = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            // Só as aplicações: a conta da pessoa (HU-25) tem outros lançamentos que não são destes.
            ->where(['lancamento_id' => $lancamento->id, 'conta_id IS NOT' => null, 'guardado_em_conta_id IS' => null])
            ->all()
            ->combine('conta_id', 'valor_centavos')
            ->toArray();
        $restaurar = $operacao === 'restaurar';
        $depois = $this->fetchTable('Financeiro.Lancamentos')->find()
            ->innerJoinWith('Linhas', fn($linhas) => $linhas->where(['Linhas.conta_id IN' => array_keys($rendeu)]))
            ->where([
                'Lancamentos.id >' => $lancamento->id,
                'Lancamentos.deleted_at IS' => null,
            ]);
        foreach ($depois as $outro) {
            $motivo = match (true) {
                $outro->get('tipo') === TipoLancamento::Rendimento->value => 'um saldo informado depois deste',
                $restaurar && $outro->get('data')->lessThan($lancamento->data) => 'um lançamento de antes deste saldo',
                $outro->get('tipo') === TipoLancamento::Resgate->value && (!$restaurar || min($rendeu) < 0) => 'um resgate depois deste',
                default => null,
            };
            if ($motivo !== null) {
                throw new LancamentoRecusadoException("Já tem $motivo: não dá mais para desfazer.");
            }
        }
        if ((new SaldosDasContas())->faltariaDaPessoa($lancamento->id, $restaurar)) {
            throw new LancamentoRecusadoException(AplicarOuResgatar::DELA_JA_USADO);
        }
    }

    /**
     * Recusa se a aplicação estiver arquivada ou se o lançamento não for o último saldo dela.
     */
    private function conferirUltimo(int $investimentoId, int $lancamentoId): void
    {
        $detalhe = (new ListaDeInvestimentos())->detalhe($investimentoId, $this->hoje);
        if ($detalhe['investimento']->conta?->arquivada_em !== null) {
            throw new InvestimentoRecusadoException('Reative a aplicação antes de excluir um saldo.');
        }
        if (self::ultimoSaldo($detalhe['registros']) !== $lancamentoId) {
            throw new InvestimentoRecusadoException('Só dá para excluir o último saldo informado desta aplicação.');
        }
        // Do mais novo até ele: um resgate de depois pode ter contado com este rendimento (HU-24).
        $saldos = [];
        $rendimento = 0;
        foreach ($detalhe['registros'] as $registro) {
            if ($registro['lancamento_id'] === $lancamentoId) {
                $rendimento = $registro['valor'];
                break;
            }
            $saldos[] = $registro['saldo'];
        }
        if ($saldos !== [] && $rendimento > 0 && min($saldos) < $rendimento) {
            throw new InvestimentoRecusadoException('Tem um resgate depois deste saldo: exclua o resgate antes.');
        }
    }

    /**
     * O id do saldo informado mais recente, nos registros do mais novo para o mais antigo.
     *
     * @param list<array<string, mixed>> $registros ListaDeInvestimentos::detalhe()['registros']
     */
    public static function ultimoSaldo(array $registros): ?int
    {
        foreach ($registros as $registro) {
            if ($registro['tipo'] === TipoLancamento::Rendimento->value) {
                return $registro['lancamento_id'];
            }
        }

        return null;
    }
}
