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
use OverflowException;

/**
 * Atualizar o saldo de um investimento (HU-23), por categoria: o aplicativo do banco mostra o
 * saldo de cada uma (Casa ou carro, Viagens...). O saldo copiado, menos o saldo de agora da
 * categoria, entra como rendimento (positivo ou negativo) num lançamento só, com a categoria
 * principal do grupo rendimento. Não é receita. Com mais de uma aplicação na categoria, a
 * diferença se reparte pelo saldo de cada uma. Grava pela GravarLancamento (envio repetido recusado).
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
        $contas = $this->fetchTable('Financeiro.Investimentos')->find()
            ->where(['Investimentos.id IN' => array_keys($grupo['aplicacoes'])])
            ->all()
            ->combine('id', 'conta_id')
            ->toArray();
        try {
            $partes = Dinheiro::repartir($diferenca, $grupo['aplicacoes']);
        } catch (OverflowException) {
            throw new InvestimentoRecusadoException('Este saldo é alto demais. Confira o valor.');
        }
        $linhas = [];
        foreach ($partes as $id => $parte) {
            if ($parte !== 0) {
                $linhas[] = ['conta_id' => (int)$contas[$id], 'valor_centavos' => $parte];
            }
        }
        /** @var \Financeiro\Model\Table\CategoriasTable $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias');

        return $categorias->getConnection()->transactional(fn(): Lancamento => $this->gravar->criar([
            'chave_envio' => $chaveEnvio,
            'tipo' => TipoLancamento::Rendimento->value,
            'data' => $this->hoje,
            'descricao' => $grupo['nome'],
            'valor_total_centavos' => abs($diferenca),
            'linhas' => [
                ...$linhas,
                [
                    'categoria_id' => $categorias->principalDoGrupo('rendimento', self::CATEGORIA),
                    'valor_centavos' => -$diferenca,
                    'competencia' => $this->hoje->firstOfMonth(),
                ],
            ],
        ]));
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

        return $this->gravar->excluir($lancamento->id, $lancamento->versao);
    }

    /**
     * O Desfazer dos avisos passa pela GravarLancamento, como o de qualquer lançamento. Se for
     * um saldo e já houver outro informado depois numa das aplicações dele, recusa: a diferença
     * foi calculada com o saldo como estava.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function conferirDesfazer(Lancamento $lancamento): void
    {
        if ($lancamento->tipo !== TipoLancamento::Rendimento->value) {
            return;
        }
        $lancamentos = $this->fetchTable('Financeiro.Lancamentos');
        $contas = $this->fetchTable('Financeiro.LinhasLancamento')->find()
            ->select(['conta_id'])
            ->where(['lancamento_id' => $lancamento->id, 'conta_id IS NOT' => null]);
        $depois = $lancamentos->find()
            ->innerJoinWith('Linhas', fn($linhas) => $linhas->where(['Linhas.conta_id IN' => $contas]))
            ->where([
                'Lancamentos.tipo' => TipoLancamento::Rendimento->value,
                'Lancamentos.id >' => $lancamento->id,
                'Lancamentos.deleted_at IS' => null,
            ]);
        if (!$depois->all()->isEmpty()) {
            throw new LancamentoRecusadoException('Já tem um saldo informado depois deste: não dá mais para desfazer.');
        }
    }

    /**
     * Se este envio já foi gravado (toque duplo no Salvar): o saldo digitado já é o de agora.
     */
    public function jaSalvo(string $chaveEnvio): bool
    {
        return $this->fetchTable('Financeiro.Lancamentos')->exists(['chave_envio' => strtolower($chaveEnvio)]);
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
