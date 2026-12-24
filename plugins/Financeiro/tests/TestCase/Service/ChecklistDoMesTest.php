<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\PagarFatura;
use Financeiro\Service\ChecklistDoMes;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * O checklist das contas fixas e das assinaturas do mês (HU-31). Hoje é 14 de maio de 2027.
 */
class ChecklistDoMesTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;

    private int $internet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->internet = $this->categoria('Internet');
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function ler(string $mes = '2027-05-01', string $hoje = '2027-05-14'): array
    {
        return (new ChecklistDoMes(new Date($hoje)))->ler(new Date($mes));
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $nome, string $grupo = 'contas'): array
    {
        $achados = array_values(array_filter($this->ler()[$grupo], fn(array $item): bool => $item['nome'] === $nome));
        $this->assertCount(1, $achados, $nome);

        return $achados[0];
    }

    public function testContaFixaMarcaSozinhaComOGastoDaCategoria(): void
    {
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet, 'dia_vencimento' => 5]);
        $this->gasto($this->internet, 11990, '2027-05-05');

        $item = $this->item('Internet');

        $this->assertTrue($item['paga']);
        $this->assertSame('lancamento', $item['origem']);
        $this->assertSame('2027-05-05', $item['quando']->format('Y-m-d'));
    }

    public function testContaAnualSoApareceNoMesDela(): void
    {
        $this->recorrencia('IPTU', 'conta_fixa', ['intervalo_meses' => 12, 'inicia_em' => '2027-02-01']);
        $this->recorrencia('Seguro', 'conta_fixa', ['intervalo_meses' => 12, 'inicia_em' => '2027-05-01']);

        $nomes = array_column($this->ler()['contas'], 'nome');

        $this->assertContains('Seguro', $nomes);
        $this->assertNotContains('IPTU', $nomes);
    }

    public function testGastoMenorQueOPrevistoNaoMarca(): void
    {
        $this->recorrencia('Aluguel', 'conta_fixa', ['categoria_id' => $this->internet, 'valor_centavos' => 180000]);
        $this->gasto($this->internet, 3000, '2027-05-05');

        $this->assertFalse($this->item('Aluguel')['paga']);
    }

    public function testContaQueVeioMaisBarataMarca(): void
    {
        $this->recorrencia('Condomínio', 'conta_fixa', ['categoria_id' => $this->internet, 'valor_centavos' => 50000]);
        $this->gasto($this->internet, 48000, '2027-05-05');

        $this->assertTrue($this->item('Condomínio')['paga']);
    }

    public function testComValorVariaQualquerValorMarca(): void
    {
        $this->recorrencia('Energia', 'conta_fixa', ['categoria_id' => $this->internet, 'valor_centavos' => 18000, 'valor_varia' => true]);
        $this->gasto($this->internet, 12000, '2027-05-05');

        $this->assertTrue($this->item('Energia')['paga']);
    }

    public function testSubcategoriaMarcaAContaDaPrincipal(): void
    {
        $fibra = $this->categoria('Fibra', $this->internet);
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet]);
        $this->gasto($fibra, 11990, '2027-05-05');

        $this->assertTrue($this->item('Internet')['paga']);
    }

    public function testExcluidoDeOutroMesOuDepoisDeHojeNaoMarca(): void
    {
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet]);
        $this->excluir($this->gasto($this->internet, 11990, '2027-05-05'));
        $this->gasto($this->internet, 11990, '2027-04-30');

        $this->assertFalse($this->item('Internet')['paga']);
        $this->assertFalse($this->ler('2027-05-01', '2027-05-04')['contas'][0]['paga'] ?? true);
    }

    public function testDeOutroBancoMarcaMasDoCartaoNao(): void
    {
        // HU-35: cadastrada no Bradesco e paga pelo Inter continua paga (senão o livre desconta
        // duas vezes). Cadastrada no Bradesco, a compra no cartão não paga.
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet, 'conta_id' => $this->ids['conta_bradesco']]);
        $this->gasto($this->internet, 11990, '2027-05-05', 'inter');
        $this->assertTrue($this->item('Internet')['paga']);
    }

    public function testCadastradaNoCartaoSoMarcaComOCartao(): void
    {
        $this->recorrencia('Academia', 'conta_fixa', ['categoria_id' => $this->internet, 'conta_id' => $this->contaDoCartao(), 'valor_centavos' => 9990]);
        $this->gasto($this->internet, 9990, '2027-05-05', 'inter');

        $this->assertFalse($this->item('Academia')['paga']);
    }

    public function testCadastradaNoBancoNaoMarcaComCompraNoCartao(): void
    {
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet, 'conta_id' => $this->ids['conta_bradesco']]);
        $this->contaDoCartao();
        $this->compra($this->internet, 11990, '2027-05-03');

        $this->assertFalse($this->item('Internet')['paga']);
    }

    public function testCompraNoCartaoMarcaQuemSaiDoCartao(): void
    {
        $this->recorrencia('Academia', 'conta_fixa', ['categoria_id' => $this->internet, 'conta_id' => $this->contaDoCartao(), 'valor_centavos' => 9990]);
        $this->compra($this->internet, 9990, '2027-05-03');

        $item = $this->item('Academia');
        $this->assertTrue($item['paga']);
        $this->assertSame('cartao', $item['conta_tipo']);
    }

    public function testUmLancamentoMarcaUmaRecorrenciaSo(): void
    {
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet, 'dia_vencimento' => 5]);
        $this->recorrencia('Internet da casa', 'conta_fixa', ['categoria_id' => $this->internet, 'dia_vencimento' => 10]);
        $this->gasto($this->internet, 11990, '2027-05-05');

        $this->assertTrue($this->item('Internet')['paga']);
        $this->assertFalse($this->item('Internet da casa')['paga']);
    }

    public function testAssinaturaCobradaOuACobrar(): void
    {
        $filmes = $this->categoria('Filmes');
        $this->recorrencia('Filmes', 'assinatura', ['categoria_id' => $filmes, 'valor_centavos' => 3990, 'dia_vencimento' => 2]);
        $this->recorrencia('Jornal', 'assinatura', ['categoria_id' => $this->categoria('Jornal'), 'valor_centavos' => 2990, 'dia_vencimento' => 28]);
        $this->gasto($filmes, 3990, '2027-05-02');

        $checklist = $this->ler();

        $this->assertSame([true, false], array_column($checklist['assinaturas'], 'paga'));
        $this->assertSame(6980, $checklist['mensal']);
        $this->assertSame(3990, $checklist['cobrado']);
        $this->assertSame(0, $checklist['total'], 'Assinatura não conta nas pagas.');
    }

    public function testAssinaturaLevaOIconeEACorDaCategoriaPrincipal(): void
    {
        $musica = $this->categoria('Música', null, 'rosa');
        $this->recorrencia('Streaming', 'assinatura', ['categoria_id' => $this->categoria('Streaming', $musica)]);

        $item = $this->item('Streaming', 'assinaturas');

        $this->assertSame('tag', $item['icone']);
        $this->assertSame('rosa', $item['cor']);
    }

    public function testAssinaturaNaoUsaAMarcaAMao(): void
    {
        $id = $this->recorrencia('Filmes', 'assinatura');
        $this->inserir('recorrencias_marcadas', ['perfil_id' => $this->ids['perfil_pessoal'], 'recorrencia_id' => $id, 'competencia' => '2027-05-01']);

        $this->assertFalse($this->item('Filmes', 'assinaturas')['paga']);
    }

    public function testFaturaPagaUsaOTotalEOVencimento(): void
    {
        $this->recorrencia('Cartão de crédito', 'fatura', ['conta_id' => $this->contaDoCartao(), 'valor_centavos' => 0, 'dia_vencimento' => 16]);
        $this->compra($this->internet, 30000, '2027-04-20');

        $aberta = $this->item('Cartão de crédito');
        $this->assertFalse($aberta['paga']);
        $this->assertSame(30000, $aberta['valor']);
        $this->assertSame('2027-05-16', $aberta['vence_em']->format('Y-m-d'));
        $this->assertSame('2027-05-01', $aberta['fatura']->format('Y-m-d'));

        (new PagarFatura($this->gravar()))->executar((int)$this->cartao, new Date('2027-05-01'), [
            'valor_centavos' => 30000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-10'),
            'juros_centavos' => 0,
            'juros_categoria_id' => null,
            'chave_envio' => self::chave(990),
        ]);
        $paga = $this->item('Cartão de crédito');
        $this->assertTrue($paga['paga']);
        $this->assertSame(30000, $paga['valor']);
        $this->assertSame('2027-05-10', $paga['quando']->format('Y-m-d'));
    }

    public function testSubcategoriaMarcaPrimeiroAContaDelaMesma(): void
    {
        $casa = $this->categoria('Casa de exemplo');
        $fibra = $this->categoria('Fibra', $casa);
        $this->recorrencia('Aluguel', 'conta_fixa', ['categoria_id' => $casa, 'dia_vencimento' => 5]);
        $this->recorrencia('Fibra', 'conta_fixa', ['categoria_id' => $fibra, 'dia_vencimento' => 10, 'valor_centavos' => 9990]);
        $this->gasto($fibra, 9990, '2027-05-03');

        $this->assertTrue($this->item('Fibra')['paga'], 'O gasto da própria subcategoria marca a Fibra.');
        $this->assertFalse($this->item('Aluguel')['paga'], 'A principal não toma o gasto da subcategoria que tem conta própria.');
    }

    public function testFaturaSemComprasNaoFicaAberta(): void
    {
        $this->recorrencia('Cartão de crédito', 'fatura', ['conta_id' => $this->contaDoCartao(), 'valor_centavos' => 0, 'dia_vencimento' => 16]);

        $item = $this->ler('2027-05-01', '2027-05-20')['contas'][0];

        $this->assertTrue($item['paga']);
        $this->assertSame('nada', $item['origem']);
        $this->assertSame(0, $item['valor']);
        $this->assertFalse($item['vencida']);
    }

    public function testJurosDoPagamentoDaFaturaNaoMarcaContaFixa(): void
    {
        $tarifas = $this->categoria('Tarifas');
        $this->recorrencia('Tarifas do banco', 'conta_fixa', ['categoria_id' => $tarifas]);
        $this->compra($this->internet, 30000, '2027-04-20');
        $this->contaDoCartao();
        (new PagarFatura($this->gravar()))->executar((int)$this->cartao, new Date('2027-05-01'), [
            'valor_centavos' => 10000,
            'conta_id' => $this->ids['conta_inter'],
            'data' => new Date('2027-05-10'),
            'juros_centavos' => 500,
            'juros_categoria_id' => $tarifas,
            'chave_envio' => self::chave(991),
        ]);

        $this->assertFalse($this->item('Tarifas do banco')['paga']);
    }

    public function testDiaDoCadastroMesmoNoMesCurto(): void
    {
        $this->recorrencia('Filmes', 'assinatura', ['dia_vencimento' => 31]);

        $item = $this->ler('2027-02-01')['assinaturas'][0];

        $this->assertSame(31, $item['dia']);
        $this->assertSame('2027-02-28', $item['vence_em']->format('Y-m-d'));
    }

    public function testAplicacaoMarcaComOAporteDoMes(): void
    {
        $investimento = $this->investimento();
        $this->recorrencia('Investimentos', 'aplicacao', ['investimento_id' => $investimento, 'valor_centavos' => 50000]);
        $this->assertFalse($this->item('Investimentos')['paga']);
        // Guardar não é pagar: soma à parte.
        $this->assertSame([0, 50000], [$this->ler()['falta'], $this->ler()['guardar']]);

        $this->aporte($investimento, 50000, '2027-05-12');

        $item = $this->item('Investimentos');
        $this->assertTrue($item['paga']);
        $this->assertSame('2027-05-12', $item['quando']->format('Y-m-d'));
        $this->assertSame($investimento, $item['investimento_id']);
    }

    public function testMarcaAMaoEAutomaticaTemPrioridade(): void
    {
        $id = $this->recorrencia('Aula de música', 'conta_fixa', ['categoria_id' => $this->internet]);
        $this->inserir('recorrencias_marcadas', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'recorrencia_id' => $id, 'competencia' => '2027-05-01', 'created_at' => '2027-05-08 15:00:00',
        ]);
        $this->assertSame(['mao', '2027-05-08'], [$this->item('Aula de música')['origem'], $this->item('Aula de música')['quando']->format('Y-m-d')]);

        $this->gasto($this->internet, 25000, '2027-05-09');
        $this->assertSame('lancamento', $this->item('Aula de música')['origem']);
    }

    public function testMarcaDeOutroMesNaoVale(): void
    {
        $id = $this->recorrencia('Aula de música');
        $this->inserir('recorrencias_marcadas', ['perfil_id' => $this->ids['perfil_pessoal'], 'recorrencia_id' => $id, 'competencia' => '2027-04-01']);

        $this->assertFalse($this->item('Aula de música')['paga']);
    }

    public function testDia31EmJunhoVenceNoDia30(): void
    {
        $this->recorrencia('Seguro', 'conta_fixa', ['dia_vencimento' => 31]);

        $this->assertSame('2027-06-30', $this->ler('2027-06-01')['contas'][0]['vence_em']->format('Y-m-d'));
    }

    public function testArquivadaFicaNoMesESomeDoSeguinte(): void
    {
        $this->recorrencia('Seguro', 'conta_fixa', ['termina_em' => '2027-05-01']);
        $this->recorrencia('Celular', 'conta_fixa', ['inicia_em' => '2027-06-01']);

        $this->assertSame(['Seguro'], array_column($this->ler('2027-05-01')['contas'], 'nome'));
        $this->assertSame(['Celular'], array_column($this->ler('2027-06-01')['contas'], 'nome'));
    }

    public function testVencidaOrdemETotais(): void
    {
        $this->recorrencia('Academia', 'conta_fixa', ['dia_vencimento' => 20, 'valor_centavos' => 9990]);
        $this->recorrencia('Seguro', 'conta_fixa', ['dia_vencimento' => 10, 'valor_centavos' => 23010]);
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet, 'dia_vencimento' => 5, 'valor_centavos' => 11990]);
        $this->gasto($this->internet, 11990, '2027-05-05');

        $checklist = $this->ler();

        $this->assertSame(['Seguro', 'Academia', 'Internet'], array_column($checklist['contas'], 'nome'));
        $this->assertSame([true, false, false], array_column($checklist['contas'], 'vencida'));
        $this->assertSame([3, 1, 33000], [$checklist['total'], $checklist['pagas'], $checklist['falta']]);
    }

    public function testOndeSemRepetirAPalavra(): void
    {
        $this->assertSame(
            ['conta Inter', 'cartão Inter', 'cartão Inter', 'Reserva', null],
            [
                ChecklistDoMes::onde('Inter', 'banco'),
                ChecklistDoMes::onde('Inter', 'cartao'),
                ChecklistDoMes::onde('Cartão Inter', 'cartao'),
                ChecklistDoMes::onde('Reserva', 'investimento'),
                ChecklistDoMes::onde(null, 'banco'),
            ],
        );
    }

    public function testDeOutroPerfilNaoAparece(): void
    {
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'assinatura', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);

        $this->assertSame([], $this->ler()['assinaturas']);
    }

    public function testPagaMostraOValorQueSaiuENaoOPrevisto(): void
    {
        $this->recorrencia('Internet', 'conta_fixa', ['categoria_id' => $this->internet, 'dia_vencimento' => 5, 'valor_centavos' => 12000]);
        $this->gasto($this->internet, 11990, '2027-05-05');

        $item = $this->item('Internet');

        $this->assertSame([11990, 12000], [$item['valor'], $item['previsto']]);
    }

    public function testAplicacaoFeitaMostraOQueFoiAplicadoNoMes(): void
    {
        $investimento = $this->investimento();
        $this->recorrencia('Guardar', 'aplicacao', ['investimento_id' => $investimento, 'valor_centavos' => 60000]);
        $this->aporte($investimento, 40000, '2027-05-03');
        $this->aporte($investimento, 30000, '2027-05-10');

        $item = $this->item('Guardar');

        $this->assertSame([true, 70000, 60000], [$item['paga'], $item['valor'], $item['previsto']]);
    }

    /**
     * Marcar à mão a conta que cai no cartão a tirava das pendentes sem pôr na fatura, e o
     * disponível subia sozinho.
     */
    public function testContaDoCartaoNaoUsaAMarcaAMaoNoMesDeHoje(): void
    {
        $id = $this->recorrencia('Sistema de exemplo', 'conta_fixa', ['conta_id' => $this->contaDoCartao()]);
        foreach (['2027-04-01', '2027-05-01'] as $mes) {
            $this->inserir('recorrencias_marcadas', ['perfil_id' => $this->ids['perfil_pessoal'], 'recorrencia_id' => $id, 'competencia' => $mes]);
        }

        $this->assertFalse($this->item('Sistema de exemplo')['paga']);
        // Num mês que passou, "Já estava paga" continua valendo (HU-34).
        $this->assertSame(['mao'], array_column($this->ler('2027-04-01')['contas'], 'origem'));
    }
}
