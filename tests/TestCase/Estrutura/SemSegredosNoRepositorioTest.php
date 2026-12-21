<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use josegonzalez\Dotenv\Loader;
use PHPUnit\Framework\TestCase;

/**
 * O repositório é público (HT-05): nenhum segredo nos arquivos nem no histórico do git.
 * Roda com o composer test, antes de cada envio (também sozinho: composer segredos).
 *
 * Duas buscas: os valores reais do .env desta máquina (qualquer que seja o formato em que
 * vazassem) e padrões de chaves conhecidas. Os padrões são montados em partes para este arquivo
 * não casar com eles. Nenhuma mensagem mostra um valor encontrado.
 */
class SemSegredosNoRepositorioTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private static function padroes(): array
    {
        return [
            'chave secreta do Google' => '/GOCSPX' . '-[A-Za-z0-9_-]{10,}/',
            'id de cliente do Google' => '/\d{6,}-[0-9a-z]{20,}\.apps\.googleusercontent\.com/',
            'chave privada' => '/-----BEGIN [A-Z ]*PRIVATE ' . 'KEY-----/',
            'chave da AWS' => '/AKIA' . '[0-9A-Z]{16}/',
            'token do GitHub' => '/gh[pousr]' . '_[A-Za-z0-9]{30,}/',
            // No histórico, a linha vem com o + ou o - do diff.
            'segredo preenchido' => '/^[+-]?(SECURITY_SALT|GOOGLE_CLIENT_ID|GOOGLE_CLIENT_SECRET|DB_PASSWORD|DB_ROOT_PASSWORD)=(?!""|\'\')[^\s$]/m',
        ];
    }

    /**
     * E-mail pessoal: os testes usam @exemplo.invalido. O composer.lock e as licenças trazem
     * e-mails dos autores dos pacotes e das fontes.
     */
    private const EMAIL = '/[A-Za-z0-9._%+-]+@(gmail|hotmail|outlook|yahoo|icloud|live|bol|uol)\.com/i';

    /**
     * Roda o git sem shell (a lista de argumentos vai direto ao programa).
     *
     * @param array<string> $argumentos
     */
    private static function git(array $argumentos): string
    {
        $processo = @proc_open(['git', '-C', ROOT, ...$argumentos], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos); // phpcs:ignore
        if (!is_resource($processo)) {
            self::markTestSkipped('Sem git nesta máquina.');
        }
        $saida = (string)stream_get_contents($canos[1]);
        $erro = (string)stream_get_contents($canos[2]);
        fclose($canos[1]);
        fclose($canos[2]);
        $codigo = proc_close($processo);
        if ($codigo === 127 || ($codigo !== 0 && str_contains($erro, 'not recognized'))) {
            self::markTestSkipped('Sem git nesta máquina.');
        }
        if ($codigo !== 0 && str_contains($erro, 'not a git repository')) {
            self::markTestSkipped('Cópia sem o repositório (.git), como no servidor.');
        }
        self::assertSame(0, $codigo, mb_substr($erro, 0, 500));

        return $saida;
    }

    /**
     * Os padrões pegam segredos de verdade. Os exemplos são montados aqui, na hora.
     */
    public function testPadroesPegamExemplos(): void
    {
        $exemplos = [
            'chave secreta do Google' => 'GOCSPX' . '-' . str_repeat('a1', 14),
            'id de cliente do Google' => '1234567' . '-' . str_repeat('ab', 16) . '.apps.googleusercontent.com',
            'chave privada' => '-----BEGIN RSA PRIVATE ' . 'KEY-----',
            'chave da AWS' => 'AKIA' . str_repeat('X7', 8),
            'token do GitHub' => 'ghp' . '_' . str_repeat('aB3', 12),
            'segredo preenchido' => "DEBUG=true\nGOOGLE_CLIENT_SECRET" . '=' . 'abc',
        ];
        foreach (self::padroes() as $nome => $padrao) {
            $this->assertMatchesRegularExpression($padrao, $exemplos[$nome], $nome);
        }
        $this->assertMatchesRegularExpression(self::padroes()['segredo preenchido'], '+DB_PASSWORD' . '=' . 'abc', 'linha do diff');
        $this->assertDoesNotMatchRegularExpression(self::padroes()['segredo preenchido'], "GOOGLE_CLIENT_SECRET=\nDB_PASSWORD=\"\"\nDB_USERNAME=root\n");
        $this->assertMatchesRegularExpression(self::EMAIL, 'pessoa' . '@' . 'gmail.com');
        $this->assertDoesNotMatchRegularExpression(self::EMAIL, 'pessoa@exemplo.invalido');
    }

    /**
     * Valores do .env desta máquina, com 8 caracteres ou mais. Lidos do arquivo, como o sistema
     * faz ao subir: o phpunit.xml.dist troca o SECURITY_SALT por um de teste, fictício.
     *
     * @return array<string, string>
     */
    private static function valoresDoEnv(): array
    {
        $arquivo = ROOT . DS . '.env';
        if (!is_file($arquivo)) {
            return [];
        }
        $env = (array)(new Loader([$arquivo]))->parse()->toArray();
        $valores = [];
        foreach (['SECURITY_SALT', 'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'DB_PASSWORD', 'DB_ROOT_PASSWORD'] as $nome) {
            $valor = (string)($env[$nome] ?? '');
            if (strlen($valor) >= 8) {
                $valores[$nome] = $valor;
            }
        }

        return $valores;
    }

    /**
     * O histórico inteiro do git, com as mudanças de cada commit. Lido uma vez só por rodada:
     * são muitos megabytes, e os testes usam o mesmo texto.
     *
     * @param bool $semPacotes Sem o composer.lock e as licenças, que trazem e-mails de autores.
     */
    private static function historico(bool $semPacotes = false): string
    {
        static $lidos = [];

        return $lidos[(int)$semPacotes] ??= self::git([
            'log', '--all', '-p', '-m', '--text', '--no-color', '--format=%B',
            ...($semPacotes ? ['--', '.', ':(exclude)composer.lock', ':(exclude,icase)*license*'] : []),
        ]);
    }

    /**
     * O segredo de verdade, em qualquer formato: nos arquivos e no histórico.
     */
    public function testValoresDoEnvNaoEstaoNoRepositorio(): void
    {
        $valores = self::valoresDoEnv();
        if ($valores === []) {
            $this->markTestSkipped('Sem .env preenchido nesta máquina.');
        }
        $textos = ['histórico do git' => self::historico()];
        foreach (array_filter(explode("\n", self::git(['ls-files']))) as $arquivo) {
            $caminho = ROOT . DS . str_replace('/', DS, $arquivo);
            if (is_file($caminho)) {
                $textos[$arquivo] = (string)file_get_contents($caminho);
            }
        }
        foreach ($valores as $nome => $valor) {
            foreach ($textos as $onde => $texto) {
                // Sem assertStringNotContainsString: ele mostraria o valor na falha.
                $this->assertFalse(str_contains($texto, $valor), "O valor de $nome do .env está em $onde.");
            }
        }
    }

    public function testNenhumEnvNoRepositorio(): void
    {
        $arquivos = array_filter(explode("\n", self::git(['ls-files'])));
        $envs = array_filter($arquivos, fn(string $arquivo): bool => (bool)preg_match('#(^|/)\.env(\..+)?$#', $arquivo)
            && !str_ends_with($arquivo, '.env.example'));

        $this->assertSame([], array_values($envs));
    }

    public function testNenhumSegredoNosArquivos(): void
    {
        foreach (array_filter(explode("\n", self::git(['ls-files']))) as $arquivo) {
            $caminho = ROOT . DS . str_replace('/', DS, $arquivo);
            if (!is_file($caminho) || preg_match('/\.(png|jpe?g|gif|ico|webp|woff2?|ttf|otf)$/i', $arquivo)) {
                continue;
            }
            $texto = (string)file_get_contents($caminho);
            foreach (self::padroes() as $nome => $padrao) {
                $this->assertSame(0, preg_match($padrao, $texto), "$nome em $arquivo");
            }
            if ($arquivo !== 'composer.lock' && !preg_match('/licen[sc]e/i', $arquivo)) {
                $this->assertSame(0, preg_match(self::EMAIL, $texto), "e-mail pessoal em $arquivo");
            }
        }
    }

    /**
     * Apagar o arquivo não basta: o segredo continua no histórico público.
     */
    public function testNenhumSegredoNoHistorico(): void
    {
        $historico = self::historico();
        foreach (self::padroes() as $nome => $padrao) {
            $this->assertSame(0, preg_match($padrao, $historico), "$nome no histórico do git");
        }
        $this->assertSame(0, preg_match(self::EMAIL, self::historico(true)), 'e-mail pessoal no histórico do git');
    }
}
