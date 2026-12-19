<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\TestSuite\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Só a Action GravarLancamento grava em lancamentos e linhas_lancamento (HT-07). As Tables
 * recusam gravar fora dela; esta trava pega o que passa por fora das Tables: SQL escrito à mão
 * (INSERT, REPLACE, UPDATE, DELETE) e o insert, update e delete da conexão ou do seed.
 * Varre o src e o config de todos os módulos, seeds e migrations novas incluídos.
 */
class LancamentosSoPelaActionTest extends TestCase
{
    private const TABELAS = '(lancamentos|linhas_lancamento)\b';

    /**
     * As migrations que criam as tabelas podem citá-las; a trava vale para o resto.
     */
    private const CRIAM_AS_TABELAS = ['CriarLancamentos.php', 'CriarLinhasLancamento.php'];

    /**
     * @return array<string>
     */
    private static function padroes(): array
    {
        $tabelas = self::TABELAS;

        return [
            "/\\b(INSERT|REPLACE)\\b[^;]*?\\b{$tabelas}/i",
            "/\\bUPDATE\\s+[`'\"]?{$tabelas}/i",
            "/\\bDELETE\\b[^;]*?\\bFROM\\s+[`'\"]?{$tabelas}/i",
            "/->(insert|update|delete|insertQuery|updateQuery|deleteQuery|table)\\(\\s*['\"]{$tabelas}/",
        ];
    }

    public function testNenhumSqlDiretoNasTabelasDeDinheiro(): void
    {
        $pastas = array_merge([ROOT . DS . 'src', ROOT . DS . 'config'], glob(ROOT . DS . 'plugins' . DS . '*' . DS . '{src,config}', GLOB_BRACE) ?: []);
        $violacoes = [];
        $vistos = 0;
        foreach ($pastas as $pasta) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                if ($arquivo->getExtension() !== 'php' || $this->criaAsTabelas($arquivo->getFilename())) {
                    continue;
                }
                $vistos++;
                $texto = (string)file_get_contents($arquivo->getPathname());
                foreach (self::padroes() as $padrao) {
                    if (preg_match($padrao, $texto)) {
                        $violacoes[] = substr($arquivo->getPathname(), strlen(ROOT) + 1);
                    }
                }
            }
        }

        $this->assertGreaterThan(40, $vistos);
        $this->assertSame([], $violacoes, 'Só a Action GravarLancamento grava em lancamentos e linhas_lancamento.');
    }

    /**
     * A trava pega as formas conhecidas de gravar por fora (e não pega a leitura).
     */
    public function testOsPadroesPegamAsFormasDeGravarPorFora(): void
    {
        $porFora = [
            'INSERT INTO lancamentos (perfil_id) VALUES (1)',
            'INSERT IGNORE INTO linhas_lancamento VALUES (1)',
            'insert lancamentos set perfil_id = 1',
            'REPLACE INTO `lancamentos` VALUES (1)',
            'UPDATE linhas_lancamento SET valor_centavos = 1',
            'DELETE FROM `lancamentos` WHERE id = 1',
            "\$conexao->insert('lancamentos', [])",
            "\$conexao->insertQuery('linhas_lancamento', [])",
            "\$this->table('lancamentos')->insert([])",
        ];
        foreach ($porFora as $codigo) {
            $pegou = array_filter(self::padroes(), fn(string $padrao): bool => (bool)preg_match($padrao, $codigo));
            $this->assertNotEmpty($pegou, "A trava não pegou: $codigo");
        }

        $leitura = 'SELECT SUM(valor_centavos) FROM linhas_lancamento WHERE conta_id = ?';
        $pegou = array_filter(self::padroes(), fn(string $padrao): bool => (bool)preg_match($padrao, $leitura));
        $this->assertSame([], $pegou);
    }

    private function criaAsTabelas(string $nome): bool
    {
        foreach (self::CRIAM_AS_TABELAS as $sufixo) {
            if (str_ends_with($nome, $sufixo)) {
                return true;
            }
        }

        return false;
    }
}
