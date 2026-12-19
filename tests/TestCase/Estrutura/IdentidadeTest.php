<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use Cake\Core\Configure;
use PHPUnit\Framework\TestCase;

/**
 * Nomes do sistema, da empresa e dos perfis ficam em config/identidade.php.
 */
class IdentidadeTest extends TestCase
{
    public function testDefineOsNomes(): void
    {
        $this->assertSame(
            [
                'sistema' => 'VR Finanças',
                'empresa' => ['nome' => 'VR', 'logo' => 'img/logo-vr.svg'],
                'pessoal' => ['nome' => 'Pessoal', 'foto' => null],
            ],
            array_diff_key(Configure::read('identidade'), ['perfis' => true]),
        );
    }

    public function testPerfisPorCodigoComOsMesmosNomes(): void
    {
        $this->assertSame(
            [
                'pessoal' => [
                    'nome' => Configure::read('identidade.pessoal.nome'),
                    'imagem' => Configure::read('identidade.pessoal.foto'),
                    'descricao' => 'Suas finanças',
                ],
                'vr' => [
                    'nome' => Configure::read('identidade.empresa.nome'),
                    'imagem' => Configure::read('identidade.empresa.logo'),
                    'descricao' => 'Finanças da empresa',
                ],
            ],
            Configure::read('identidade.perfis'),
        );
    }
}
