<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Ambiente;
use PHPUnit\Framework\TestCase;
use function Cake\Core\env;

/**
 * Leitura do .env: preenche o que falta e nunca troca o que já está no ambiente
 * (o PHPUnit, o shell ou o painel da Hostinger podem já ter definido a chave).
 */
class AmbienteTest extends TestCase
{
    private const ARQUIVO = TESTS . 'Fixture' . DS . 'ambiente' . DS . 'exemplo.env';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('TESTE_AMBIENTE_JA_EXISTE=do-ambiente');
        $_ENV['TESTE_AMBIENTE_JA_EXISTE'] = 'do-ambiente';
        $_SERVER['TESTE_AMBIENTE_JA_EXISTE'] = 'do-ambiente';
    }

    protected function tearDown(): void
    {
        foreach (['TESTE_AMBIENTE_JA_EXISTE', 'TESTE_AMBIENTE_NOVO'] as $nome) {
            putenv($nome);
            unset($_ENV[$nome], $_SERVER[$nome]);
        }
        parent::tearDown();
    }

    public function testMantemOQueJaEstaNoAmbiente(): void
    {
        Ambiente::carregar(self::ARQUIVO);

        $this->assertSame('do-ambiente', env('TESTE_AMBIENTE_JA_EXISTE'));
        $this->assertSame('do-ambiente', getenv('TESTE_AMBIENTE_JA_EXISTE'));
    }

    public function testPreencheOQueFalta(): void
    {
        Ambiente::carregar(self::ARQUIVO);

        $this->assertSame('novo', env('TESTE_AMBIENTE_NOVO'));
        $this->assertSame('novo', getenv('TESTE_AMBIENTE_NOVO'));
    }

    public function testIgnoraArquivoQueNaoExiste(): void
    {
        Ambiente::carregar(TESTS . 'Fixture' . DS . 'ambiente' . DS . 'nao-existe.env');

        $this->assertFalse(getenv('TESTE_AMBIENTE_NOVO'));
    }
}
