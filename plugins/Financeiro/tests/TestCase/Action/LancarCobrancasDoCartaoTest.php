<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\CadastrarCartao;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCobrancasDoCartao;
use Financeiro\Action\PagarConta;
use Financeiro\Service\ChecklistDoMes;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Test\TestCase\Service\ChecklistDeExemploTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;

/**
 * A conta fixa e a assinatura cadastradas num cartão entram sozinhas na fatura, no dia da
 * cobrança (HU-31). Hoje é 14 de maio de 2027; o cartão fecha dia 8. Valores fictícios.
 */
class LancarCobrancasDoCartaoTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->contaDoCartao();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $campos
     */
    private function noCartao(string $nome, int $dia, array $campos = []): int
    {
        return $this->recorrencia($nome, $campos['tipo'] ?? 'assinatura', $campos + [
            'conta_id' => $this->contaDoCartao(),
            'dia_vencimento' => $dia,
            'valor_centavos' => 3000,
            'created_at' => '2027-05-02 09:00:00',
        ]);
    }

    /**
     * @return list<string>
     */
    private function cobrar(string $hoje = '2027-05-14'): array
    {
        return array_column((new LancarCobrancasDoCartao(new GravarLancamento(new Date($hoje)), new Date($hoje)))->executar(), 'nome');
    }

    private function fatura(string $mes): int
    {
        $cartao = $this->getTableLocator()->get('Financeiro.Cartoes')->get($this->cartao);

        return (new FaturasDoCartao())->fatura($cartao, new Date($mes), new Date('2027-05-14'))['total'];
    }

    public function testEntraNaFaturaNoDiaDaCobrancaUmaVezSo(): void
    {
        $this->noCartao('Filmes', 5);
        $this->noCartao('Música', 10, ['tipo' => 'conta_fixa', 'valor_centavos' => 2000]);
        $this->noCartao('Jogos', 20);

        $this->assertSame(['Filmes', 'Música'], $this->cobrar());
        $this->assertSame([], $this->cobrar());

        // Antes do fechamento, na fatura de maio; depois, na de junho. O dinheiro da conta não muda.
        $this->assertSame([3000, 2000], [$this->fatura('2027-05-01'), $this->fatura('2027-06-01')]);
        $this->assertSame(0, $this->saldo('inter'));
        $datas = $this->conexao->execute("SELECT data FROM lancamentos WHERE tipo = 'compra_cartao' ORDER BY data")->fetchAll('num');
        $this->assertSame([['2027-05-05'], ['2027-05-10']], $datas);
        $leitura = (new ContasAPagarDoMes())->ler(new Date('2027-05-14'));
        $this->assertSame(['Jogos'], array_column($leitura['pendentes'], 'nome'));
        $checklist = (new ChecklistDoMes(new Date('2027-05-14')))->ler(new Date('2027-05-01'));
        $this->assertSame([true, false], array_column($checklist['assinaturas'], 'paga'));
    }

    public function testDesfeitaNaoVoltaSozinha(): void
    {
        $this->noCartao('Filmes', 5);
        $this->cobrar();
        $this->excluir((int)$this->conexao->execute('SELECT id FROM lancamentos')->fetchColumn(0));

        $this->assertSame([], $this->cobrar());
        $this->assertSame(['Filmes'], array_column((new ContasAPagarDoMes())->ler(new Date('2027-05-14'))['pendentes'], 'nome'));
    }

    public function testLancadaAMaoNaoRepete(): void
    {
        $this->noCartao('Filmes', 5);
        $this->compra($this->ids['categoria_refeicao'], 2990, '2027-05-04');

        $this->assertSame([], $this->cobrar());
        $this->assertSame(1, $this->contar('lancamentos'));
    }

    public function testSoDoMesDoCadastroEmDianteEOsMesesQuePassaramSemAbrir(): void
    {
        $this->noCartao('Filmes', 5, ['created_at' => '2027-04-20 09:00:00', 'inicia_em' => '2027-01-01']);

        $this->assertSame(['Filmes', 'Filmes'], $this->cobrar());

        $datas = $this->conexao->execute('SELECT data FROM lancamentos ORDER BY data')->fetchAll('num');
        $this->assertSame([['2027-04-05'], ['2027-05-05']], $datas);
    }

    public function testForaDoCartaoArquivadaOuEncerradaNaoEntra(): void
    {
        $this->recorrencia('Internet', 'conta_fixa', ['conta_id' => $this->ids['conta_inter'], 'dia_vencimento' => 5, 'created_at' => '2027-05-02 09:00:00']);
        $this->noCartao('Encerrada', 5, ['termina_em' => '2027-04-01']);
        $this->assertSame([], $this->cobrar());

        $this->noCartao('Filmes', 5);
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-10 10:00:00'], ['id' => $this->contaDoCartao()]);
        $this->assertSame([], $this->cobrar());
        $this->assertSame(0, $this->contar('lancamentos'));
    }

    public function testComACategoriaArquivadaFicaEmContasAPagar(): void
    {
        $this->noCartao('Filmes', 5);
        $this->conexao->update('categorias', ['arquivada_em' => '2027-05-03 10:00:00'], ['id' => $this->ids['categoria_refeicao']]);

        $this->assertSame([], $this->cobrar());
        $this->assertSame(0, $this->contar('lancamentos'));
        $this->assertSame(['Filmes'], array_column((new ContasAPagarDoMes())->ler(new Date('2027-05-14'))['pendentes'], 'nome'));
    }

    public function testCompraMaiorNaMesmaCategoriaNaoImpedeACobranca(): void
    {
        $this->noCartao('Filmes', 5);
        $this->compra($this->ids['categoria_refeicao'], 4501, '2027-05-04');

        $this->assertSame(['Filmes'], $this->cobrar());
        $this->assertSame(7501, $this->fatura('2027-05-01'));
    }

    public function testNaoEntraNaFaturaFechadaEJaPaga(): void
    {
        $this->compra($this->ids['categoria_refeicao'], 1000, '2027-05-04');
        $this->pagarFatura(1000, '2027-05-12');
        $this->noCartao('Filmes', 5);

        $this->assertSame([], $this->cobrar());
        $this->assertSame(1000, $this->fatura('2027-05-01'));
        $this->assertSame(['Filmes'], array_column((new ContasAPagarDoMes())->ler(new Date('2027-05-14'))['pendentes'], 'nome'));
    }

    public function testEntraNaFaturaAbertaMesmoPagaAdiantada(): void
    {
        $this->compra($this->ids['categoria_refeicao'], 1000, '2027-05-04');
        $this->pagarFatura(1000, '2027-05-04');
        $this->noCartao('Filmes', 5);

        $this->assertSame(['Filmes'], $this->cobrar('2027-05-06'));
        $this->assertSame(4000, $this->fatura('2027-05-01'));
    }

    private function pagarFatura(int $centavos, string $data): void
    {
        $fatura = (int)$this->conexao->execute('SELECT fatura_id FROM linhas_lancamento WHERE fatura_id IS NOT NULL')->fetchColumn(0);
        (new GravarLancamento(new Date('2027-05-14')))->criar([
            'chave_envio' => self::chave(950),
            'tipo' => 'pagamento_fatura',
            'data' => new Date($data),
            'descricao' => null,
            'valor_total_centavos' => $centavos,
            'parcelas' => 1,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -$centavos],
                ['conta_id' => $this->contaDoCartao(), 'valor_centavos' => $centavos, 'fatura_id' => $fatura],
            ],
        ]);
    }

    public function testJaPagueiNoCartaoVaiParaAFaturaENaoSaiDoBanco(): void
    {
        $filmes = $this->noCartao('Filmes', 20);
        $hoje = new Date('2027-05-14');
        $this->assertSame('Cartão de exemplo', (new ContasAPagarDoMes())->ler($hoje)['pendentes'][0]['no_cartao']);

        $lancamento = (new PagarConta(new GravarLancamento($hoje), $hoje))->pagar($filmes, [
            'conta_id' => $this->contaDoCartao(),
            'data' => $hoje,
            'chave_envio' => self::chave(900),
        ]);

        $this->assertSame('compra_cartao', $lancamento->tipo);
        $this->assertSame([3000, 0], [$this->fatura('2027-06-01'), $this->saldo('inter')]);
        $this->assertSame([], (new ContasAPagarDoMes())->ler($hoje)['pendentes']);
    }

    public function testMetaDaFaturaNoCadastroDoCartao(): void
    {
        $cadastrar = new CadastrarCartao();
        $dados = ['nome' => 'Cartão novo', 'banco' => '', 'limite' => '1.500,00', 'dia_fechamento' => '1', 'dia_vencimento' => '9', 'conta_pagamento_id' => (string)$this->ids['conta_inter']];
        $cartao = $cadastrar->criar($dados + ['meta' => '700,00']);
        $meta = fn(): ?int => $cadastrar->buscar($cartao->id)->meta_fatura_centavos;

        $this->assertSame(70000, $meta());
        // Sem o campo (a Abertura não o mostra), a meta fica; vazio tira; texto inválido avisa.
        $cadastrar->editar($cartao->id, $dados);
        $this->assertSame(70000, $meta());
        $this->assertArrayHasKey('meta', $cadastrar->editar($cartao->id, $dados + ['meta' => 'dez'])->getErrors());
        $this->assertSame(70000, $meta());
        $cadastrar->editar($cartao->id, $dados + ['meta' => '']);
        $this->assertNull($meta());
    }
}
