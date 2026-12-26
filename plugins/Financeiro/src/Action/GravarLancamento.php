<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Datas;
use App\Apoio\Dinheiro;
use Cake\Database\Exception\QueryException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use LogicException;
use OverflowException;
use PDOException;

/**
 * A única porta que grava dinheiro (HT-07): cria, edita e exclui um lançamento com as
 * linhas, tudo ou nada, no perfil aberto. As linhas de um lançamento somam zero.
 *
 * As Tables Lancamentos e LinhasLancamento recusam gravar ou apagar com a porta fechada;
 * ela só abre durante a transação de uma operação desta classe.
 *
 * Dados de um lançamento:
 * - `chave_envio` (só ao criar): o identificador do formulário, um UUID;
 * - `tipo` (TipoLancamento), `data` (Y-m-d), `descricao`, `parcelas` e `valor_total_centavos`;
 * - `linhas`: cada uma com `conta_id` ou `categoria_id`, `valor_centavos` (inteiro, nunca zero)
 *   e, na categoria, `competencia` (Y-m-01). Opcionais: `fatura_id`, `parcela` e
 *   `guardado_em_conta_id`.
 * - `da_abertura` (opcional): a compra parcelada feita antes de 2027 que a Abertura informa
 *   (HU-32). Só ela pode ter data antes de 01/01/2027 sem ser do tipo abertura, e só com as
 *   parcelas que faltam, a partir de janeiro/2027. Editar uma compra dessas mantém a data.
 */
final class GravarLancamento
{
    use LocatorAwareTrait;

    /**
     * Primeiro dia do sistema. Antes dele, só a Abertura lança (a posição de 31/12/2026).
     */
    public const INICIO = '2027-01-01';

    /**
     * O dia da posição da Abertura (HU-14). Ela pode ser feita antes dele chegar.
     */
    public const ABERTURA = '2026-12-31';

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private const CAMPOS_DA_LINHA_OPCIONAIS = ['fatura_id', 'parcela', 'guardado_em_conta_id'];

    /**
     * Índice que barra a mesma chave_envio duas vezes no perfil, e o código do erro no MariaDB.
     */
    private const INDICE_DA_CHAVE = 'lancamentos_perfil_id_chave_envio_unico';

    private const CHAVE_DUPLICADA = 1062;

    private static int $operacoesAbertas = 0;

    /**
     * Retirada e aporte do sócio (HU-33 F3) só mudam pela MovimentarSocio, que muda os dois lados.
     */
    private static int $peloSocio = 0;

    /**
     * O lançamento que um substituir() em andamento troca: o criar() de dentro dele edita este.
     */
    private ?Lancamento $substituindo = null;

    private readonly DateTime $agora;

    /**
     * @param \Cake\I18n\Date $hoje O dia de hoje no fuso America/Sao_Paulo.
     * @param int|null $usuarioId Quem grava, para o histórico. Vazio se for o sistema.
     * @param \Cake\I18n\DateTime|null $agora A hora da exclusão. Vazio: a hora atual.
     */
    public function __construct(
        private readonly Date $hoje,
        private readonly ?int $usuarioId = null,
        ?DateTime $agora = null,
    ) {
        $this->agora = $agora ?? DateTime::now();
    }

    /**
     * Quem grava, para o histórico de quem usa esta porta (ex.: a trava da Abertura).
     */
    public function usuarioId(): ?int
    {
        return $this->usuarioId;
    }

    /**
     * Se há uma operação desta Action em andamento (as Tables conferem antes de gravar).
     */
    public static function portaAberta(): bool
    {
        return self::$operacoesAbertas > 0;
    }

    /**
     * Se este envio já foi gravado no perfil. Quem barra a repetição é o índice, no criar(); isto
     * serve às telas em que o segundo toque pararia antes, numa conferência que o primeiro mudou.
     */
    public function jaGravado(string $chaveEnvio): bool
    {
        return $this->fetchTable('Financeiro.Lancamentos')->exists(['chave_envio' => strtolower($chaveEnvio)]);
    }

