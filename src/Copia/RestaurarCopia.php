<?php
declare(strict_types=1);

namespace App\Copia;

use Cake\I18n\DateTime;

/**
 * Restaura uma cópia de segurança (HT-08): troca tudo o que está no banco, nos dois perfis, pelo
 * que está na cópia. Antes, guarda uma cópia do que estava no ar. Tudo ou nada.
 *
 * É a única gravação do sistema por fora das Actions e do perfil aberto: as linhas voltam
 * exatamente como foram copiadas, com os mesmos números.
 */
class RestaurarCopia
{
    /**
     * O que a comparação conta, na ordem da tela.
     */
    private const REGISTROS = [
        'lancamentos' => 'Lançamentos',
        'contas' => 'Contas',
        'cartoes' => 'Cartões',
        'recorrencias' => 'Contas fixas e assinaturas',
        'contas_a_pagar' => 'Contas avulsas',
        'investimentos' => 'Investimentos',
        'reservas' => 'Reservas',
        'orcamentos' => 'Limites do orçamento',
        'categorias' => 'Categorias',
    ];

    /**
     * O que é da entrada de quem está usando: uma cópia antiga não troca a conta que entra.
     */
    private const DA_ENTRADA = ['email', 'google_id', 'versao_sessao'];

    private const LINHAS_POR_VEZ = 200;

    /**
     * @param \App\Copia\CopiaDeSeguranca $copia
     */
    public function __construct(private readonly CopiaDeSeguranca $copia = new CopiaDeSeguranca())
    {
    }

    /**
     * O que muda, sem mudar nada: quantos registros e o saldo de cada conta, agora e na cópia.
     *
     * @param array{criada_em: string, migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>} $dados
     * @return array{criada_em: \Cake\I18n\DateTime, registros: list<array{nome: string, agora: int, copia: int}>, saldos: list<array{nome: string, perfil: string, agora: int|null, copia: int|null}>}
     * @throws \App\Copia\CopiaInvalida Quando a cópia não serve neste sistema.
     */
    public function comparar(array $dados): array
    {
        $this->conferir($dados);
        $atual = $this->copia->fotografar(DateTime::now())['tabelas'];
        $registros = [];
        foreach (self::REGISTROS as $tabela => $nome) {
            $registros[] = ['nome' => $nome, 'agora' => $this->contar($atual[$tabela]), 'copia' => $this->contar($dados['tabelas'][$tabela])];
        }
        $agora = $this->saldos($atual);
        $naCopia = $this->saldos($dados['tabelas']);
        $saldos = [];
        foreach ($naCopia + $agora as $id => $conta) {
            $saldos[] = [
                'nome' => $conta['nome'],
                'perfil' => $conta['perfil'],
                'agora' => $agora[$id]['saldo'] ?? null,
                'copia' => $naCopia[$id]['saldo'] ?? null,
            ];
        }

        return ['criada_em' => new DateTime($dados['criada_em'], 'America/Sao_Paulo'), 'registros' => $registros, 'saldos' => $saldos];
    }

