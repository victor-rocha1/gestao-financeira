<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * As cores do Guia visual do Figma viram variáveis --cor-* (tema claro e escuro),
 * e o Tailwind só lê essas variáveis.
 */
class CoresTest extends TestCase
{
    /**
     * O tema escuro só vale com este seletor, que a chave "Tema escuro" de Configurações > Preferências liga.
     */
    public const ESCURO_ESCOLHIDO = ':root[data-tema="escuro"]';

    /**
     * Valores do Guia visual (Figma) e das cores de categoria (Arquitetura).
     *
     * @var array<string, string>
     */
    private const CLARO = [
        'principal' => '#2167C8',
        'principal-forte' => '#1A55A8',
        'principal-suave' => '#E3EDFB',
        'sobre-principal' => '#FFFFFF',
        'sobre-botao' => '#FFFFFF',
        'fundo' => '#EDF1F7',
        'painel' => '#FFFFFF',
        'rebaixada' => '#F5F7FB',
        'menu' => '#14233F',
        'menu-ativo' => '#24385F',
        'borda' => '#DAE1EC',
        'borda-controle' => '#8593AB',
        'texto' => '#14233F',
        'texto-secundario' => '#4B5B78',
        'texto-menu' => '#C4D0E6',
        'sucesso' => '#0E7564',
        'sucesso-suave' => '#DDF3EE',
        'atencao' => '#8A5206',
        'atencao-suave' => '#FCEFD9',
        'erro' => '#B3261E',
        'erro-suave' => '#FBE6E4',
        // O valor aplicado nas Movimentações, em amarelo como na planilha do Victor (24/12/2026).
        'aplicacao' => '#8F6A00',
        'info' => '#2167C8',
        'info-suave' => '#E3EDFB',
        'corte-pendentes' => '#2F9E62',
        'corte-reservas' => '#8657CC',
        'corte-mae' => '#1B7FA8',
        'cartao-inter' => '#E8700A',
        'cartao-bradesco' => '#C8102E',
        'cartao-bradesco-suave' => '#FBE4E7',
        'cartao-arte-inter' => '#FF7A00',
        'cartao-arte-inter-2' => '#EB6A00',
        'cartao-arte-bradesco' => '#CC092F',
        'cartao-arte-bradesco-2' => '#A8072A',
        'cartao-neutro' => '#5F6B80',
        'cartao-arte-neutro' => '#4A5568',
        'cartao-arte-neutro-2' => '#606B7E',
        'cartao-chip' => '#D9DEE6',
        'faixa-verde' => '#2F9E62',
        'faixa-amarela' => '#E3A008',
        'faixa-vermelha' => '#DE6B64',
        'categoria-azul' => '#2167C8',
        'categoria-verde' => '#2F9E62',
        'categoria-roxo' => '#8657CC',
        'categoria-rosa' => '#C2417C',
        'categoria-laranja' => '#E8700A',
        'categoria-petroleo' => '#1B7FA8',
        'categoria-cinza' => '#4B5B78',
        'categoria-azul-suave' => '#E3EDFB',
        'categoria-verde-suave' => '#DDF3EE',
        'categoria-roxo-suave' => '#EFE8FA',
        'categoria-rosa-suave' => '#FBE6EF',
        'categoria-laranja-suave' => '#FDEBDC',
        'categoria-petroleo-suave' => '#DFF0F7',
        'categoria-cinza-suave' => '#EDF1F7',
        // Só da barra do Início, quando as das categorias acabam (24/12/2026).
        'serie-amarelo' => '#F2C200',
        'serie-marrom' => '#7B4A1E',
        'serie-ceu' => '#74CDEB',
        'serie-lima' => '#8FAE1B',
        'serie-lilas' => '#E3A5E0',
        'serie-vinho' => '#5E1036',
    ];

    /**
     * Os papéis do Design e, embaixo, os que ele não definiu (HU-37). Os outros seguem o claro.
     * Provisórias (o Design diz "a definir"): sucesso-suave, atencao-suave e erro-suave,
     * com a regra do principal-suave (18% da cor sobre o painel). Sem elas, o texto
     * claro do escuro some sobre o fundo suave claro dos avisos.
     *
     * @var array<string, string>
     */
    private const ESCURO = [
        'principal' => '#4C8DEB',
        'principal-suave' => '#1C3157',
        'fundo' => '#0B1424',
        'painel' => '#131E33',
        'menu' => '#0F192C',
        'texto' => '#E8EEF9',
        'texto-secundario' => '#A6B4CE',
        'sucesso' => '#4CC9B2',
        'sucesso-suave' => '#1D3D4A',
        'atencao' => '#EDB45C',
        'atencao-suave' => '#3A393A',
        'erro' => '#FF9A91',
        'erro-suave' => '#3E3444',
        'aplicacao' => '#F9DC5C',
        'info' => '#4C8DEB',
        'info-suave' => '#1C3157',
        'corte-reservas' => '#9A70DC',
        'rebaixada' => '#1A2740',
        'borda' => '#2A3A58',
        'borda-controle' => '#7486A6',
        'sobre-botao' => '#0B1424',
        'corte-mae' => '#3A9CC6',
        'cartao-bradesco' => '#E5485D',
        'cartao-bradesco-suave' => '#39263B',
        'cartao-neutro' => '#8E9BB2',
        'categoria-azul' => '#4C8DEB',
        'categoria-verde' => '#4DBB80',
        'categoria-roxo' => '#A98AE0',
        'categoria-rosa' => '#E07AA8',
        'categoria-laranja' => '#F08A3C',
        'categoria-petroleo' => '#4DAFD4',
        'categoria-cinza' => '#A6B4CE',
        'categoria-azul-suave' => '#1D3254',
        'categoria-verde-suave' => '#1D3A41',
        'categoria-roxo-suave' => '#2E3152',
        'categoria-rosa-suave' => '#382F48',
        'categoria-laranja-suave' => '#3B3135',
        'categoria-petroleo-suave' => '#1D3850',
        'categoria-cinza-suave' => '#2D394F',
        'serie-amarelo' => '#F9DC5C',
        'serie-marrom' => '#99673C',
        'serie-ceu' => '#B5F0F5',
        'serie-lima' => '#9DBF2E',
        'serie-lilas' => '#F3C4F2',
        'serie-vinho' => '#96305E',
    ];

