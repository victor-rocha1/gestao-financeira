<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Form;

use Cake\TestSuite\TestCase;
use Financeiro\Form\SaldoDoInvestimentoForm;

/**
 * Validação do Atualizar saldo (HU-23): o saldo do banco, diferente do de agora, e a resposta
 * sobre aporte ou resgate ainda não lançado. Dados fictícios.
 */
class SaldoDoInvestimentoFormTest extends TestCase
{
    /**
     * @param array<string, mixed> $dados
     * @return array<string, string> Campo => primeira mensagem.
     */
    private function erros(array $dados): array
    {
        $form = new SaldoDoInvestimentoForm([
            'cdb.inter' => ['saldo' => 100000, 'desde' => '10 de maio'],
            'viagens.inter' => ['saldo' => 50000, 'desde' => '2 de maio'],
        ]);
        $form->validate($dados + ['categoria' => 'cdb.inter', 'saldo' => '1.056,00', 'aporte_ou_resgate' => SaldoDoInvestimentoForm::NAO]);

        return array_map(fn(array $mensagens): string => (string)reset($mensagens), $form->getErrors());
    }

    public function testSaldoDiferenteESemAporteValida(): void
    {
        $this->assertSame([], $this->erros([]));
        $this->assertSame([], $this->erros(['saldo' => '0']));
    }

    public function testEscolheUmaDasCategorias(): void
    {
        foreach (['', 'compras.inter', 'cdb'] as $chave) {
            $this->assertSame(['categoria' => 'Escolha a categoria.'], $this->erros(['categoria' => $chave]), $chave);
        }
        // O mesmo saldo é o da categoria escolhida.
        $this->assertSame([], $this->erros(['categoria' => 'viagens.inter', 'saldo' => '1.000,00']));
        $this->assertSame(
            ['saldo' => 'É o mesmo saldo de agora: não rendeu nada desde 2 de maio.'],
            $this->erros(['categoria' => 'viagens.inter', 'saldo' => '500,00']),
        );
    }

    public function testSaldoVazioOuForaDoFormato(): void
    {
        foreach (['', 'abc', '-10,00', '1,234'] as $saldo) {
            $this->assertSame(['saldo' => 'Informe o saldo do aplicativo do banco.'], $this->erros(['saldo' => $saldo]), $saldo);
        }
    }

    public function testMesmoSaldoDeAgora(): void
    {
        $this->assertSame(
            ['saldo' => 'É o mesmo saldo de agora: não rendeu nada desde 10 de maio.'],
            $this->erros(['saldo' => '1.000,00']),
        );
    }

    public function testPerguntaSeHouveAporteOuResgate(): void
    {
        $this->assertSame(
            ['aporte_ou_resgate' => 'Responda se teve aporte ou resgate que você não lançou.'],
            $this->erros(['aporte_ou_resgate' => '']),
        );
        $this->assertSame(
            ['aporte_ou_resgate' => 'Responda se teve aporte ou resgate que você não lançou.'],
            $this->erros(['aporte_ou_resgate' => 'talvez']),
        );
    }

    public function testComAporteOuResgateSemLancarPedeParaLancarAntes(): void
    {
        $this->assertSame(
            ['aporte_ou_resgate' => 'Lance o aporte ou o resgate antes: senão ele entra como rendimento.'],
            $this->erros(['aporte_ou_resgate' => SaldoDoInvestimentoForm::SIM]),
        );
    }

    public function testSaldoEmCentavos(): void
    {
        $this->assertSame(105600, SaldoDoInvestimentoForm::centavos(['saldo' => '1.056,00']));
    }
}
