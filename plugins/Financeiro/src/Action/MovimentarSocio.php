<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Formatador;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\SaldosDasContas;

/**
 * Retirada e aporte do sócio (HU-33 F3; Arquitetura, "Entre a VR e o Pessoal"): uma operação,
 * um lançamento em cada perfil, com a mesma chave_envio, gravados juntos.
 *
 * | Operação | Na empresa                    | No pessoal                                   |
 * | Retirada | conta −, conta Sócio +        | banco +, categoria de entrada da retirada −  |
 * | Aporte   | conta +, conta Sócio −        | banco −, conta "Colocado na ..." +           |
 *
 * Retirada não é gasto da empresa e aporte não é receita. Editar, excluir ou desfazer um lado
 * muda o outro: o GravarLancamento recusa mexer num lado só.
 *
 * Não conhece nenhum perfil pelo nome: recebe os dois ids, o nome da categoria de entrada da
 * retirada no pessoal e o nome da conta do aporte (criada se faltar).
 */
final class MovimentarSocio
{
    use LocatorAwareTrait;

    public function __construct(
        private readonly GravarLancamento $gravar,
        private readonly int $empresa,
        private readonly int $pessoal,
        private readonly string $categoriaDaRetirada,
        private readonly string $contaDoAporte,
    ) {
    }

