<?php
declare(strict_types=1);

namespace Financeiro\Banco;

use Cake\Database\Connection;
use Cake\I18n\DateTime;
use Migrations\BaseSeed;

/**
 * Base dos seeds de perfil: grava, para cada usuário, o perfil, as categorias e as contas
 * iniciais. Não conhece nenhum perfil; cada um diz as próprias listas no seu plugin.
 *
 * Categorias e contas só entram quando o perfil nasce. Assim o seed pode rodar de novo
 * (o `bin/cake usuario criar` roda depois de criar o usuário) sem duplicar nada e sem
 * recriar o que o Victor renomeou, arquivou ou trocou. Categoria padrão nova, depois
 * que houver dados, entra por migration.
 */
abstract class SeedDoPerfil extends BaseSeed
{
    /**
     * Código do perfil em `perfis.codigo` e no endereço.
     */
    abstract protected function codigo(): string;

    /**
     * Até quando vale o livre: `quinto_dia_util` ou `fim_do_mes`.
     */
    abstract protected function livreAte(): string;

    /**
     * Categorias por grupo (`gasto`, `entrada`, `objetivo`), na ordem da lista.
     * Subcategoria fica sem ícone e sem cor: usa os da principal.
     *
     * @return array<string, list<array{nome: string, icone?: string, cor?: string, subcategorias?: list<string>}>>
     */
    abstract protected function categorias(): array;

    /**
     * Contas iniciais, nenhuma no livre.
     *
     * @return list<array{tipo: string, nome: string}>
     */
    abstract protected function contas(): array;

    /**
     * Roda sempre que chamado, e não só na primeira vez: quem evita duplicar é o run().
     */
    public function isIdempotent(): bool
    {
        return true;
    }

    /**
     * Grava o perfil, as categorias e as contas de cada usuário que ainda não tem este
     * perfil. Sem usuário, avisa e não grava nada.
     */
    public function run(): void
    {
        $conexao = $this->conexao();
        $usuarios = $conexao->selectQuery('id', 'users')->orderBy('id')->execute()->fetchAll('assoc');
        if ($usuarios === []) {
            $this->getIo()?->out(
                '<warning>Nenhum usuário no banco. Rode bin/cake usuario criar: ele cria o usuário e os perfis.</warning>',
            );

            return;
        }

        $conexao->transactional(function () use ($usuarios): void {
            foreach ($usuarios as $usuario) {
                $chave = ['user_id' => (int)$usuario['id'], 'codigo' => $this->codigo()];
                if ($this->buscarId('perfis', $chave) !== null) {
                    continue;
                }
                $perfilId = $this->idOuGravar('perfis', $chave, ['livre_ate' => $this->livreAte()]);
                $this->gravarCategorias($perfilId);
                foreach ($this->contas() as $conta) {
                    $this->idOuGravar(
                        'contas',
                        ['perfil_id' => $perfilId, 'nome' => $conta['nome']],
                        ['tipo' => $conta['tipo'], 'entra_no_livre' => 0],
                    );
                }
            }
        });
    }

    /**
     * Principais e subcategorias de cada grupo, com a posição na lista como ordem.
     */
    private function gravarCategorias(int $perfilId): void
    {
        foreach ($this->categorias() as $grupo => $lista) {
            foreach ($lista as $ordem => $categoria) {
                $paiId = $this->idOuGravar(
                    'categorias',
                    ['perfil_id' => $perfilId, 'grupo' => $grupo, 'categoria_pai_id' => null, 'nome' => $categoria['nome']],
                    ['icone' => $categoria['icone'] ?? null, 'cor' => $categoria['cor'] ?? null, 'ordem' => $ordem],
                );
                foreach ($categoria['subcategorias'] ?? [] as $ordemDaSub => $nome) {
                    $this->idOuGravar(
                        'categorias',
                        ['perfil_id' => $perfilId, 'grupo' => $grupo, 'categoria_pai_id' => $paiId, 'nome' => $nome],
                        ['ordem' => $ordemDaSub],
                    );
                }
            }
        }
    }

    /**
     * Devolve o id da linha com essa chave, gravando-a só se ainda não existir.
     * A chave é conferida aqui porque o banco não barra repetição com `categoria_pai_id` vazio.
     *
     * @param array<string, mixed> $chave
     * @param array<string, mixed> $dados
     */
    private function idOuGravar(string $tabela, array $chave, array $dados): int
    {
        $existente = $this->buscarId($tabela, $chave);
        if ($existente !== null) {
            return $existente;
        }

        // Direto no banco, sem o ORM: a hora vai em UTC, o fuso da conexão.
        $agora = DateTime::now('UTC')->format('Y-m-d H:i:s');
        $this->conexao()->insert($tabela, $chave + $dados + ['created_at' => $agora, 'updated_at' => $agora]);

        return (int)$this->buscarId($tabela, $chave);
    }

    /**
     * @param array<string, mixed> $chave
     */
    private function buscarId(string $tabela, array $chave): ?int
    {
        $condicao = [];
        foreach ($chave as $coluna => $valor) {
            $condicao[$coluna . ' IS'] = $valor;
        }
        $linha = $this->conexao()->selectQuery('id', $tabela)->where($condicao)->execute()->fetch('assoc');

        return $linha === false ? null : (int)$linha['id'];
    }

    /**
     * A conexão do comando de seed (a do --connection).
     */
    private function conexao(): Connection
    {
        return $this->getAdapter()->getConnection();
    }
}