    /**
     * Grava um lançamento novo com o que veio do formulário e as linhas já montadas.
     *
     * @param array<string, mixed> $dados chave_envio, data, descricao e valor_centavos.
     * @param array<int, array<string, mixed>> $linhas
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function criarCom(TipoLancamento $tipo, array $dados, array $linhas): Lancamento
    {
        return $this->criar([
            'chave_envio' => $dados['chave_envio'],
            'tipo' => $tipo->value,
            'data' => $dados['data'],
            'descricao' => $dados['descricao'],
            'valor_total_centavos' => $dados['valor_centavos'],
            'linhas' => $linhas,
        ]);
    }

    /**
     * Grava um lançamento novo com as linhas.
     *
     * @param array<string, mixed> $dados
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\EnvioRepetidoException
     */
    public function criar(array $dados): Lancamento
    {
        // Retirada e aporte do sócio nascem só pela MovimentarSocio, com os dois lados juntos.
        if (MovimentarSocio::doSocio((string)($dados['tipo'] ?? '')) && self::$peloSocio === 0) {
            $this->recusar('Retirada e aporte do sócio se lançam pela tela da empresa, que grava os dois perfis.');
        }
        if ($this->substituindo !== null) {
            return $this->trocarOSubstituido($dados);
        }
        $limpos = $this->conferir($dados, true, ($dados['da_abertura'] ?? false) === true);

        return $this->naPorta(function () use ($limpos): Lancamento {
            $tabela = $this->fetchTable('Financeiro.Lancamentos');
            $lancamento = $tabela->newEmptyEntity();
            $lancamento->patch($limpos['lancamento'], ['guard' => false]);
            // Quem decide o envio repetido é o índice único: vale também para dois toques
            // ao mesmo tempo, que uma consulta antes deixaria passar.
            try {
                $tabela->saveOrFail($lancamento);
            } catch (QueryException $erro) {
                if ($this->chaveRepetida($erro)) {
                    throw new EnvioRepetidoException('Este lançamento já foi gravado.', 0, $erro);
                }
                throw $erro;
            }
            $this->gravarLinhas($lancamento->id, $limpos['linhas']);
            $this->registrar('criou', $lancamento->id, null, $this->retrato($lancamento->id));

            return $this->carregar($lancamento->id);
        });
    }

    /**
     * Troca os dados e as linhas de um lançamento, se ninguém salvou depois da versão lida.
     *
     * @param array<string, mixed> $dados
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function editar(int $id, int $versao, array $dados): Lancamento
    {
        $atual = $this->fetchTable('Financeiro.Lancamentos')->find()->where(['Lancamentos.id' => $id])->first();
        $this->conferirTrava($atual);
        $limpos = $this->conferir($dados, false, $atual !== null && self::compraAntiga($atual->tipo, $atual->data));

        return $this->naPorta(fn(): Lancamento => $this->aplicar($this->travar($id, $versao), $limpos, 'editou'));
    }

    /**
     * Edita um lançamento remontando-o pela Action que o criou (HU-36): dentro da transação, o
     * lançamento sai dos cálculos, a operação confere tudo como se ele não existisse (saldo,
     * disponível, aplicação) e o criar() que ela chama troca os dados e as linhas dele, com o
     * histórico de edição. Qualquer recusa, também depois do criar(), desfaz tudo.
     *
     * @param callable(): mixed $operacao Chama criar() uma vez.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function substituir(int $id, int $versao, callable $operacao): Lancamento
    {
        if ($this->substituindo !== null) {
            throw new LogicException('Um substituir() de cada vez.');
        }

        return $this->naPorta(function () use ($id, $versao, $operacao): Lancamento {
            $lancamento = $this->travar($id, $versao);
            $tabela = $this->fetchTable('Financeiro.Lancamentos');
            $lancamento->set('deleted_at', $this->agora);
            $tabela->saveOrFail($lancamento);
            $this->substituindo = $lancamento;
            try {
                $operacao();
            } finally {
                $trocou = $this->substituindo === null;
                $this->substituindo = null;
            }
            if (!$trocou) {
                throw new LogicException('A operação do substituir() não gravou.');
            }

            return $this->carregar($id);
        });
    }

    /**
     * O criar() de dentro do substituir(): o lançamento volta aos cálculos com os dados novos.
     *
     * @param array<string, mixed> $dados
     */
    private function trocarOSubstituido(array $dados): Lancamento
    {
        $lancamento = $this->substituindo;
        $this->substituindo = null;
        $limpos = $this->conferir($dados, false, self::compraAntiga($lancamento->tipo, $lancamento->data));
        $lancamento->set('deleted_at', null);
        $this->fetchTable('Financeiro.Lancamentos')->saveOrFail($lancamento);

        return $this->aplicar($lancamento, $limpos, 'editou');
    }

