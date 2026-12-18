<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * O nome da empresa só aparece nas telas via Configure::read('identidade.empresa.nome').
 * Escrever "VR" direto numa tela reprova este teste.
 */
class NomeDaEmpresaNasTelasTest extends TestCase
{
    /**
     * Acha "VR" escrito como palavra. Não conta os usos internos:
     * namespaces (VR\... e \VR\...) e o formato de plugin entre aspas ('VR.inicio').
     *
     * @param string $conteudo Conteúdo de uma tela.
     * @return array<int, string> Número da linha => trecho.
     */
    public static function trechosComNomeDaEmpresa(string $conteudo): array
    {
        $trechos = [];
        foreach (preg_split('/\R/', $conteudo) ?: [] as $indice => $linha) {
            preg_match_all('/(?<![\w\\\\])VR(?![\w\\\\])/', $linha, $achados, PREG_OFFSET_CAPTURE);
            foreach ($achados[0] as [, $posicao]) {
                $antes = $linha[$posicao - 1] ?? '';
                $depois = $linha[$posicao + 2] ?? '';
                if (in_array($antes, ["'", '"'], true) && $depois === '.') {
                    continue;
                }
                $trechos[$indice + 1] = trim($linha);
                break;
            }
        }

        return $trechos;
    }

    public function testAchaONomeEscritoDireto(): void
    {
        $this->assertSame([1 => '<p>Livre no caixa da VR.</p>'], self::trechosComNomeDaEmpresa('<p>Livre no caixa da VR.</p>'));
    }

    public function testAceitaONomeVindoDaIdentidade(): void
    {
        $this->assertSame([], self::trechosComNomeDaEmpresa("<p>Livre no caixa da <?= h(Configure::read('identidade.empresa.nome')) ?></p>"));
    }

    public function testAceitaOsUsosInternos(): void
    {
        $conteudo = implode("\n", [
            "<?= \$this->element('VR.inicio') ?>",
            '<?php use VR\Model\Table; ?>',
            '<?php $x = \VR\VRPlugin::class; ?>',
            '<a href="/vr/contas">Contas</a>',
        ]);

        $this->assertSame([], self::trechosComNomeDaEmpresa($conteudo));
    }

    public function testNenhumaTelaTemONomeEscrito(): void
    {
        $pastas = array_merge([ROOT . DS . 'templates'], glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'templates') ?: []);
        $violacoes = [];
        foreach ($pastas as $pasta) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                if (!in_array($arquivo->getExtension(), ['php', 'ctp'], true)) {
                    continue;
                }
                $relativo = substr($arquivo->getPathname(), strlen(ROOT) + 1);
                foreach (self::trechosComNomeDaEmpresa((string)file_get_contents($arquivo->getPathname())) as $linha => $trecho) {
                    $violacoes[] = "$relativo:$linha $trecho";
                }
            }
        }

        $this->assertSame([], $violacoes, "Use Configure::read('identidade.empresa.nome') no lugar do nome escrito.");
    }
}
