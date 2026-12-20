<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\ConferirFatura;
use Financeiro\Action\Exception\LancamentoRecusadoException;

/**
 * Conferir a fatura com o banco (HU-17): guarda o total do aplicativo do banco para mostrar a
 * diferença. Dados fictícios.
 */
class ConferirFaturaTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $cartao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->cartao = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'limite_centavos' => 100000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>|false
     */
    private function fatura(string $mes): array|false
    {
        return $this->conexao->execute('SELECT * FROM faturas WHERE cartao_id = ? AND mes = ?', [$this->cartao, $mes])->fetch('assoc');
    }

    public function testGuardaOTotalECriaAFaturaQueFalta(): void
    {
        $fatura = (new ConferirFatura())->executar($this->cartao, new Date('2027-05-01'), '1.321,00');

        $this->assertSame(132100, $fatura->total_informado_centavos);
        $linha = $this->fatura('2027-05-01');
        $this->assertSame(['132100', '2027-05-08', '2027-05-16'], [(string)$linha['total_informado_centavos'], $linha['fecha_em'], $linha['vence_em']]);
    }

    public function testCampoVazioApagaOTotal(): void
    {
        (new ConferirFatura())->executar($this->cartao, new Date('2027-05-01'), '100,00');
        (new ConferirFatura())->executar($this->cartao, new Date('2027-05-01'), ' ');

        $this->assertNull($this->fatura('2027-05-01')['total_informado_centavos']);
    }

    public function testValorInvalidoOuCartaoDeOutroPerfilSaoRecusados(): void
    {
        $contaVr = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'cartao', 'nome' => 'Cartão da empresa']);
        $cartaoVr = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $contaVr, 'limite_centavos' => 100, 'dia_fechamento' => 1, 'dia_vencimento' => 9]);

        foreach ([[$this->cartao, 'dez reais'], [$cartaoVr, '10,00']] as [$cartao, $texto]) {
            try {
                (new ConferirFatura())->executar($cartao, new Date('2027-05-01'), $texto);
                $this->fail("Aceitou $texto no cartão $cartao");
            } catch (LancamentoRecusadoException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $this->contar('faturas'));
    }
}
