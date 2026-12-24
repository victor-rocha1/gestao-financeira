<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\SaldosDasContas;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Saldos da tela Contas bancárias (HU-07): calculados pelas movimentações, com o que é da mãe
 * e o que está reservado em cada conta, e o topo que soma. Valores fictícios.
 */
class SaldosDasContasTest extends TestCase
{
    use DadosDoPerfilTrait;

    private GravarLancamento $gravar;

    private int $chave = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->gravar = new GravarLancamento(new Date('2027-01-15'));
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<int, array<string, mixed>> $linhas
     */
    private function lancar(string $tipo, int $total, array $linhas, string $data = '2027-01-10'): int
    {
        return $this->gravar->criar([
            'chave_envio' => self::chave($this->chave++),
            'tipo' => $tipo,
            'data' => $data,
            'valor_total_centavos' => $total,
            'linhas' => $linhas,
        ])->id;
    }

    private function receita(string $conta, int $centavos): int
    {
        return $this->lancar('receita', $centavos, [
            ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => $centavos],
            ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -$centavos, 'competencia' => '2027-01-01'],
        ]);
    }

    private function dinheiroDaMae(int $centavos): void
    {
        $this->lancar('movimento_terceiro', $centavos, [
            ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => $centavos],
            [
                'conta_id' => $this->ids['conta_mae'],
                'valor_centavos' => -$centavos,
                'guardado_em_conta_id' => $this->ids['conta_bradesco'],
            ],
        ]);
    }

    private function reserva(string $conta, int $centavos, ?string $encerrada = null): void
    {
        $this->inserir('reservas', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $this->ids["conta_$conta"],
            'nome' => 'Reserva de exemplo ' . $this->chave++,
            'valor_centavos' => $centavos,
            'encerrada_em' => $encerrada,
        ]);
    }

    /**
     * @param array<string, mixed> $resumo
     * @return array<string, array<string, int>>
     */
    private static function porNome(array $resumo): array
    {
        $contas = [];
        foreach ($resumo['contas'] as $linha) {
            $contas[$linha['conta']->nome] = [
                'saldo' => $linha['saldo'],
                'daPessoa' => $linha['daPessoa'],
                'reservado' => $linha['reservado'],
                'seu' => $linha['seu'],
            ];
        }

        return $contas;
    }

    public function testSaldoVemDasMovimentacoes(): void
    {
        $this->receita('inter', 10000);
        $this->gravar->criar($this->despesa(3250, 'inter', 1));
        $excluido = $this->receita('inter', 5000);
        $this->gravar->excluir($excluido, 1);

        $contas = self::porNome((new SaldosDasContas())->resumo());

        $this->assertSame(6750, $contas['Conta inter']['saldo']);
        $this->assertSame(6750, $contas['Conta inter']['seu']);
        $this->assertSame(0, $contas['Conta bradesco']['saldo']);
    }

    /**
     * Inter e Bradesco (bancos) antes da carteira; pessoa e patrimônio inicial não entram na lista.
     */
    public function testSoBancosECarteiraNaListaNaOrdem(): void
    {
        $nomes = array_keys(self::porNome((new SaldosDasContas())->resumo()));

        $this->assertSame(['Conta inter', 'Conta bradesco', 'Conta carteira'], $nomes);
    }

    public function testPartesDaConta(): void
    {
        $this->receita('bradesco', 20000);
        $this->dinheiroDaMae(15000);
        $this->reserva('bradesco', 9000);
        $this->reserva('bradesco', 4000, '2027-01-12 10:00:00');

        $bradesco = self::porNome((new SaldosDasContas())->resumo())['Conta bradesco'];

        $this->assertSame(['saldo' => 35000, 'daPessoa' => 15000, 'reservado' => 9000, 'seu' => 11000], $bradesco);
    }

    public function testTopoBate(): void
    {
        $this->receita('inter', 10000);
        $this->receita('bradesco', 20000);
        $this->receita('carteira', 500);
        $this->dinheiroDaMae(15000);

        $resumo = (new SaldosDasContas())->resumo();

        $this->assertSame(45500, $resumo['total']);
        $this->assertSame(15000, $resumo['daPessoa']);
        $this->assertSame(30500, $resumo['seu']);
        $this->assertSame($resumo['total'], array_sum(array_column($resumo['contas'], 'saldo')));
        $this->assertSame($resumo['total'], $resumo['seu'] + $resumo['daPessoa']);
    }

    public function testPessoasMostramOndeEstaODinheiro(): void
    {
        $this->dinheiroDaMae(15000);

        $pessoas = (new SaldosDasContas())->resumo()['pessoas'];

        $this->assertCount(1, $pessoas);
        $this->assertSame('Conta mae', $pessoas[0]['conta']->nome);
        $this->assertSame(15000, $pessoas[0]['total']);
        $this->assertSame([['Conta bradesco', 15000]], array_map(
            fn(array $guardado): array => [$guardado['conta']->nome, $guardado['valor']],
            $pessoas[0]['guardado'],
        ));
    }

    public function testReservasComAConta(): void
    {
        $this->reserva('bradesco', 9000);
        $this->reserva('inter', 4000, '2027-01-12 10:00:00');

        $reservas = (new SaldosDasContas())->resumo()['reservas'];

        $this->assertCount(1, $reservas);
        $this->assertSame(9000, $reservas[0]['reserva']->valor_centavos);
        $this->assertSame('Conta bradesco', $reservas[0]['conta']->nome);
    }

    public function testArquivadaSaiDaListaEDosTotais(): void
    {
        $this->receita('carteira', 500);
        $this->conexao->update('contas', ['arquivada_em' => '2027-01-12 10:00:00'], ['id' => $this->ids['conta_carteira']]);

        $resumo = (new SaldosDasContas())->resumo();

        $this->assertArrayNotHasKey('Conta carteira', self::porNome($resumo));
        $this->assertSame(0, $resumo['total']);
        $this->assertSame(['Conta carteira'], array_map(fn($conta) => $conta->nome, $resumo['arquivadas']));
    }

    public function testArquivadasSoAsQueATelaCadastra(): void
    {
        // Investimento e cartão têm as telas deles: aqui, o excluído voltaria para editar e apagar.
        foreach (['investimento', 'cartao'] as $tipo) {
            $this->inserir('contas', [
                'perfil_id' => $this->ids['perfil_pessoal'],
                'tipo' => $tipo,
                'nome' => "Conta $tipo",
                'arquivada_em' => '2027-01-12 10:00:00',
            ]);
        }

        $this->assertSame([], (new SaldosDasContas())->resumo()['arquivadas']);
    }

    public function testSoOPerfilAberto(): void
    {
        PerfilAberto::definir($this->ids['perfil_vr']);

        $resumo = (new SaldosDasContas())->resumo();

        $this->assertSame(['Conta da empresa'], array_keys(self::porNome($resumo)));
        $this->assertSame([], $resumo['pessoas']);
    }

    public function testSemContasTudoZero(): void
    {
        PerfilAberto::definir($this->ids['perfil_vr']);
        $this->conexao->delete('contas', ['id' => $this->ids['conta_vr']]);

        $resumo = (new SaldosDasContas())->resumo();

        $this->assertSame([], $resumo['contas']);
        $this->assertSame([0, 0, 0], [$resumo['total'], $resumo['daPessoa'], $resumo['seu']]);
    }

    /**
     * Uma aplicação no banco dado, com o saldo e, se houver, a parte da mãe.
     */
    private function investido(?string $banco, int $centavos, int $daMae = 0, ?string $arquivada = null): void
    {
        $conta = $this->inserir('contas', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'tipo' => 'investimento',
            'nome' => 'Aplicação de exemplo ' . $this->chave,
            'banco' => $banco,
            'arquivada_em' => $arquivada,
        ]);
        $this->lancar('abertura', $centavos, array_merge(
            [
                ['conta_id' => $conta, 'valor_centavos' => $centavos],
                ['conta_id' => $this->ids['conta_patrimonio'], 'valor_centavos' => -($centavos - $daMae)],
            ],
            $daMae === 0 ? [] : [['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -$daMae, 'guardado_em_conta_id' => $conta]],
        ), '2026-12-31');
    }

    private function comBancos(): void
    {
        foreach (['inter', 'bradesco'] as $banco) {
            $this->conexao->update('contas', ['banco' => $banco], ['id' => $this->ids["conta_$banco"]]);
        }
    }

    public function testBancoSomaOQueEstaInvestidoNele(): void
    {
        $this->comBancos();
        $this->receita('inter', 10000);
        $this->dinheiroDaMae(15000);
        $this->investido('inter', 30000);
        $this->investido('inter', 5000);
        $this->investido('bradesco', 20000, 8000);
        $this->investido('bradesco', 7000, 0, '2027-01-12 10:00:00');

        $resumo = (new SaldosDasContas())->resumo();
        $bancos = [];
        foreach ($resumo['contas'] as $item) {
            $bancos[$item['conta']->nome] = [$item['noBanco'], $item['saldo'], $item['investido'], $item['investidoDaPessoa']];
        }

        // O seu, na conta ou aplicado, e o dela: tudo o que há no banco. A arquivada não conta.
        $this->assertSame([45000, 10000, 35000, 0], $bancos['Conta inter']);
        $this->assertSame([35000, 15000, 12000, 8000], $bancos['Conta bradesco']);
        $this->assertSame([0, 0, 0, 0], $bancos['Conta carteira']);
        // O saldo das contas (o do disponível) continua sem o investido.
        $this->assertSame([25000, 15000, 10000], [$resumo['total'], $resumo['daPessoa'], $resumo['seu']]);
        $this->assertSame(
            ['total' => 80000, 'investido' => 47000, 'daPessoa' => 23000, 'foraDasContas' => 0],
            $resumo['tudo'],
        );
    }

    public function testInvestidoSemContaDoBancoFicaAParte(): void
    {
        $this->comBancos();
        $this->receita('inter', 10000);
        $this->investido(null, 4000);

        $resumo = (new SaldosDasContas())->resumo();

        $this->assertSame(10000, $resumo['contas'][0]['noBanco']);
        $this->assertSame(['total' => 14000, 'investido' => 4000, 'daPessoa' => 0, 'foraDasContas' => 4000], $resumo['tudo']);
    }

    public function testDuasContasNoMesmoBancoNaoRepetemOInvestido(): void
    {
        $this->comBancos();
        $this->conexao->update('contas', ['banco' => 'inter'], ['id' => $this->ids['conta_bradesco']]);
        $this->investido('inter', 30000);

        $resumo = (new SaldosDasContas())->resumo();

        $this->assertSame([30000, 0, 0], array_column($resumo['contas'], 'investido'));
        $this->assertSame(30000, $resumo['tudo']['total']);
    }
}
