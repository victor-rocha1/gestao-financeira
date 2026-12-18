<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\TestCase;

/**
 * Sem SECURITY_SALT (ou com um curto demais) o sistema não sobe,
 * e a mensagem diz o que fazer.
 */
class SaltTest extends TestCase
{
    public function testRecusaSaltCurtoComMensagemClara(): void
    {
        $ambiente = getenv();
        $ambiente['SECURITY_SALT'] = 'curto';

        $processo = proc_open(
            [PHP_BINARY, ROOT . DS . 'bin' . DS . 'cake.php', 'version'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            ROOT,
            $ambiente,
        );
        $this->assertIsResource($processo);
        $saida = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $codigo = proc_close($processo);

        $this->assertNotSame(0, $codigo);
        $this->assertStringContainsString('SECURITY_SALT', $saida);
        $this->assertStringContainsString('.env', $saida);
    }
}