    /**
     * Desfaz a última edição (HU-12): volta aos dados e às linhas de antes dela. Só vale se
     * ninguém salvou depois.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function desfazerEdicao(int $id, int $versao): Lancamento
    {
        $this->conferirTrava($this->fetchTable('Financeiro.Lancamentos')->find()->where(['Lancamentos.id' => $id])->first());
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $edicao = $historico->find()
            ->where([
                $historico->aliasField('entidade') => 'lancamentos',
                $historico->aliasField('entidade_id') => $id,
                $historico->aliasField('acao') => 'editou',
            ])
            ->orderBy([$historico->aliasField('id') => 'DESC'])
            ->first();
        $antes = $edicao?->get('antes');
        if (!is_array($antes)) {
            $this->recusar('Não há alteração para desfazer.');
        }
        $limpos = $this->conferir([
            'tipo' => $antes['tipo'],
            'data' => $antes['data'],
            'descricao' => $antes['descricao'],
            'parcelas' => $antes['parcelas'],
            'valor_total_centavos' => $antes['valor_total_centavos'],
            'linhas' => $antes['linhas'],
        ], false, self::compraAntiga((string)$antes['tipo'], $this->data($antes['data'])));

        return $this->naPorta(function () use ($id, $versao, $edicao, $limpos): Lancamento {
            $lancamento = $this->travar($id, $versao);
            if (($edicao->get('depois')['versao'] ?? null) !== $versao) {
                $this->recusar('Só dá para desfazer a última alteração.');
            }

            return $this->aplicar($lancamento, $limpos, 'desfez');
        });
    }

    /**
     * Desfaz a exclusão (HU-12): o lançamento volta aos cálculos.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function restaurar(int $id, int $versao): Lancamento
    {
        return $this->naPorta(function () use ($id, $versao): Lancamento {
            $lancamento = $this->travar($id, $versao, true);
            $antes = $this->retrato($id);
            $lancamento->patch(['deleted_at' => null, 'versao' => $versao + 1], ['guard' => false]);
            $this->fetchTable('Financeiro.Lancamentos')->saveOrFail($lancamento);
            $this->registrar('desfez', $id, $antes, $this->retrato($id));

            return $this->carregar($id);
        });
    }

    /**
     * Troca os dados e as linhas de um lançamento já travado e registra no histórico.
     *
     * @param array{lancamento: array<string, mixed>, linhas: array<int, array<string, mixed>>} $limpos
     */
    private function aplicar(Lancamento $lancamento, array $limpos, string $acao): Lancamento
    {
        $id = $lancamento->id;
        $versao = $lancamento->versao;
        $antes = $this->retrato($id);
        $linhas = $this->fetchTable('Financeiro.LinhasLancamento');
        foreach ($linhas->find()->where([$linhas->aliasField('lancamento_id') => $id])->all() as $linha) {
            $linhas->deleteOrFail($linha);
        }
        $lancamento->patch($limpos['lancamento'], ['guard' => false]);
        $lancamento->set('versao', $versao + 1);
        $this->fetchTable('Financeiro.Lancamentos')->saveOrFail($lancamento);
        $this->gravarLinhas($id, $limpos['linhas']);
        $this->registrar($acao, $id, $antes, $this->retrato($id));

        return $this->carregar($id);
    }

    /**
     * Exclui o lançamento de forma reversível: sai dos cálculos, e as linhas ficam guardadas.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function excluir(int $id, int $versao): Lancamento
    {
        return $this->naPorta(function () use ($id, $versao): Lancamento {
            $lancamento = $this->travar($id, $versao);
            $antes = $this->retrato($id);
            $lancamento->patch(['deleted_at' => $this->agora, 'versao' => $versao + 1], ['guard' => false]);
            $this->fetchTable('Financeiro.Lancamentos')->saveOrFail($lancamento);
            $this->registrar('excluiu', $id, $antes, $this->retrato($id));

            return $this->carregar($id);
        });
    }

    /**
     * Se o erro do banco é a chave_envio repetida no perfil.
     */
    private function chaveRepetida(QueryException $erro): bool
    {
        $doBanco = $erro->getPrevious();

        return $doBanco instanceof PDOException
            && (int)($doBanco->errorInfo[1] ?? 0) === self::CHAVE_DUPLICADA
            && str_contains($doBanco->getMessage(), self::INDICE_DA_CHAVE);
    }

