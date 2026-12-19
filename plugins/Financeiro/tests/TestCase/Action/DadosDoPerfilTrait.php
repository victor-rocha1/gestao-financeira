<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Financeiro\Model\PerfilAberto;

/**
 * Um usuário fictício, os dois perfis e, no Pessoal (aberto), as contas e categorias das
 * operações do MVP 1. Tudo numa transação desfeita no fim do teste.
 */
trait DadosDoPerfilTrait
{
    protected Connection $conexao;

    /**
     * @var array<string, int>
     */
    protected array $ids = [];

    protected function criarDados(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        // A Action abre a própria transação dentro desta: com savepoints, o erro dela desfaz
        // só o que ela gravou, e não os dados do teste.
        $this->conexao->enableSavePoints(true);
        $this->conexao->begin();
        $usuario = $this->inserir('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $this->ids['usuario'] = $usuario;
        foreach (['pessoal', 'vr'] as $codigo) {
            $this->ids["perfil_$codigo"] = $this->inserir('perfis', ['user_id' => $usuario, 'codigo' => $codigo]);
        }
        $pessoal = $this->ids['perfil_pessoal'];
        $contas = [
            'inter' => 'banco',
            'bradesco' => 'banco',
            'carteira' => 'carteira',
            'mae' => 'pessoa',
            'patrimonio' => 'patrimonio_inicial',
        ];
        foreach ($contas as $nome => $tipo) {
            $this->ids["conta_$nome"] = $this->inserir('contas', ['perfil_id' => $pessoal, 'tipo' => $tipo, 'nome' => "Conta $nome"]);
        }
        $categorias = ['refeicao' => 'gasto', 'salario' => 'entrada', 'ajuste' => 'ajuste'];
        foreach ($categorias as $nome => $grupo) {
            $this->ids["categoria_$nome"] = $this->inserir('categorias', [
                'perfil_id' => $pessoal,
                'grupo' => $grupo,
                'nome' => "Categoria $nome",
            ]);
        }
        $this->ids['conta_vr'] = $this->inserir('contas', [
            'perfil_id' => $this->ids['perfil_vr'],
            'tipo' => 'banco',
            'nome' => 'Conta da empresa',
        ]);
        PerfilAberto::definir($pessoal);
    }

    protected function apagarDados(): void
    {
        PerfilAberto::limpar();
        $this->conexao->rollback(true);
        $this->conexao->enableSavePoints(false);
    }

    /**
     * @param array<string, mixed> $dados
     */
    protected function inserir(string $tabela, array $dados): int
    {
        $this->conexao->insert($tabela, $dados);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    /**
     * Saldo da conta: a soma das linhas dos lançamentos não excluídos.
     */
    protected function saldo(string $conta): int
    {
        return (int)$this->conexao->execute(
            'SELECT COALESCE(SUM(l.valor_centavos), 0) FROM linhas_lancamento l
             JOIN lancamentos x ON x.id = l.lancamento_id AND x.deleted_at IS NULL
             WHERE l.conta_id = ?',
            [$this->ids["conta_$conta"]],
        )->fetchColumn(0);
    }

    protected function contar(string $tabela): int
    {
        return (int)$this->conexao->execute("SELECT COUNT(*) FROM $tabela")->fetchColumn(0);
    }

    protected static function chave(int $numero = 1): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $numero);
    }

    /**
     * Despesa de exemplo: categoria +valor, conta −valor.
     *
     * @return array<string, mixed>
     */
    protected function despesa(int $centavos = 8200, string $conta = 'inter', int $chave = 1): array
    {
        return [
            'chave_envio' => self::chave($chave),
            'tipo' => 'gasto',
            'data' => '2027-01-10',
            'descricao' => 'Exemplo',
            'valor_total_centavos' => $centavos,
            'linhas' => [
                ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => $centavos, 'competencia' => '2027-01-01'],
                ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => -$centavos],
            ],
        ];
    }
}
