<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Banco;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * A estrutura do banco é a da página Banco de dados (Notion): 14 tabelas,
 * chaves compostas com perfil_id, regras CHECK e dinheiro em centavos.
 */
class EstruturaTest extends TestCase
{
    private const TABELAS = [
        'users', 'perfis', 'contas', 'reservas', 'cartoes', 'faturas', 'categorias', 'investimentos',
        'lancamentos', 'linhas_lancamento', 'recorrencias', 'contas_a_pagar', 'orcamentos', 'historico_alteracoes',
        // A marca à mão do checklist do mês (HU-31).
        'recorrencias_marcadas',
    ];

    private function conexao(): Connection
    {
        /** @var \Cake\Database\Connection */
        return ConnectionManager::get('test');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function consultar(string $sql): array
    {
        $parametros = str_contains($sql, ':banco') ? ['banco' => 'gestao_financeira_teste'] : [];

        return $this->conexao()->execute($sql, $parametros)->fetchAll('assoc');
    }

    public function testAs14TabelasNaOrdem(): void
    {
        $migrations = $this->consultar('SELECT migration_name, plugin FROM cake_migrations ORDER BY version');
        $esperado = ['Users', 'Perfis', 'Contas', 'Reservas', 'Cartoes', 'Faturas', 'Categorias', 'Investimentos',
            'Lancamentos', 'LinhasLancamento', 'Recorrencias', 'ContasAPagar', 'Orcamentos', 'HistoricoAlteracoes'];

        // Depois das 14 que criam as tabelas, cada mudança é uma migration nova (nunca editar as antigas).
        $novas = ['GuardadoNaContaDaPessoa', 'InvestimentoExcluido', 'ParteDePessoaNoInvestimento', 'ChecklistDoMes', 'TemaClaroComoPadrao', 'MetaDaFatura'];
        $this->assertSame(
            [...array_map(fn($nome) => 'Criar' . $nome, $esperado), ...$novas],
            array_column($migrations, 'migration_name'),
        );
        // As da tabela users são da aplicação; o resto é do Financeiro.
        $daAplicacao = array_filter($migrations, fn(array $migration): bool => $migration['plugin'] === null);
        $this->assertSame(['CriarUsers', 'TemaClaroComoPadrao'], array_values(array_column($daAplicacao, 'migration_name')));
        $this->assertSame(['Financeiro'], array_values(array_unique(array_filter(array_column($migrations, 'plugin')))));
    }

    public function testSoExistemAsTabelasDoSistema(): void
    {
        $tabelas = array_column($this->consultar(
            'SELECT TABLE_NAME AS nome FROM information_schema.TABLES WHERE TABLE_SCHEMA = :banco ORDER BY TABLE_NAME',
        ), 'nome');
        $esperado = [...self::TABELAS, 'cake_migrations'];
        sort($esperado);

        $this->assertSame($esperado, $tabelas);
    }

    public function testTabelasInnodbEmUtf8mb4(): void
    {
        $tabelas = $this->consultar(
            'SELECT TABLE_NAME AS nome, ENGINE AS motor, TABLE_COLLATION AS colacao, TABLE_COMMENT AS comentario
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = :banco AND TABLE_NAME <> \'cake_migrations\'',
        );

        foreach ($tabelas as $tabela) {
            $this->assertSame('InnoDB', $tabela['motor'], $tabela['nome']);
            $this->assertSame('utf8mb4_unicode_ci', $tabela['colacao'], $tabela['nome']);
            $this->assertNotSame('', $tabela['comentario'], $tabela['nome'] . ' sem comentário');
        }
    }

    public function testChavesEstrangeirasCompostas(): void
    {
        $colunas = $this->consultar(
            'SELECT TABLE_NAME AS tabela, CONSTRAINT_NAME AS chave, COLUMN_NAME AS coluna, REFERENCED_TABLE_NAME AS destino
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = :banco AND REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION',
        );
        $chaves = [];
        foreach ($colunas as $linha) {
            $chaves[$linha['chave']]['destino'] = $linha['destino'];
            $chaves[$linha['chave']]['colunas'][] = $linha['coluna'];
        }

        // 33 do SQL de referência, a de onde fica o dinheiro da pessoa (HU-07) e a da pessoa com
        // parte num investimento (HU-25), e as três do checklist do mês (HU-31).
        $this->assertCount(38, $chaves, 'São 38 chaves estrangeiras.');
        foreach ($chaves as $nome => $chave) {
            if (in_array($chave['destino'], ['perfis', 'users'], true)) {
                $this->assertCount(1, $chave['colunas'], $nome);
                continue;
            }
            $this->assertCount(2, $chave['colunas'], "$nome precisa ser composta com perfil_id");
            $this->assertSame('perfil_id', $chave['colunas'][0], $nome);
        }
    }

    public function testChavesUnicas(): void
    {
        $nomes = array_column($this->consultar(
            'SELECT DISTINCT INDEX_NAME AS nome FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = :banco AND NON_UNIQUE = 0 AND INDEX_NAME <> \'PRIMARY\' AND TABLE_NAME <> \'cake_migrations\'',
        ), 'nome');
        sort($nomes);
        $esperado = [
            'cartoes_perfil_id_conta_id_unico', 'cartoes_perfil_id_unico', 'categorias_perfil_id_grupo_categoria_pai_id_nome_unico',
            'categorias_perfil_id_unico', 'contas_a_pagar_perfil_id_lancamento_id_unico',
            'contas_a_pagar_recorrencia_id_competencia_unico', 'contas_perfil_id_nome_unico', 'contas_perfil_id_unico',
            'faturas_cartao_id_mes_unico', 'faturas_perfil_id_unico', 'investimentos_perfil_id_conta_id_unico',
            'investimentos_perfil_id_unico',
            'lancamentos_perfil_id_chave_envio_unico', 'lancamentos_perfil_id_unico', 'orcamentos_categoria_id_a_partir_de_unico',
            'perfis_user_id_codigo_unico', 'recorrencias_marcadas_recorrencia_mes_unico', 'recorrencias_perfil_id_unico', 'users_email_unico', 'users_google_id_unico',
        ];

        $this->assertSame($esperado, $nomes);
    }

    public function testDinheiroEmBigint(): void
    {
        $colunas = $this->consultar(
            'SELECT TABLE_NAME AS tabela, COLUMN_NAME AS coluna, DATA_TYPE AS tipo FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = :banco',
        );

        $centavos = 0;
        foreach ($colunas as $coluna) {
            $this->assertNotContains($coluna['tipo'], ['decimal', 'float', 'double'], "{$coluna['tabela']}.{$coluna['coluna']}");
            if (str_ends_with($coluna['coluna'], '_centavos')) {
                $centavos++;
                $this->assertSame('bigint', $coluna['tipo'], "{$coluna['tabela']}.{$coluna['coluna']}");
            }
        }
        $this->assertSame(11, $centavos, 'As 10 do SQL de referência e a meta da fatura.');
    }

    public function testRegrasCheck(): void
    {
        $nomes = array_column($this->consultar(
            'SELECT CONSTRAINT_NAME AS nome FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = :banco',
        ), 'nome');
        $esperado = [
            'contas_a_pagar_competencia_dia_1', 'faturas_mes_dia_1', 'lancamentos_parcelas_validas',
            'linhas_lancamento_competencia_dia_1', 'linhas_lancamento_competencia_na_categoria',
            'linhas_lancamento_conta_ou_categoria', 'linhas_lancamento_valor_nao_zero', 'orcamentos_mes_dia_1',
            'recorrencias_dia_valido', 'recorrencias_inicia_em_dia_1', 'recorrencias_intervalo_valido',
            'recorrencias_marcadas_competencia_dia_1',
        ];

        foreach ($esperado as $nome) {
            $this->assertContains($nome, $nomes);
        }
    }

    public function testUsersSemSenha(): void
    {
        $colunas = $this->consultar(
            'SELECT COLUMN_NAME AS coluna, COLLATION_NAME AS colacao FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = :banco AND TABLE_NAME = \'users\'',
        );
        $porNome = array_column($colunas, 'colacao', 'coluna');

        $this->assertArrayNotHasKey('password', $porNome);
        $this->assertArrayNotHasKey('remember_token', $porNome);
        $this->assertSame('ascii_bin', $porNome['google_id']);
        $this->assertArrayHasKey('versao_sessao', $porNome);
    }
}