    /**
     * Roda a operação numa transação, com a porta aberta só durante ela.
     *
     * @param callable(): \Financeiro\Model\Entity\Lancamento $operacao
     */
    private function naPorta(callable $operacao): Lancamento
    {
        self::$operacoesAbertas++;
        try {
            /** @var \Financeiro\Model\Entity\Lancamento */
            return $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional($operacao);
        } finally {
            self::$operacoesAbertas--;
        }
    }

    /**
     * Lê o lançamento do perfil aberto travando a linha até o fim da transação, e confere
     * que não foi excluído (ao restaurar, que foi) e que a versão é a lida pelo formulário.
     */
    private function travar(int $id, int $versao, bool $excluido = false): Lancamento
    {
        $tabela = $this->fetchTable('Financeiro.Lancamentos');
        /** @var \Financeiro\Model\Entity\Lancamento|null $lancamento */
        $lancamento = $tabela->find()
            ->where([$tabela->aliasField('id') => $id])
            ->epilog('FOR UPDATE')
            ->first();
        if ($lancamento === null || ($lancamento->deleted_at !== null) !== $excluido) {
            throw new LancamentoRecusadoException($excluido ? 'Este lançamento não está excluído.' : 'Lançamento não encontrado.');
        }
        $this->conferirTrava($lancamento);
        if ($lancamento->versao !== $versao) {
            throw new LancamentoDesatualizadoException(
                'Este lançamento foi alterado em outro aparelho. Atualize a página para ver a versão atual.',
            );
        }

        return $lancamento;
    }

    /**
     * @param array<int, array<string, mixed>> $linhas
     */
    private function gravarLinhas(int $lancamentoId, array $linhas): void
    {
        $tabela = $this->fetchTable('Financeiro.LinhasLancamento');
        foreach ($linhas as $dados) {
            $linha = $tabela->newEmptyEntity();
            $linha->patch(['lancamento_id' => $lancamentoId] + $dados, ['guard' => false]);
            $tabela->saveOrFail($linha);
        }
    }

    /**
     * O lançamento do perfil aberto, com as linhas.
     */
    private function carregar(int $id): Lancamento
    {
        return $this->fetchTable('Financeiro.Lancamentos')->get($id, contain: ['Linhas']);
    }

    /**
     * Como o lançamento está no banco, com as linhas, para o histórico.
     *
     * @return array<string, mixed>
     */
    private function retrato(int $id): array
    {
        $lancamento = $this->carregar($id);
        $linhas = [];
        foreach ($lancamento->linhas as $linha) {
            $linhas[] = [
                'id' => $linha->id,
                'conta_id' => $linha->conta_id,
                'categoria_id' => $linha->categoria_id,
                'valor_centavos' => $linha->valor_centavos,
                'competencia' => $linha->competencia?->format('Y-m-d'),
                'fatura_id' => $linha->fatura_id,
                'parcela' => $linha->parcela,
                'guardado_em_conta_id' => $linha->guardado_em_conta_id,
            ];
        }

        return [
            'tipo' => $lancamento->tipo,
            'data' => $lancamento->data->format('Y-m-d'),
            'descricao' => $lancamento->descricao,
            'parcelas' => $lancamento->parcelas,
            'valor_total_centavos' => $lancamento->valor_total_centavos,
            'versao' => $lancamento->versao,
            'deleted_at' => $lancamento->deleted_at?->format('Y-m-d H:i:s'),
            'linhas' => $linhas,
        ];
    }

    /**
     * @param array<string, mixed>|null $antes
     * @param array<string, mixed>|null $depois
     */
    private function registrar(string $acao, int $id, ?array $antes, ?array $depois): void
    {
        $historico = $this->fetchTable('Financeiro.HistoricoAlteracoes');
        $registro = $historico->newEmptyEntity();
        $registro->patch([
            'user_id' => $this->usuarioId,
            'entidade' => 'lancamentos',
            'entidade_id' => $id,
            'acao' => $acao,
            'antes' => $antes,
            'depois' => $depois,
        ], ['guard' => false]);
        $historico->saveOrFail($registro);
    }

