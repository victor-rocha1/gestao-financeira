<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\EditarCompraNoCartao;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\PagarFatura;
use Financeiro\Model\Entity\Lancamento;

/**
 * Editar e excluir uma compra no cartão (HU-20). Só as parcelas em faturas abertas mudam; as de
 * faturas fechadas ou pagas ficam travadas. Cartão de exemplo: fecha dia 8, vence dia 16. Hoje
 * é 14/05/2027, então a fatura aberta é a de junho e as de fevereiro a maio estão fechadas.
 * Dados fictícios.
 */
class EditarCompraNoCartaoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private int $cartao;

    private int $contaDoCartao;

    private int $outraCategoria;

    private int $envios = 40;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->contaDoCartao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $this->contaDoCartao,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 900000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
        $this->outraCategoria = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Coisas de casa']);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date(self::HOJE), $this->ids['usuario']);
    }

    private function acao(): EditarCompraNoCartao
    {
        return new EditarCompraNoCartao($this->gravar(), new Date(self::HOJE));
    }

    /**
     * 6x de R$ 100,00 em 20/01: faturas de fevereiro a julho; fevereiro a maio travadas.
     */
    private function comprar(string $data = '2027-01-20', int $parcelas = 6, int $valor = 60000): Lancamento
    {
        return (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => $valor,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => 'Geladeira',
            'chave_envio' => self::chave(++$this->envios),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(Lancamento $compra, array $troca = []): array
    {
        return $troca + [
            'valor_centavos' => $compra->valor_total_centavos,
            'parcelas' => $compra->parcelas,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'descricao' => 'Geladeira',
        ];
    }

    /**
     * Cada parcela: [parcela, categoria, valor, competência, fatura].
     *
     * @return list<array{0: string|null, 1: string, 2: string, 3: string, 4: string}>
     */
    private function parcelas(int $lancamento): array
    {
        $linhas = $this->conexao->execute(
            'SELECT c.parcela, c.categoria_id, c.valor_centavos, c.competencia, f.mes AS fatura
             FROM linhas_lancamento c
             JOIN linhas_lancamento k ON k.lancamento_id = c.lancamento_id AND k.categoria_id IS NULL
                AND (k.parcela = c.parcela OR (k.parcela IS NULL AND c.parcela IS NULL))
             JOIN faturas f ON f.id = k.fatura_id
             WHERE c.lancamento_id = ? AND c.categoria_id IS NOT NULL AND k.valor_centavos = -c.valor_centavos
             ORDER BY c.parcela',
            [$lancamento],
        )->fetchAll('num');

        return array_map(fn(array $linha): array => array_map(fn($valor): ?string => $valor === null ? null : (string)$valor, $linha), $linhas);
    }

    private function quantasLinhas(int $lancamento): int
    {
        return (int)$this->conexao->execute('SELECT COUNT(*) FROM linhas_lancamento WHERE lancamento_id = ?', [$lancamento])->fetchColumn(0);
    }

    public function testMudaSoAsParcelasDeFaturasAbertas(): void
    {
        $compra = $this->comprar();
        $refeicao = (string)$this->ids['categoria_refeicao'];

        $editada = $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, ['valor_centavos' => 64000]));

        $this->assertSame(64000, $editada->valor_total_centavos);
        $this->assertSame(6, $editada->parcelas);
        $this->assertSame([
            ['1', $refeicao, '10000', '2027-01-01', '2027-02-01'],
            ['2', $refeicao, '10000', '2027-02-01', '2027-03-01'],
            ['3', $refeicao, '10000', '2027-03-01', '2027-04-01'],
            ['4', $refeicao, '10000', '2027-04-01', '2027-05-01'],
            ['5', $refeicao, '12000', '2027-05-01', '2027-06-01'],
            ['6', $refeicao, '12000', '2027-06-01', '2027-07-01'],
        ], $this->parcelas($compra->id));
    }

    public function testMaisParcelasContinuamDepoisDaUltimaTravada(): void
    {
        $compra = $this->comprar();

        $editada = $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, ['parcelas' => 8]));

        $this->assertSame(8, $editada->parcelas);
        $this->assertSame(60000, $editada->valor_total_centavos);
        $resumo = array_map(fn(array $parcela): array => [$parcela[0], $parcela[2], $parcela[4]], $this->parcelas($compra->id));
        $this->assertSame([
            ['1', '10000', '2027-02-01'], ['2', '10000', '2027-03-01'], ['3', '10000', '2027-04-01'], ['4', '10000', '2027-05-01'],
            ['5', '5000', '2027-06-01'], ['6', '5000', '2027-07-01'], ['7', '5000', '2027-08-01'], ['8', '5000', '2027-09-01'],
        ], $resumo);
    }

    public function testCategoriaEDescricaoMudamEmTodas(): void
    {
        $compra = $this->comprar();

        $editada = $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, [
            'categoria_id' => $this->outraCategoria,
            'descricao' => 'Geladeira da cozinha',
        ]));

        $this->assertSame('Geladeira da cozinha', $editada->descricao);
        $parcelas = $this->parcelas($compra->id);
        $this->assertCount(6, $parcelas);
        $this->assertSame(array_fill(0, 6, (string)$this->outraCategoria), array_column($parcelas, 1));
        $this->assertSame(array_fill(0, 6, '10000'), array_column($parcelas, 2));
    }

    public function testAVistaEmFaturaAbertaViraParcelada(): void
    {
        $compra = $this->comprar('2027-05-14', 1, 30000);

        $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, ['parcelas' => 3]));

        $resumo = array_map(fn(array $parcela): array => [$parcela[0], $parcela[2], $parcela[3], $parcela[4]], $this->parcelas($compra->id));
        $this->assertSame([
            ['1', '10000', '2027-05-01', '2027-06-01'],
            ['2', '10000', '2027-06-01', '2027-07-01'],
            ['3', '10000', '2027-07-01', '2027-08-01'],
        ], $resumo);
    }

    public function testDesfazerVoltaComoEstava(): void
    {
        $compra = $this->comprar();
        $antes = $this->parcelas($compra->id);
        $editada = $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, [
            'valor_centavos' => 64000,
            'parcelas' => 8,
            'categoria_id' => $this->outraCategoria,
        ]));

        $desfeita = $this->gravar()->desfazerEdicao($compra->id, $editada->versao);

        $this->assertSame(60000, $desfeita->valor_total_centavos);
        $this->assertSame(6, $desfeita->parcelas);
        $this->assertSame($antes, $this->parcelas($compra->id));
    }

    public function testExcluirTiraSoAsParcelasAindaNaoFechadas(): void
    {
        $compra = $this->comprar();

        $resultado = $this->acao()->excluir($compra->id, $compra->versao);

        $this->assertNull($resultado->deleted_at);
        $this->assertSame(40000, $resultado->valor_total_centavos);
        $this->assertSame(4, $resultado->parcelas);
        $this->assertSame(['2027-02-01', '2027-03-01', '2027-04-01', '2027-05-01'], array_column($this->parcelas($compra->id), 4));
        $this->assertSame(8, $this->quantasLinhas($compra->id));

        $this->gravar()->desfazerEdicao($compra->id, $resultado->versao);
        $this->assertSame(12, $this->quantasLinhas($compra->id));
    }

    public function testExcluirSemParcelaTravadaExcluiACompra(): void
    {
        $compra = $this->comprar('2027-05-14', 3, 30000);

        $resultado = $this->acao()->excluir($compra->id, $compra->versao);

        $this->assertNotNull($resultado->deleted_at);
        $this->gravar()->restaurar($compra->id, $resultado->versao);
        $this->assertSame(6, $this->quantasLinhas($compra->id));
    }

    public function testExcluirComUmaTravadaMantemAParcelaNumerada(): void
    {
        // 3x em 20/04: maio (fechada), junho e julho.
        $compra = $this->comprar('2027-04-20', 3, 30000);

        $resultado = $this->acao()->excluir($compra->id, $compra->versao);

        $this->assertSame(1, $resultado->parcelas);
        $this->assertSame([['1', (string)$this->ids['categoria_refeicao'], '10000', '2027-04-01', '2027-05-01']], $this->parcelas($compra->id));
    }

    public function testParcelaDeFaturaAbertaJaPagaFicaTravada(): void
    {
        // 3x em 14/05: junho (aberta), julho e agosto. Junho recebe um pagamento adiantado.
        $compra = $this->comprar('2027-05-14', 3, 30000);
        (new PagarFatura($this->gravar()))->executar($this->cartao, new Date('2027-06-01'), [
            'valor_centavos' => 2000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave(++$this->envios),
        ]);

        $resultado = $this->acao()->excluir($compra->id, $compra->versao);

        $this->assertSame(1, $resultado->parcelas);
        $this->assertSame(['2027-06-01'], array_column($this->parcelas($compra->id), 4));
    }

    public function testParcelasFicamNaFaturaGravadaMesmoComOCicloMudado(): void
    {
        // 3x em 14/05 com fechamento no dia 8: junho, julho e agosto. Depois o fechamento vai
        // para o dia 20, que poria a compra de 14/05 na fatura de maio.
        $compra = $this->comprar('2027-05-14', 3, 30000);
        $this->conexao->execute('UPDATE cartoes SET dia_fechamento = 20, dia_vencimento = 28 WHERE id = ?', [$this->cartao]);

        $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, ['descricao' => 'Geladeira nova', 'parcelas' => 4, 'valor_centavos' => 40000]));

        $this->assertSame(['2027-06-01', '2027-07-01', '2027-08-01', '2027-09-01'], array_column($this->parcelas($compra->id), 4));
    }

    public function testRecusas(): void
    {
        $compra = $this->comprar();
        $recusas = [
            'Escolha pelo menos 5 parcelas: 4 já estão em faturas fechadas.' => ['parcelas' => 4],
            'O valor total precisa passar de R$ 400,00, que já estão em faturas fechadas.' => ['valor_centavos' => 40001],
        ];
        foreach ($recusas as $mensagem => $troca) {
            try {
                $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, $troca));
                $this->fail("Deveria recusar: $mensagem");
            } catch (LancamentoRecusadoException $recusa) {
                $this->assertSame($mensagem, $recusa->getMessage());
            }
        }

        $antiga = $this->comprar('2027-01-05', 2, 20000);
        foreach (['editar' => fn() => $this->acao()->editar($antiga->id, $antiga->versao, $this->dados($antiga, ['valor_centavos' => 30000])), 'excluir' => fn() => $this->acao()->excluir($antiga->id, $antiga->versao)] as $operacao => $chamar) {
            try {
                $chamar();
                $this->fail("Deveria recusar: $operacao");
            } catch (LancamentoRecusadoException $recusa) {
                $this->assertSame('Todas as parcelas estão em faturas fechadas: só a categoria e a descrição mudam.', $recusa->getMessage());
            }
        }

        $gasto = $this->gravar()->criar($this->despesa(5000, 'inter', 99));
        try {
            $this->acao()->editar($gasto->id, $gasto->versao, $this->dados($compra));
            $this->fail('Deveria recusar o gasto que não é do cartão.');
        } catch (LancamentoRecusadoException $recusa) {
            $this->assertSame('Compra no cartão não encontrada.', $recusa->getMessage());
        }
        $this->assertSame([], array_diff(array_column($this->parcelas($compra->id), 2), ['10000']));
    }

    private function comprarDividida(): Lancamento
    {
        return (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => 60000,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => 6,
            'data' => new Date('2027-01-20'),
            'descricao' => 'Geladeira',
            'pessoa_id' => $this->ids['conta_mae'],
            'parte_centavos' => 12000,
            'chave_envio' => self::chave(++$this->envios),
        ]);
    }

    private function daCategoria(int $lancamento): int
    {
        return (int)$this->conexao->execute('SELECT SUM(valor_centavos) FROM linhas_lancamento WHERE lancamento_id = ? AND categoria_id IS NOT NULL', [$lancamento])->fetchColumn(0);
    }

    /**
     * HU-36 (A3): editar a compra dividida mantém a parte da mãe.
     */
    public function testEditarCompraDivididaMantemAParteDela(): void
    {
        $compra = $this->comprarDividida();

        $this->acao()->editar($compra->id, $compra->versao, $this->dados($compra, ['valor_centavos' => 64000]));

        $this->assertSame(12000, $this->saldo('mae'));
        $this->assertSame(52000, $this->daCategoria($compra->id));
    }

    /**
     * Excluir o que falta de uma compra dividida: a parte dela diminui na mesma proporção.
     */
    public function testExcluirOQueFaltaDiminuiAParteDela(): void
    {
        $compra = $this->comprarDividida();

        $this->acao()->excluir($compra->id, $compra->versao);

        // Ficam 4 de 6 parcelas (R$ 400,00): a parte dela vai de R$ 120,00 para R$ 80,00.
        $this->assertSame(8000, $this->saldo('mae'));
        $this->assertSame(32000, $this->daCategoria($compra->id));
    }

    /**
     * @param list<\Cake\I18n\Date> $meses
     * @return list<string>
     */
    private static function meses(array $meses): array
    {
        return array_map(fn(Date $mes): string => $mes->format('Y-m'), $meses);
    }

    public function testMoverLevaAsParcelasSoltasJuntas(): void
    {
        $compra = $this->comprar();
        $refeicao = (string)$this->ids['categoria_refeicao'];
        // A primeira que se move (4) está em maio: a fatura fechou, mas não foi paga.
        $this->assertSame(['2027-06', '2027-07', '2027-08'], self::meses($this->acao()->destinos($compra->id)));

        $this->acao()->mover($compra->id, $compra->versao, new Date('2027-07-01'));

        $this->assertSame([
            ['1', $refeicao, '10000', '2027-01-01', '2027-02-01'],
            ['2', $refeicao, '10000', '2027-02-01', '2027-03-01'],
            ['3', $refeicao, '10000', '2027-03-01', '2027-04-01'],
            ['4', $refeicao, '10000', '2027-04-01', '2027-07-01'],
            ['5', $refeicao, '10000', '2027-05-01', '2027-08-01'],
            ['6', $refeicao, '10000', '2027-06-01', '2027-09-01'],
        ], $this->parcelas($compra->id));
    }

    /**
     * O caso da Arquitetura: a fatura de maio fechou sem a compra no banco, que só a lançou na
     * de junho. Depois de paga, a fatura não muda mais.
     */
    public function testMoverDaFaturaQueFechouSemPagamento(): void
    {
        $atrasada = $this->comprar('2027-04-20', 1, 5000);
        $fica = $this->comprar('2027-04-21', 1, 7000);
        $this->assertSame(['2027-05-01'], array_column($this->parcelas($atrasada->id), 4));

        $this->acao()->mover($atrasada->id, $atrasada->versao, new Date('2027-06-01'));

        $this->assertSame(['2027-06-01'], array_column($this->parcelas($atrasada->id), 4));
        (new PagarFatura($this->gravar()))->executar($this->cartao, new Date('2027-05-01'), [
            'valor_centavos' => 7000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave(++$this->envios),
        ]);
        $this->assertSame([], $this->acao()->destinos($fica->id));
        $this->expectException(LancamentoRecusadoException::class);
        $this->acao()->mover($fica->id, $fica->versao, new Date('2027-06-01'));
    }

    public function testMoverAVistaDeVoltaEDesfazer(): void
    {
        $compra = $this->comprar('2027-05-14', 1, 5000);
        $movida = $this->acao()->mover($compra->id, $compra->versao, new Date('2027-08-01'));
        $this->assertSame(['2027-08-01'], array_column($this->parcelas($compra->id), 4));

        // Volta para a aberta: o destino é qualquer fatura aberta.
        $this->assertSame(['2027-06', '2027-07'], self::meses($this->acao()->destinos($compra->id)));
        $this->gravar()->desfazerEdicao($compra->id, $movida->versao);
        $this->assertSame(['2027-06-01'], array_column($this->parcelas($compra->id), 4));
    }

    public function testComAAbertaPagaOsDestinosComecamNaSeguinte(): void
    {
        $compra = $this->comprar('2027-05-14', 3, 30000);
        (new PagarFatura($this->gravar()))->executar($this->cartao, new Date('2027-06-01'), [
            'valor_centavos' => 2000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date(self::HOJE),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave(++$this->envios),
        ]);

        // A parcela 1 ficou travada em junho; a 2 (julho) é a primeira solta.
        $this->assertSame(['2027-08', '2027-09'], self::meses($this->acao()->destinos($compra->id)));
        $this->acao()->mover($compra->id, $compra->versao, new Date('2027-08-01'));
        $this->assertSame(['2027-06-01', '2027-08-01', '2027-09-01'], array_column($this->parcelas($compra->id), 4));
    }

    public function testMoverRecusado(): void
    {
        $compra = $this->comprar('2027-05-14', 1, 5000);
        foreach (['2027-06-01', '2027-05-01', '2027-09-01'] as $mes) {
            try {
                $this->acao()->mover($compra->id, $compra->versao, new Date($mes));
                $this->fail("Moveu para $mes");
            } catch (LancamentoRecusadoException $recusado) {
                $this->assertSame(EditarCompraNoCartao::OUTRA_FATURA, $recusado->getMessage());
            }
        }

        // Tudo em faturas de antes da última que fechou: não há para onde mover.
        $antiga = $this->comprar('2027-01-20', 2, 20000);
        $this->assertSame([], $this->acao()->destinos($antiga->id));
    }
}