    /**
     * @param array{chave_envio: string, valor_centavos: int, data: \Cake\I18n\Date, descricao: string|null, conta_id: int, pessoal_conta_id: int} $dados
     * @return \Financeiro\Model\Entity\Lancamento O lado da empresa.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function retirar(array $dados): Lancamento
    {
        return $this->gravarOsDois(TipoLancamento::RetiradaSocio, $dados, null);
    }

    /**
     * @param array{chave_envio: string, valor_centavos: int, data: \Cake\I18n\Date, descricao: string|null, conta_id: int, pessoal_conta_id: int} $dados
     * @return \Financeiro\Model\Entity\Lancamento O lado da empresa.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function aportar(array $dados): Lancamento
    {
        return $this->gravarOsDois(TipoLancamento::AporteSocio, $dados, null);
    }

    /**
     * Troca valor, data, descrição e contas dos dois lados. `$id` é de qualquer um deles.
     *
     * @param array{valor_centavos: int, data: \Cake\I18n\Date, descricao: string|null, conta_id: int, pessoal_conta_id: int} $dados
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function editar(int $id, array $dados): Lancamento
    {
        $par = $this->par($id);
        $dados['chave_envio'] = (string)$par['empresa']->chave_envio;

        return $this->gravarOsDois(TipoLancamento::from($par['empresa']->tipo), $dados, $par);
    }

    /**
     * Corrige só o valor, nos dois lados: as contas, a data e a descrição ficam.
     *
     * @param int $versao A versão que a tela mostrou, do lado do perfil aberto.
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function editarValor(int $id, int $versao, int $valor): Lancamento
    {
        $par = $this->par($id);
        $daqui = $par[$par['empresa']->id === $id ? 'empresa' : 'pessoal'];
        if ($daqui->versao !== $versao) {
            throw new LancamentoDesatualizadoException('Esta movimentação mudou em outro aparelho. Confira e salve de novo.');
        }
        // A linha do dinheiro: a retirada sai da empresa e entra no pessoal; o aporte, ao contrário.
        $sinal = $par['empresa']->tipo === TipoLancamento::RetiradaSocio->value ? -1 : 1;
        $conta = function (Lancamento $lado, int $sinal): int {
            foreach ($lado->linhas as $linha) {
                if ($linha->conta_id !== null && $linha->valor_centavos * $sinal > 0) {
                    return $linha->conta_id;
                }
            }
            throw new LancamentoRecusadoException('Retirada ou aporte sem a conta do dinheiro.');
        };

        return $this->editar($id, [
            'valor_centavos' => $valor,
            'data' => $par['empresa']->data,
            'descricao' => $par['empresa']->descricao,
            'conta_id' => $conta($par['empresa'], $sinal),
            'pessoal_conta_id' => $conta($par['pessoal'], -$sinal),
        ]);
    }

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function excluir(int $id): void
    {
        $this->nosDois($id, false, fn(Lancamento $lancamento) => $this->gravar->excluir($lancamento->id, $lancamento->versao));
    }

    /**
     * Desfaz a exclusão dos dois lados.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function restaurar(int $id): void
    {
        $this->nosDois($id, true, fn(Lancamento $lancamento) => $this->gravar->restaurar($lancamento->id, $lancamento->versao));
    }

    /**
     * As contas do perfil Pessoal que recebem a retirada ou pagam o aporte, com o saldo: o campo
     * "Entra no Pessoal" da tela da empresa.
     *
     * @return array<int, string>
     */
    public function contasDoPessoal(): array
    {
        return $this->noPerfil($this->pessoal, function (): array {
            $opcoes = [];
            foreach ((new SaldosDasContas())->resumo()['contas'] as $item) {
                $opcoes[(int)$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
            }

            return $opcoes;
        });
    }

    /**
     * Os dois tipos que esta Action grava.
     */
    public static function doSocio(string $tipo): bool
    {
        return in_array($tipo, [TipoLancamento::RetiradaSocio->value, TipoLancamento::AporteSocio->value], true);
    }

    /**
     * @param array<string, mixed> $dados
     * @param array{empresa: \Financeiro\Model\Entity\Lancamento, pessoal: \Financeiro\Model\Entity\Lancamento}|null $par Na edição.
     */
    private function gravarOsDois(TipoLancamento $tipo, array $dados, ?array $par): Lancamento
    {
        $valor = (int)$dados['valor_centavos'];
        if ($valor <= 0) {
            throw new LancamentoRecusadoException('Informe um valor maior que zero.');
        }
        $retirada = $tipo === TipoLancamento::RetiradaSocio;
        $sinal = $retirada ? -1 : 1;

        return $this->naTransacao(function () use ($tipo, $dados, $par, $valor, $retirada, $sinal): Lancamento {
            $empresa = $this->noPerfil($this->empresa, function () use ($dados, $par, $valor, $retirada, $sinal, $tipo): Lancamento {
                $conta = $this->contaComSaldo($dados['conta_id'], 'Escolha a conta da empresa.');
                $socio = $this->contaDoTipo(TipoConta::Socio, 'Sócio');
                if ($retirada) {
                    $this->conferirDisponivel($conta, $valor, $par['empresa'] ?? null);
                }

                return $this->gravarLado($tipo, $dados, $par['empresa'] ?? null, [
                    ['conta_id' => $conta, 'valor_centavos' => $sinal * $valor],
                    ['conta_id' => $socio, 'valor_centavos' => -$sinal * $valor],
                ]);
            });
            $this->noPerfil($this->pessoal, function () use ($dados, $par, $valor, $retirada, $sinal, $tipo): void {
                $conta = $this->contaComSaldo($dados['pessoal_conta_id'], 'Escolha a conta do perfil Pessoal.');
                if ($retirada) {
                    $outra = ['categoria_id' => $this->categoria(), 'competencia' => $dados['data']->firstOfMonth()->format('Y-m-d')];
                } else {
                    $outra = ['conta_id' => $this->contaDoTipo(TipoConta::Socio, $this->contaDoAporte)];
                }
                $this->gravarLado($tipo, $dados, $par['pessoal'] ?? null, [
                    ['conta_id' => $conta, 'valor_centavos' => -$sinal * $valor],
                    ['valor_centavos' => $sinal * $valor] + $outra,
                ]);
            });

            return $empresa;
        });
    }

    /**
     * @param list<array<string, mixed>> $linhas
     */
    private function gravarLado(TipoLancamento $tipo, array $dados, ?Lancamento $existente, array $linhas): Lancamento
    {
        $lancamento = [
            'tipo' => $tipo->value,
            'data' => $dados['data'],
            'descricao' => $dados['descricao'],
            'valor_total_centavos' => (int)$dados['valor_centavos'],
            'linhas' => $linhas,
        ];

        return GravarLancamento::peloSocio(fn(): Lancamento => $existente === null
            ? $this->gravar->criar($lancamento + ['chave_envio' => $dados['chave_envio']])
            : $this->gravar->editar($existente->id, $existente->versao, $lancamento));
    }

    /**
     * Os dois lados de uma operação, achados pelo id de um e pela chave no outro perfil.
     *
     * @return array{empresa: \Financeiro\Model\Entity\Lancamento, pessoal: \Financeiro\Model\Entity\Lancamento}
     */
    private function par(int $id, bool $excluidos = false): array
    {
        $aqui = PerfilAberto::id();
        $outro = $aqui === $this->empresa ? $this->pessoal : $this->empresa;
        $lancamento = $this->buscar(['Lancamentos.id' => $id], $excluidos);
        if ($lancamento === null || !self::doSocio($lancamento->tipo) || ($aqui !== $this->empresa && $aqui !== $this->pessoal)) {
            throw new LancamentoRecusadoException('Retirada ou aporte não encontrado.');
        }
        $gemeo = $this->noPerfil($outro, fn(): ?Lancamento => $this->buscar([
            'Lancamentos.chave_envio' => $lancamento->chave_envio,
            'Lancamentos.tipo' => $lancamento->tipo,
        ], $excluidos));
        if ($gemeo === null) {
            throw new LancamentoRecusadoException('O outro lado desta operação não foi encontrado.');
        }

        return $aqui === $this->empresa
            ? ['empresa' => $lancamento, 'pessoal' => $gemeo]
            : ['empresa' => $gemeo, 'pessoal' => $lancamento];
    }

    /**
     * @param callable(\Financeiro\Model\Entity\Lancamento): mixed $operacao
     */
    private function nosDois(int $id, bool $excluidos, callable $operacao): void
    {
        $this->naTransacao(function () use ($id, $excluidos, $operacao): bool {
            $par = $this->par($id, $excluidos);
            foreach ([$this->empresa => $par['empresa'], $this->pessoal => $par['pessoal']] as $perfil => $lancamento) {
                $this->noPerfil($perfil, fn() => GravarLancamento::peloSocio(fn() => $operacao($lancamento)));
            }

            return true;
        });
    }

    /**
     * @param array<string, mixed> $condicoes
     */
    private function buscar(array $condicoes, bool $excluidos): ?Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento|null */
        return $this->fetchTable('Financeiro.Lancamentos')->find()
            ->contain(['Linhas'])
            ->where($condicoes + ['Lancamentos.deleted_at IS' . ($excluidos ? ' NOT' : '') => null])
            ->first();
    }