    /**
     * Confere os dados e devolve só os campos que serão gravados, já convertidos.
     *
     * @param array<string, mixed> $dados
     * @return array{lancamento: array<string, mixed>, linhas: array<int, array<string, mixed>>}
     */
    private function conferir(array $dados, bool $novo, bool $compraAntiga = false): array
    {
        $lancamento = [];
        if ($novo) {
            $chave = $dados['chave_envio'] ?? null;
            if (!is_string($chave) || !preg_match(self::UUID, $chave)) {
                $this->recusar('Envio sem identificação. Abra o formulário de novo.');
            }
            $lancamento['chave_envio'] = strtolower($chave);
        }

        $tipo = is_string($dados['tipo'] ?? null) ? TipoLancamento::tryFrom($dados['tipo']) : null;
        if ($tipo === null) {
            $this->recusar('Tipo de lançamento desconhecido.');
        }
        $lancamento['tipo'] = $tipo->value;

        $data = $this->data($dados['data'] ?? null);
        if ($data === null) {
            $this->recusar('Data inválida.');
        }
        if ($tipo === TipoLancamento::Abertura && $data->greaterThan(new Date(self::ABERTURA))) {
            $this->recusar('A Abertura vai até 31/12/2026.');
        }
        if ($data->greaterThan($this->hoje) && $tipo !== TipoLancamento::Abertura) {
            $this->recusar('Não é possível lançar com data futura.');
        }
        $antiga = $data->lessThan(new Date(self::INICIO)) && $tipo !== TipoLancamento::Abertura;
        if ($antiga && !($compraAntiga && $tipo === TipoLancamento::CompraCartao)) {
            $this->recusar('Antes de 01/01/2027, só pela Abertura.');
        }
        $lancamento['data'] = $data;

        $total = $dados['valor_total_centavos'] ?? null;
        if (!is_int($total) || $total <= 0) {
            $this->recusar('O valor precisa ser em centavos inteiros, maior que zero.');
        }
        if ($total > Dinheiro::MAXIMO_CENTAVOS) {
            $this->recusar('Valor grande demais.');
        }
        $lancamento['valor_total_centavos'] = $total;

        $descricao = $dados['descricao'] ?? null;
        $descricao = is_string($descricao) ? trim($descricao) : null;
        if ($descricao !== null && mb_strlen($descricao) > 160) {
            $this->recusar('A descrição tem até 160 caracteres.');
        }
        $lancamento['descricao'] = $descricao === '' ? null : $descricao;

        $parcelas = $dados['parcelas'] ?? 1;
        if (!is_int($parcelas) || $parcelas < 1 || $parcelas > 255) {
            $this->recusar('Parcelas inválidas.');
        }
        $lancamento['parcelas'] = $parcelas;

        $linhas = $this->conferirLinhas($dados['linhas'] ?? null);
        foreach ($antiga ? $linhas : [] as $linha) {
            if ($linha['competencia'] !== null && $linha['competencia']->lessThan(new Date(self::INICIO))) {
                $this->recusar('As parcelas que faltam contam a partir de janeiro de 2027.');
            }
        }
        // À vista, o total digitado é o que entrou numa ponta e saiu da outra. As linhas da
        // pessoa com "guardado em" só dizem de quem é o dinheiro e ficam fora (HU-10): o total é
        // o maior entre o que entrou e o que saiu nas outras. No parcelado, a conta entra com
        // as parcelas (HU-15).
        $valores = array_column(
            array_filter($linhas, fn(array $linha): bool => $linha['guardado_em_conta_id'] === null),
            'valor_centavos',
        );
        $entrou = Dinheiro::somar(...array_filter($valores, fn(int $valor): bool => $valor > 0));
        $saiu = -Dinheiro::somar(...array_filter($valores, fn(int $valor): bool => $valor < 0));
        if ($parcelas === 1 && max($entrou, $saiu) !== $total) {
            $this->recusar('O valor total não bate com as linhas.');
        }
        $this->conferirReferencias($linhas);

        return ['lancamento' => $lancamento, 'linhas' => $linhas];
    }