    private static function cores(): string
    {
        return (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'cores.css');
    }

    /**
     * @return array<string, string> nome => valor
     */
    private static function variaveis(string $bloco): array
    {
        preg_match_all('/(--cor-[a-z0-9-]+)\s*:\s*([^;]+);/', $bloco, $partes, PREG_SET_ORDER);

        return array_column(array_map(fn(array $p): array => [$p[1], strtoupper(trim($p[2]))], $partes), 1, 0);
    }

    /**
     * @return array{0: string, 1: string} [claro, escuro]
     */
    private static function blocos(): array
    {
        $css = self::cores();
        $inicioEscuro = strpos($css, self::ESCURO_ESCOLHIDO);

        return $inicioEscuro === false ? [$css, ''] : [substr($css, 0, $inicioEscuro), substr($css, $inicioEscuro)];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function coresClaras(): array
    {
        $casos = [];
        foreach (self::CLARO as $nome => $valor) {
            $casos[$nome] = [$nome, $valor];
        }

        return $casos;
    }

    #[DataProvider('coresClaras')]
    public function testDefineAsCoresDoFigma(string $nome, string $valor): void
    {
        $this->assertFileExists(ROOT . DS . 'resources' . DS . 'css' . DS . 'cores.css');
        [$claro] = self::blocos();

        $this->assertSame($valor, self::variaveis($claro)["--cor-$nome"] ?? null, "--cor-$nome");
    }

    public function testNaoTemCorForaDoGuia(): void
    {
        [$claro] = self::blocos();
        $esperado = array_combine(array_map(fn(string $n): string => "--cor-$n", array_keys(self::CLARO)), self::CLARO);

        $this->assertEqualsCanonicalizing(array_keys($esperado), array_keys(self::variaveis($claro)));
    }

    public function testTemaEscuroTrocaOsPapeisDefinidos(): void
    {
        [, $escuro] = self::blocos();
        $esperado = array_combine(array_map(fn(string $n): string => "--cor-$n", array_keys(self::ESCURO)), self::ESCURO);

        $this->assertEquals($esperado, self::variaveis($escuro));
    }

    /**
     * O claro é o padrão, como no Figma. O escuro não liga sozinho pela preferência do
     * aparelho: só por escolha, em Configurações > Preferências (HU-37).
     */
    public function testClaroEPadraoEOEscuroSoPorEscolha(): void
    {
        [$claro, $escuro] = self::blocos();
        $arquivos = array_merge(
            glob(ROOT . DS . 'resources' . DS . 'css' . DS . '*.css') ?: [],
            glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'webroot' . DS . 'css' . DS . '*.css') ?: [],
        );

        $this->assertNotEmpty($arquivos);
        foreach ($arquivos as $arquivo) {
            $this->assertStringNotContainsString('prefers-color-scheme', (string)file_get_contents($arquivo), basename(dirname($arquivo, 2)) . '/' . basename($arquivo));
        }
        $this->assertMatchesRegularExpression('/:root\s*\{\s*color-scheme:\s*light;/', $claro);
        $this->assertStringStartsWith(self::ESCURO_ESCOLHIDO . ' {', $escuro);
        $this->assertMatchesRegularExpression('/color-scheme:\s*dark;/', $escuro);
    }

    public function testOTailwindLeTodasAsVariaveis(): void
    {
        $app = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'app.css');
        preg_match_all('/--color-([a-z0-9-]+)\s*:\s*var\(--cor-([a-z0-9-]+)\)\s*;/', $app, $partes, PREG_SET_ORDER);
        $ligacoes = array_column($partes, 2, 1);

        $this->assertStringContainsString("@import './cores.css';", $app);
        $this->assertEqualsCanonicalizing(array_keys(self::CLARO), array_keys($ligacoes));
        foreach ($ligacoes as $tailwind => $variavel) {
            $this->assertSame($tailwind, $variavel, "--color-$tailwind deve ler --cor-$tailwind");
        }
    }
}
