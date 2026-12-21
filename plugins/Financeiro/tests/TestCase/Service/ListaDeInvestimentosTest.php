<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Os números dos investimentos (HU-22): saldo, aplicado, rendeu, por banco, a evolução do ano
 * e os registros. Hoje é 14 de maio de 2027. Dados fictícios.
 */
class ListaDeInvestimentosTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private GravarLancamento $gravar;

    private int $envio = 40;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->ids['rendimentos'] = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos']);
        $this->ids['objetivo'] = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'objetivo', 'nome' => 'Objetivo de exemplo']);
        $this->gravar = new GravarLancamento(new Date(self::HOJE));
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array{int, int} O investimento e a conta dele.
     */
    private function investimento(string $nome, ?string $banco, array $extra = []): array
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => $nome, 'banco' => $banco] + array_intersect_key($extra, ['arquivada_em' => 1]));
        $id = $this->inserir('investimentos', array_diff_key($extra, ['arquivada_em' => 1]) + [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'objetivo_id' => $this->ids['objetivo'],
            'tipo' => 'cdb',
            'resgate' => 'no_dia',
        ]);

        return [$id, $conta];
    }

    private function aporte(int $conta, int $centavos, string $data, string $origem = 'inter'): void
    {
        $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => $data,
            'valor_total_centavos' => abs($centavos),
            'linhas' => [
                ['conta_id' => $this->ids["conta_$origem"], 'valor_centavos' => -$centavos],
                ['conta_id' => $conta, 'valor_centavos' => $centavos],
            ],
        ]);
    }

    private function rendimento(int $conta, int $centavos, string $data): void
    {
        $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'rendimento',
            'data' => $data,
            'valor_total_centavos' => abs($centavos),
            'linhas' => [
                ['conta_id' => $conta, 'valor_centavos' => $centavos],
                ['categoria_id' => $this->ids['rendimentos'], 'valor_centavos' => -$centavos, 'competencia' => substr($data, 0, 8) . '01'],
            ],
        ]);
    }

    public function testSemInvestimentoTudoZero(): void
    {
        $resumo = (new ListaDeInvestimentos())->resumo(new Date(self::HOJE));

        $this->assertSame([0, 0, 0, null, []], [$resumo['saldo'], $resumo['aplicado'], $resumo['rendeu'], $resumo['ultimoSaldo'], $resumo['bancos']]);
        $this->assertSame([0, 0, 0, 0, 0], array_column($resumo['evolucao'], 'valor'));
    }

    public function testSaldoAplicadoERendeuPorBanco(): void
    {
        [, $reserva] = $this->investimento('Reserva de exemplo', 'inter');
        [, $fundo] = $this->investimento('Fundo de exemplo', null, ['aplicado_inicial_centavos' => 20000]);
        [, $bradesco] = $this->investimento('Aplicação no Bradesco', 'bradesco');
        $this->aporte($reserva, 100000, '2027-01-10');
        $this->rendimento($reserva, 1500, '2027-03-31');
        $this->aporte($reserva, 50000, '2027-04-02');
        $this->rendimento($reserva, -200, '2027-05-10');
        $this->aporte($bradesco, 30000, '2027-02-01', 'bradesco');
        $this->aporte($fundo, 10000, '2027-05-01');

        $resumo = (new ListaDeInvestimentos())->resumo(new Date(self::HOJE));

        $this->assertSame(191300, $resumo['saldo']);
        $this->assertSame(210000, $resumo['aplicado']);
        $this->assertSame(-18700, $resumo['rendeu']);
        $this->assertSame('2027-05-10', $resumo['ultimoSaldo']?->format('Y-m-d'));
        $this->assertSame(['inter', 'bradesco', null], array_column($resumo['bancos'], 'banco'));
        $this->assertSame([151300, 30000, 10000], array_column($resumo['bancos'], 'total'));
        $inter = $resumo['bancos'][0]['itens'][0];
        $this->assertSame([151300, 150000, 1300], [$inter['saldo'], $inter['aplicado'], $inter['rendeu']]);
        $fundoNumeros = $resumo['bancos'][2]['itens'][0];
        $this->assertSame([10000, 30000, -20000], [$fundoNumeros['saldo'], $fundoNumeros['aplicado'], $fundoNumeros['rendeu']]);
        $this->assertSame(['2027-01-01', '2027-02-01', '2027-03-01', '2027-04-01', '2027-05-01'], array_map(fn($mes) => $mes['mes']->format('Y-m-d'), $resumo['evolucao']));
        $this->assertSame([100000, 130000, 131500, 181500, 191300], array_column($resumo['evolucao'], 'valor'));
    }

    private function resgate(int $conta, int $centavos, string $data): void
    {
        $this->gravar->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'resgate',
            'data' => $data,
            'valor_total_centavos' => $centavos,
            'linhas' => [
                ['conta_id' => $conta, 'valor_centavos' => -$centavos],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => $centavos],
            ],
        ]);
    }

    /**
     * O resgate leva junto a parte do rendimento: o aplicado cai na proporção do saldo (HU-24).
     */
    public function testResgateReduzOAplicadoNaProporcaoDoSaldo(): void
    {
        [$parcial, $conta] = $this->investimento('Resgate parcial', 'inter');
        $this->aporte($conta, 100000, '2027-01-10');
        $this->rendimento($conta, 20000, '2027-03-31');
        $this->resgate($conta, 60000, '2027-04-10');
        [$total, $outra] = $this->investimento('Resgate total', 'inter');
        $this->aporte($outra, 100000, '2027-01-10');
        $this->rendimento($outra, 20000, '2027-03-31');
        $this->resgate($outra, 120000, '2027-04-10');
        // Dado estranho (saldo negativo): não quebra a tela.
        [$negativa, $terceira] = $this->investimento('Sem saldo', 'inter');
        $this->resgate($terceira, 5000, '2027-04-10');

        $numeros = function (int $id): array {
            $detalhe = (new ListaDeInvestimentos())->detalhe($id, new Date(self::HOJE));

            return [$detalhe['saldo'], $detalhe['aplicado'], $detalhe['rendeu']];
        };
        $this->assertSame([60000, 50000, 10000], $numeros($parcial));
        $this->assertSame([0, 0, 0], $numeros($total));
        $this->assertSame([-5000, 0, -5000], $numeros($negativa));
    }

    public function testAberturaContaComoAplicadoSoSemOAplicadoInformado(): void
    {
        [, $semAplicado] = $this->investimento('Aplicação antiga', 'inter');
        [, $comAplicado] = $this->investimento('Aplicação antiga com aplicado', 'inter', ['aplicado_inicial_centavos' => 90000]);
        foreach ([$semAplicado, $comAplicado] as $conta) {
            $this->gravar->criar([
                'chave_envio' => self::chave($this->envio++),
                'tipo' => 'abertura',
                'data' => '2026-12-31',
                'valor_total_centavos' => 100000,
                'linhas' => [
                    ['conta_id' => $conta, 'valor_centavos' => 100000],
                    ['conta_id' => $this->ids['conta_patrimonio'], 'valor_centavos' => -100000],
                ],
            ]);
        }

        $itens = (new ListaDeInvestimentos())->ativos();

        $this->assertSame([[100000, 100000, 0], [100000, 90000, 10000]], array_map(fn($item) => [$item['saldo'], $item['aplicado'], $item['rendeu']], $itens));
    }

    public function testArquivadoExcluidoEExcluidoFicamFora(): void
    {
        [, $ativo] = $this->investimento('Aplicação ativa', 'inter');
        $this->investimento('Aplicação arquivada', 'inter', ['arquivada_em' => '2027-04-01 10:00:00']);
        $this->investimento('Aplicação excluída', 'inter', ['excluida_em' => '2027-04-01 10:00:00']);
        $this->aporte($ativo, 1000, '2027-05-02');
        $excluido = $this->gravar->criar([
            'chave_envio' => self::chave(99),
            'tipo' => 'aporte',
            'data' => '2027-05-03',
            'valor_total_centavos' => 500,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -500],
                ['conta_id' => $ativo, 'valor_centavos' => 500],
            ],
        ]);
        $this->gravar->excluir($excluido->id, $excluido->versao);
        $lista = new ListaDeInvestimentos();

        $resumo = $lista->resumo(new Date(self::HOJE));

        $this->assertSame(1000, $resumo['saldo']);
        $this->assertSame(['Aplicação ativa'], array_map(fn($item) => $item['investimento']->conta->nome, $resumo['bancos'][0]['itens']));
        $this->assertSame(['Aplicação arquivada'], array_map(fn($item) => $item['investimento']->conta->nome, $lista->arquivados()));
    }

    public function testAtualizaveisJuntamPorCategoriaEBanco(): void
    {
        [$casa, $conta] = $this->investimento('Casa no Inter', 'inter', ['tipo' => 'casa_ou_carro']);
        $this->aporte($conta, 100000, '2027-01-10');
        $this->rendimento($conta, 1500, '2027-03-31');
        $this->aporte($conta, 20000, '2027-04-05');
        [$outraCasa, $outra] = $this->investimento('Outra casa no Inter', 'inter', ['tipo' => 'casa_ou_carro']);
        $this->aporte($outra, 30000, '2027-02-03');
        [$viagemBradesco, $bradesco] = $this->investimento('Viagem no Bradesco', 'bradesco', ['tipo' => 'viagens']);
        $this->aporte($bradesco, 5000, '2027-01-02', 'bradesco');
        [$viagemInter, $inter] = $this->investimento('Viagem no Inter', 'inter', ['tipo' => 'viagens']);
        $this->aporte($inter, 1000, '2027-05-01');
        $this->investimento('Sem dinheiro', 'inter', ['tipo' => 'compras']);
        [, $arquivada] = $this->investimento('Arquivada', 'inter', ['tipo' => 'cripto', 'arquivada_em' => '2027-04-01 10:00:00']);
        $this->aporte($arquivada, 5000, '2027-01-02');

        $atualizaveis = (new ListaDeInvestimentos())->atualizaveis();

        $this->assertSame(['casa_ou_carro.inter', 'viagens.inter', 'viagens.bradesco'], array_keys($atualizaveis));
        $this->assertSame(
            ['Casa ou carro', 151500, '2027-03-31', [$casa => 121500, $outraCasa => 30000]],
            [
                $atualizaveis['casa_ou_carro.inter']['nome'],
                $atualizaveis['casa_ou_carro.inter']['saldo'],
                $atualizaveis['casa_ou_carro.inter']['desde']->format('Y-m-d'),
                $atualizaveis['casa_ou_carro.inter']['aplicacoes'],
            ],
        );
        $this->assertSame(['Viagens (Inter)', 1000, '2027-05-01', [$viagemInter => 1000]], [
            $atualizaveis['viagens.inter']['nome'],
            $atualizaveis['viagens.inter']['saldo'],
            $atualizaveis['viagens.inter']['desde']->format('Y-m-d'),
            $atualizaveis['viagens.inter']['aplicacoes'],
        ]);
        $this->assertSame(['Viagens (Bradesco)', [$viagemBradesco => 5000]], [
            $atualizaveis['viagens.bradesco']['nome'],
            $atualizaveis['viagens.bradesco']['aplicacoes'],
        ]);
    }

    public function testDetalheComOsRegistrosDoMaisNovoParaOMaisAntigo(): void
    {
        [$id, $conta] = $this->investimento('Reserva de exemplo', 'inter');
        $this->aporte($conta, 100000, '2027-01-10');
        $this->rendimento($conta, 1500, '2027-03-31');
        $this->aporte($conta, 50000, '2027-04-02', 'bradesco');

        $detalhe = (new ListaDeInvestimentos())->detalhe($id, new Date(self::HOJE));

        $this->assertSame([151500, 150000, 1500], [$detalhe['saldo'], $detalhe['aplicado'], $detalhe['rendeu']]);
        $this->assertSame(
            [
                ['aporte', '2027-04-02', 50000, 151500, 'Conta bradesco'],
                ['rendimento', '2027-03-31', 1500, 101500, null],
                ['aporte', '2027-01-10', 100000, 100000, 'Conta inter'],
            ],
            array_map(fn($registro) => [
                $registro['tipo'],
                $registro['data']->format('Y-m-d'),
                $registro['valor'],
                $registro['saldo'],
                $registro['outraConta'],
            ], $detalhe['registros']),
        );
        $this->assertSame([100000, 100000, 101500, 151500, 151500], array_column($detalhe['evolucao'], 'valor'));
    }

    public function testDetalheDeExcluidoOuDeOutroPerfilNaoAparece(): void
    {
        [$excluido] = $this->investimento('Aplicação excluída', 'inter', ['excluida_em' => '2027-04-01 10:00:00']);
        $contaVr = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'investimento', 'nome' => 'Aplicação da empresa']);
        $doVr = $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_vr'], 'conta_id' => $contaVr, 'tipo' => 'cdb', 'resgate' => 'no_dia']);

        foreach ([$excluido, $doVr] as $id) {
            try {
                (new ListaDeInvestimentos())->detalhe($id, new Date(self::HOJE));
                $this->fail("Deveria dar 404: $id");
            } catch (RecordNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
