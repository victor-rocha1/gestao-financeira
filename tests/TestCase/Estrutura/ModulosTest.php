<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Três módulos: Financeiro (comum), Victor (Pessoal) e VR (empresa).
 * O Financeiro não conhece os perfis, e Victor e VR não usam um ao outro.
 */
class ModulosTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function pastas(): array
    {
        $pastas = [
            'src/Apoio/Regras',
            'plugins/Financeiro/src/Action',
            'plugins/Financeiro/src/Service',
            'plugins/Financeiro/src/Model',
            'plugins/Financeiro/src/Enum',
            'plugins/Financeiro/src/Middleware',
            'plugins/Financeiro/config/Migrations',
            'plugins/Financeiro/templates/element',
            'plugins/Financeiro/tests/TestCase',
        ];
        foreach (['Victor', 'VR'] as $perfil) {
            foreach (['src/Controller', 'src/Form', 'config/Seeds', 'templates', 'webroot/css', 'tests/TestCase'] as $pasta) {
                $pastas[] = "plugins/$perfil/$pasta";
            }
        }

        return array_combine($pastas, array_map(fn(string $pasta): array => [$pasta], $pastas));
    }

    #[DataProvider('pastas')]
    public function testTemAsPastasDaArquitetura(string $pasta): void
    {
        $this->assertDirectoryExists(ROOT . DS . str_replace('/', DS, $pasta));
    }

    public function testCarregaOsTresPlugins(): void
    {
        $app = new Application(CONFIG);
        $app->bootstrap();
        $plugins = $app->getPlugins();

        foreach (['Financeiro', 'Victor', 'VR'] as $plugin) {
            $this->assertTrue($plugins->has($plugin), "O plugin $plugin não foi carregado.");
        }
    }

    public function testFinanceiroNaoConheceOsPerfis(): void
    {
        $this->assertNaoCita('Financeiro', ['Victor', 'VR']);
    }

    public function testVictorNaoUsaVr(): void
    {
        $this->assertNaoCita('Victor', ['VR']);
    }

    public function testVrNaoUsaVictor(): void
    {
        $this->assertNaoCita('VR', ['Victor']);
    }

    /**
     * Falha se algum .php do plugin citar o namespace de outro módulo.
     *
     * @param string $plugin Pasta em plugins/.
     * @param array<string> $proibidos Namespaces que ele não pode citar.
     * @return void
     */
    private function assertNaoCita(string $plugin, array $proibidos): void
    {
        $pasta = ROOT . DS . 'plugins' . DS . $plugin;
        $this->assertDirectoryExists($pasta);

        // Cita "VR\..." ou "\VR\...", mas não "Outro\VR\..." (subpasta de outro namespace).
        $padrao = '/(?<![\w\\\\])\\\\?(' . implode('|', $proibidos) . ')\\\\/';
        $violacoes = [];
        $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($arquivos as $arquivo) {
            if (!in_array($arquivo->getExtension(), ['php', 'ctp'], true)) {
                continue;
            }
            foreach (file($arquivo->getPathname()) ?: [] as $numero => $linha) {
                if (preg_match($padrao, $linha)) {
                    $violacoes[] = substr($arquivo->getPathname(), strlen(ROOT) + 1) . ':' . ($numero + 1) . ' ' . trim($linha);
                }
            }
        }

        $this->assertSame([], $violacoes, "O plugin $plugin usa um módulo que não pode usar.");
    }
}