    /**
     * Troca o banco pela cópia.
     *
     * @param array{criada_em: string, migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>} $dados
     * @throws \App\Copia\CopiaInvalida Quando a cópia não serve ou a de antes não pôde ser guardada.
     */
    public function aplicar(array $dados, DateTime $agora): void
    {
        $this->conferir($dados);
        $conexao = $this->copia->conexao();
        $usuarios = $conexao->execute('SELECT * FROM users')->fetchAll('assoc');
        if ($usuarios !== []) {
            $this->copia->gerar($agora, 'antes');
        }
        $dados['tabelas']['users'] = $this->manterAEntrada($dados['tabelas']['users'], $usuarios);

        // As linhas voltam em ordem alfabética das tabelas, não na das chaves estrangeiras. A
        // cópia saiu de um banco conferido por elas e o arquivo não pode ter sido mexido.
        $conexao->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $conexao->transactional(function () use ($dados): void {
                foreach ($dados['tabelas'] as $tabela => $conteudo) {
                    $this->trocar($tabela, $conteudo);
                }
            });
        } finally {
            $conexao->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @param array{migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>} $dados
     * @throws \App\Copia\CopiaInvalida
     */
    private function conferir(array $dados): void
    {
        if ($dados['migracoes'] !== $this->copia->migracoes() || array_keys($dados['tabelas']) !== $this->copia->nomesDasTabelas()) {
            throw new CopiaInvalida(
                'Esta cópia é de outra versão do sistema. Instale a versão da época, restaure e só então atualize.',
            );
        }
        if ($dados['tabelas']['users']['linhas'] === []) {
            throw new CopiaInvalida('Esta cópia está vazia: não tem nenhuma conta de usuário.');
        }
    }

    /**
     * @param array{colunas: list<string>, linhas: list<list<mixed>>} $conteudo
     */
    private function trocar(string $tabela, array $conteudo): void
    {
        $conexao = $this->copia->conexao();
        $citar = $conexao->getDriver()->quoteIdentifier(...);
        $conexao->execute('DELETE FROM ' . $citar($tabela));
        if ($conteudo['linhas'] === []) {
            return;
        }
        $inicio = 'INSERT INTO ' . $citar($tabela) . ' (' . implode(', ', array_map($citar, $conteudo['colunas'])) . ') VALUES ';
        $linha = '(' . implode(', ', array_fill(0, count($conteudo['colunas']), '?')) . ')';
        foreach (array_chunk($conteudo['linhas'], self::LINHAS_POR_VEZ) as $parte) {
            $conexao->execute($inicio . implode(', ', array_fill(0, count($parte), $linha)), array_merge(...$parte));
        }
    }

    /**
     * Quem já existe continua com o e-mail, a conta Google e a versão da sessão de agora.
     *
     * @param array{colunas: list<string>, linhas: list<list<mixed>>} $daCopia
     * @param list<array<string, mixed>> $atuais
     * @return array{colunas: list<string>, linhas: list<list<mixed>>}
     */
    private function manterAEntrada(array $daCopia, array $atuais): array
    {
        $atuais = array_column($atuais, null, 'id');
        foreach ($daCopia['linhas'] as $indice => $valores) {
            $linha = array_combine($daCopia['colunas'], $valores);
            $atual = $atuais[$linha['id']] ?? null;
            if ($atual !== null) {
                $linha = array_replace($linha, array_intersect_key($atual, array_flip(self::DA_ENTRADA)));
            }
            $daCopia['linhas'][$indice] = array_values($linha);
        }

        return $daCopia;
    }

    /**
     * @param array{colunas: list<string>, linhas: list<list<mixed>>} $tabela
     * @return int Sem os excluídos.
     */
    private function contar(array $tabela): int
    {
        return count(array_filter($this->linhas($tabela), fn(array $linha): bool => ($linha['deleted_at'] ?? null) === null));
    }

    /**
     * O saldo de cada banco e da carteira: a soma das linhas dos lançamentos não excluídos.
     *
     * @param array<string, array{colunas: list<string>, linhas: list<list<mixed>>}> $tabelas
     * @return array<int, array{nome: string, perfil: string, saldo: int}> Pelo id da conta.
     */
    private function saldos(array $tabelas): array
    {
        $perfis = array_column($this->linhas($tabelas['perfis']), 'codigo', 'id');
        $contas = [];
        foreach ($this->linhas($tabelas['contas']) as $conta) {
            if (in_array($conta['tipo'], ['banco', 'carteira'], true) && $conta['arquivada_em'] === null) {
                $contas[(int)$conta['id']] = ['nome' => (string)$conta['nome'], 'perfil' => (string)$perfis[$conta['perfil_id']], 'saldo' => 0];
            }
        }
        $valem = array_flip(array_column(
            array_filter($this->linhas($tabelas['lancamentos']), fn(array $linha): bool => $linha['deleted_at'] === null),
            'id',
        ));
        foreach ($this->linhas($tabelas['linhas_lancamento']) as $linha) {
            if (isset($contas[(int)$linha['conta_id']], $valem[$linha['lancamento_id']])) {
                $contas[(int)$linha['conta_id']]['saldo'] += (int)$linha['valor_centavos'];
            }
        }

        return $contas;
    }

    /**
     * @param array{colunas: list<string>, linhas: list<list<mixed>>} $tabela
     * @return list<array<string, mixed>>
     */
    private function linhas(array $tabela): array
    {
        return array_map(fn(array $linha): array => array_combine($tabela['colunas'], $linha), $tabela['linhas']);
    }
}