    /**
     * Contas, categorias e faturas das linhas precisam existir no perfil aberto. O banco também
     * recusa (chaves estrangeiras por perfil), mas aqui a recusa sai com mensagem.
     *
     * @param array<int, array<string, mixed>> $linhas
     */
    private function conferirReferencias(array $linhas): void
    {
        $tabelas = [
            'Financeiro.Contas' => ['conta_id', 'guardado_em_conta_id'],
            'Financeiro.Categorias' => ['categoria_id'],
            'Financeiro.Faturas' => ['fatura_id'],
        ];
        foreach ($tabelas as $nome => $campos) {
            $ids = [];
            foreach ($campos as $campo) {
                $ids = array_merge($ids, array_filter(array_column($linhas, $campo), 'is_int'));
            }
            $ids = array_values(array_unique($ids));
            if ($ids === []) {
                continue;
            }
            $tabela = $this->fetchTable($nome);
            if ($tabela->find()->where([$tabela->aliasField('id') . ' IN' => $ids])->count() !== count($ids)) {
                $this->recusar('Conta, categoria ou fatura não encontrada neste perfil.');
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function conferirLinhas(mixed $linhas): array
    {
        if (!is_array($linhas) || count($linhas) < 2) {
            $this->recusar('O lançamento precisa de pelo menos duas linhas.');
        }
        $limpas = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                $this->recusar('Linha inválida.');
            }
            $valor = $linha['valor_centavos'] ?? null;
            if (!is_int($valor) || $valor === 0) {
                $this->recusar('Cada linha precisa de um valor em centavos inteiros, diferente de zero.');
            }
            if (abs($valor) > Dinheiro::MAXIMO_CENTAVOS) {
                $this->recusar('Valor grande demais.');
            }
            $conta = $linha['conta_id'] ?? null;
            $categoria = $linha['categoria_id'] ?? null;
            if (($conta === null) === ($categoria === null) || !is_int($conta ?? $categoria)) {
                $this->recusar('Cada linha é de uma conta ou de uma categoria.');
            }
            $competencia = null;
            if ($categoria !== null) {
                $competencia = $this->data($linha['competencia'] ?? null);
                if ($competencia === null || $competencia->day !== 1) {
                    $this->recusar('A linha da categoria precisa do mês de competência.');
                }
            }
            $limpa = [
                'conta_id' => $conta,
                'categoria_id' => $categoria,
                'valor_centavos' => $valor,
                'competencia' => $competencia,
            ];
            foreach (self::CAMPOS_DA_LINHA_OPCIONAIS as $campo) {
                $opcional = $linha[$campo] ?? null;
                if ($opcional !== null && !is_int($opcional)) {
                    $this->recusar('Linha inválida.');
                }
                $limpa[$campo] = $opcional;
            }
            if ($limpa['parcela'] !== null && ($limpa['parcela'] < 1 || $limpa['parcela'] > 255)) {
                $this->recusar('Parcela inválida.');
            }
            $limpas[] = $limpa;
        }

        try {
            $soma = Dinheiro::somar(...array_column($limpas, 'valor_centavos'));
        } catch (OverflowException) {
            $this->recusar('Valor grande demais.');
        }
        if ($soma !== 0) {
            $this->recusar('As linhas não somam zero.');
        }

        return $limpas;
    }

    /**
     * Uma data no formato Y-m-d (ou já como Date). Vazio se não for uma data válida.
     */
    private function data(mixed $valor): ?Date
    {
        return Datas::deTexto($valor);
    }

    /**
     * Roda uma operação nos lançamentos do sócio (só a MovimentarSocio chama).
     *
     * @template T
     * @param callable(): T $operacao
     * @return T
     */
    public static function peloSocio(callable $operacao): mixed
    {
        self::$peloSocio++;
        try {
            return $operacao();
        } finally {
            self::$peloSocio--;
        }
    }

    /**
     * Compra no cartão feita antes de 2027, que só a Abertura informa (HU-32).
     */
    private static function compraAntiga(string $tipo, ?Date $data): bool
    {
        return $tipo === TipoLancamento::CompraCartao->value && $data !== null && $data->lessThan(new Date(self::INICIO));
    }

    /**
     * Depois de travada (HU-32), a Abertura não muda por tela nenhuma: o saldo de abertura e a
     * compra de antes de 2027 só mudam reabrindo.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function conferirTrava(?Lancamento $lancamento): void
    {
        if ($lancamento === null) {
            return;
        }
        if (MovimentarSocio::doSocio($lancamento->tipo) && self::$peloSocio === 0) {
            $this->recusar('Esta retirada ou aporte também está no outro perfil: mude pela tela da empresa, que muda os dois.');
        }
        $daAbertura = $lancamento->tipo === TipoLancamento::Abertura->value
            || self::compraAntiga($lancamento->tipo, $lancamento->data);
        if (!$daAbertura) {
            return;
        }
        $travada = $this->fetchTable('Financeiro.Perfis')->find()
            ->select(['abertura_concluida_em'])
            ->where(['Perfis.id' => $lancamento->perfil_id])
            ->first()?->get('abertura_concluida_em');
        if ($travada !== null) {
            $this->recusar('A Abertura está travada. Reabra para mudar.');
        }
    }

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function recusar(string $mensagem): never
    {
        throw new LancamentoRecusadoException($mensagem);
    }
}
