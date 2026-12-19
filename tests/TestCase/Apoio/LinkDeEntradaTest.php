<?php
declare(strict_types=1);

namespace App\Test\TestCase\Apoio;

use App\Apoio\LinkDeEntrada;
use App\Model\Entity\Usuario;
use Cake\I18n\DateTime;
use PHPUnit\Framework\TestCase;

/**
 * Link de entrada de emergência (HU-06): assinado com o SECURITY_SALT, vale 10 minutos e
 * só com a versão da sessão de quando foi gerado. Dados fictícios.
 */
class LinkDeEntradaTest extends TestCase
{
    private DateTime $agora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agora = new DateTime('2027-01-10 08:00:00', 'America/Sao_Paulo');
    }

    private function usuario(int $versao = 3): Usuario
    {
        return new Usuario(['id' => 7, 'versao_sessao' => $versao], ['markClean' => true]);
    }

    /**
     * @return array{usuario: string, expira: string, assinatura: string}
     */
    private function partes(string $endereco): array
    {
        $this->assertStringStartsWith('/entrar/link?', $endereco);
        parse_str((string)parse_url($endereco, PHP_URL_QUERY), $partes);
        $this->assertSame(['usuario', 'expira', 'assinatura'], array_keys($partes));

        /** @var array{usuario: string, expira: string, assinatura: string} $partes */
        return $partes;
    }

    private function confere(Usuario $usuario, array $partes, DateTime $quando): bool
    {
        return LinkDeEntrada::confere($usuario, (int)$partes['expira'], $partes['assinatura'], $quando);
    }

    public function testEnderecoLevaOUsuarioOVencimentoEAAssinatura(): void
    {
        $partes = $this->partes(LinkDeEntrada::endereco($this->usuario(), $this->agora));

        $this->assertSame('7', $partes['usuario']);
        $this->assertSame((string)($this->agora->getTimestamp() + 600), $partes['expira']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $partes['assinatura']);
    }

    public function testValeAteDezMinutos(): void
    {
        $partes = $this->partes(LinkDeEntrada::endereco($this->usuario(), $this->agora));

        $this->assertTrue($this->confere($this->usuario(), $partes, $this->agora));
        $this->assertTrue($this->confere($this->usuario(), $partes, $this->agora->addSeconds(599)));
        $this->assertFalse($this->confere($this->usuario(), $partes, $this->agora->addSeconds(600)), 'vencido');
    }

    public function testAlteradoNaoVale(): void
    {
        $partes = $this->partes(LinkDeEntrada::endereco($this->usuario(), $this->agora));

        $maisTempo = ['expira' => (string)((int)$partes['expira'] + 3600)] + $partes;
        $this->assertFalse($this->confere($this->usuario(), $maisTempo, $this->agora), 'vencimento trocado');
        $outraAssinatura = ['assinatura' => str_repeat('0', 64)] + $partes;
        $this->assertFalse($this->confere($this->usuario(), $outraAssinatura, $this->agora), 'assinatura trocada');
        $outroUsuario = new Usuario(['id' => 8, 'versao_sessao' => 3], ['markClean' => true]);
        $this->assertFalse($this->confere($outroUsuario, $partes, $this->agora), 'outro usuário');
    }

    /**
     * Mesmo com a assinatura certa, vencimento além de 10 minutos não vale: se o SECURITY_SALT
     * vazar, ninguém forja um link que dure para sempre.
     */
    public function testVencimentoAlemDeDezMinutosNaoVale(): void
    {
        $partes = $this->partes(LinkDeEntrada::endereco($this->usuario(), $this->agora->addSeconds(1)));

        $this->assertFalse($this->confere($this->usuario(), $partes, $this->agora));
    }

    /**
     * Usar o link sobe a versão da sessão: o mesmo link não vale de novo.
     */
    public function testDepoisDeUsadoNaoVale(): void
    {
        $partes = $this->partes(LinkDeEntrada::endereco($this->usuario(3), $this->agora));

        $this->assertFalse($this->confere($this->usuario(4), $partes, $this->agora));
    }
}
