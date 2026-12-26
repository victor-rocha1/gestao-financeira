<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use Cake\TestSuite\TestCase;

/**
 * Medidas do card da HU-04 no CSS da navegação (resources/css/navegacao.css) e o Alpine
 * que encolhe a barra. Lê os arquivos, como o ModalTest.
 */
class NavegacaoTest extends TestCase
{
    private const TABLET = '(min-width: 768px) and (max-width: 1023.98px)';
    private const CELULAR = '(max-width: 767.98px)';

    private function css(): string
    {
        return (string)file_get_contents(ROOT . DS . 'resources' . DS . 'css' . DS . 'navegacao.css');
    }

    /**
     * Conteúdo de um bloco @media, pelo texto exato da condição. Sem condição, o CSS
     * de fora de todos os @media.
     */
    private function bloco(?string $condicao = null): string
    {
        $css = $this->css();
        $tamanho = strlen($css);
        $fora = '';
        $dentro = [];
        $posicao = 0;
        while (preg_match('/@media ([^{]+)\{/', $css, $achado, PREG_OFFSET_CAPTURE, $posicao)) {
            $inicio = $achado[0][1];
            $fora .= substr($css, $posicao, $inicio - $posicao);
            $profundidade = 1;
            $i = $inicio + strlen($achado[0][0]);
            for (; $i < $tamanho && $profundidade > 0; $i++) {
                $profundidade += $css[$i] === '{' ? 1 : ($css[$i] === '}' ? -1 : 0);
            }
            // Blocos com a mesma condição se somam, como no navegador.
            $condicaoDoBloco = trim($achado[1][0]);
            $dentro[$condicaoDoBloco] = ($dentro[$condicaoDoBloco] ?? '') . substr($css, $inicio + strlen($achado[0][0]), $i - $inicio - strlen($achado[0][0]) - 1);
            $posicao = $i;
        }
        $fora .= substr($css, $posicao);
        if ($condicao === null) {
            return $fora;
        }
        $this->assertArrayHasKey($condicao, $dentro, "Falta o @media $condicao");

        return $dentro[$condicao];
    }

    /**
     * Declarações de uma regra (seletor exato) num bloco.
     *
     * @return array<string, string>
     */
    private function regra(string $bloco, string $seletor): array
    {
        $this->assertSame(
            1,
            preg_match('/(?:^|[}\s])' . preg_quote($seletor, '/') . '\s*\{([^}]*)\}/', $bloco, $achado),
            "Falta a regra $seletor",
        );
        $declaracoes = [];
        foreach (explode(';', $achado[1]) as $linha) {
            $partes = explode(':', preg_replace('#/\*.*?\*/#s', '', $linha) ?? '', 2);
            if (count($partes) === 2) {
                $declaracoes[trim($partes[0])] = trim($partes[1]);
            }
        }

        return $declaracoes;
    }

    public function testMenuLateralDe236ComCantosDe28A14DasBordas(): void
    {
        $lateral = $this->regra($this->bloco(), '.menu-lateral');

        $this->assertSame('fixed', $lateral['position']);
        $this->assertSame(['14px', '14px', '14px'], [$lateral['top'], $lateral['bottom'], $lateral['left']]);
        $this->assertSame('236px', $lateral['width']);
        $this->assertSame('28px', $lateral['border-radius']);
    }

    public function testFaixaDoTabletDe76(): void
    {
        $this->assertSame('76px', $this->regra($this->bloco(self::TABLET), '.menu-lateral')['width']);
    }

    public function testFaixaRolaEmTelaBaixa(): void
    {
        // Celular deitado cai na faixa do tablet: o menu fixo precisa rolar para chegar ao fim.
        $baixa = $this->bloco(self::TABLET . ' and (max-height: 640px)');

        $this->assertSame('auto', $this->regra($baixa, '.menu-lateral')['overflow-y']);
    }

    public function testDicaDaFaixaNaoRepeteONome(): void
    {
        // O "/ ''" tira o texto da dica do nome acessível: o nome já vem do texto escondido.
        $this->assertStringContainsString('content: attr(data-texto) / "";', $this->bloco(self::TABLET));
    }

    public function testBarraDe64ComCantosDe32QueEncolhePara50(): void
    {
        $celular = $this->bloco(self::CELULAR);

        $barra = $this->regra($celular, '.barra');
        $this->assertSame(['64px', '32px'], [$barra['height'], $barra['border-radius']]);
        $this->assertSame('50px', $this->regra($celular, '.barra-inferior--encolhida .barra')['height']);
        $this->assertSame('44px', $this->regra($celular, '.barra-inferior--encolhida .barra__aba')['height']);
        // Some ao descer, menos com o foco do teclado nela.
        $this->assertStringContainsString('translateY(', $this->regra($celular, '.barra-inferior--escondida:not(:focus-within)')['transform']);
        $this->assertSame('44px', $this->regra($celular, '.barra__aba')['min-width']);
    }

    public function testLancarRedondoAParte(): void
    {
        $lancar = $this->regra($this->bloco(self::CELULAR), '.barra__lancar');

        $this->assertSame(['64px', '64px', '32px'], [$lancar['width'], $lancar['height'], $lancar['border-radius']]);
        $this->assertSame('50px', $this->regra($this->bloco(self::CELULAR), '.barra-inferior--encolhida .barra__lancar')['width']);
    }

    public function testAbaAbertaFicaLegivelNoEscuro(): void
    {
        // O azul forte não muda no escuro e some sobre o painel escuro.
        $regra = ':root[data-tema="escuro"] .barra__aba--ativa';

        $this->assertSame('var(--cor-principal)', $this->regra($this->bloco(self::CELULAR), $regra)['color']);
    }

    public function testAlpineEncolheABarraAoRolarMaisDe8(): void
    {
        $app = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'js' . DS . 'app.js');
        $barra = (string)file_get_contents(ROOT . DS . 'resources' . DS . 'js' . DS . 'componentes' . DS . 'barra.js');

        $this->assertStringContainsString("Alpine.data('barra', barra);", $app);
        $this->assertStringContainsString("classList.toggle('barra-inferior--encolhida', window.scrollY > 8)", $barra);
        $this->assertStringContainsString("addEventListener('scroll'", $barra);
    }
}