    /**
     * Roda com outro perfil aberto e volta ao de antes, mesmo com erro.
     *
     * @template T
     * @param callable(): T $operacao
     * @return T
     */
    private function noPerfil(int $perfil, callable $operacao): mixed
    {
        $antes = PerfilAberto::definido() ? PerfilAberto::id() : null;
        PerfilAberto::definir($perfil);
        try {
            return $operacao();
        } finally {
            $antes === null ? PerfilAberto::limpar() : PerfilAberto::definir($antes);
        }
    }

    /**
     * @template T
     * @param callable(): T $operacao
     * @return T
     */
    private function naTransacao(callable $operacao): mixed
    {
        return $this->fetchTable('Financeiro.Lancamentos')->getConnection()->transactional($operacao);
    }

    private function contaComSaldo(mixed $id, string $mensagem): int
    {
        $contas = $this->fetchTable('Financeiro.Contas');
        $conta = is_int($id) ? $contas->find()->where([
            'Contas.id' => $id,
            'Contas.tipo IN' => array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo()),
            'Contas.arquivada_em IS' => null,
        ])->first() : null;
        if ($conta === null) {
            throw new LancamentoRecusadoException($mensagem);
        }

        return (int)$conta->get('id');
    }

    /**
     * A conta do tipo no perfil aberto (a primeira ativa), criada com o nome se faltar.
     */
    private function contaDoTipo(TipoConta $tipo, string $nome): int
    {
        $contas = $this->fetchTable('Financeiro.Contas');
        $condicoes = ['Contas.tipo' => $tipo->value, 'Contas.arquivada_em IS' => null];
        if ($tipo === TipoConta::Socio && $nome === $this->contaDoAporte) {
            $condicoes['Contas.nome'] = $nome;
        }
        $conta = $contas->find()->where($condicoes)->orderBy(['Contas.id' => 'ASC'])->first();
        if ($conta !== null) {
            return (int)$conta->get('id');
        }
        $nova = $contas->newEntity(['tipo' => $tipo->value, 'nome' => $nome], ['accessibleFields' => ['tipo' => true], 'validate' => 'socio']);
        $contas->saveOrFail($nova);

        return (int)$nova->get('id');
    }

    private function categoria(): int
    {
        $categorias = $this->fetchTable('Financeiro.Categorias');
        $categoria = $categorias->find()->where([
            'Categorias.nome' => $this->categoriaDaRetirada,
            'Categorias.grupo' => 'entrada',
            'Categorias.arquivada_em IS' => null,
        ])->first();
        if ($categoria === null) {
            throw new LancamentoRecusadoException(sprintf('Falta a categoria de entrada "%s" no perfil Pessoal.', $this->categoriaDaRetirada));
        }

        return (int)$categoria->get('id');
    }

    /**
     * Na retirada, não sai da empresa mais do que a conta tem. Na edição, o valor de antes volta
     * ao disponível. (O aporte sai do pessoal como um gasto: sem essa trava.)
     */
    private function conferirDisponivel(int $conta, int $valor, ?Lancamento $existente): void
    {
        $disponivel = (new SaldosDasContas())->disponivel($conta, null);
        // Na edição, o valor de antes volta ao disponível só se continuar na mesma conta.
        $mesmaConta = $existente !== null && in_array($conta, array_map(fn($linha): ?int => $linha->conta_id, (array)$existente->linhas), true);
        if ($mesmaConta) {
            $disponivel += (int)$existente->valor_total_centavos;
        }
        if ($valor > $disponivel) {
            throw new LancamentoRecusadoException(sprintf('Maior que o disponível: %s nesta conta.', Formatador::formatarMoeda(max(0, $disponivel))));
        }
    }
}
