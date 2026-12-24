<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\MarcaRecusadaException;
use Financeiro\Action\MarcarRecorrencia;
use Financeiro\Test\TestCase\Service\ChecklistDeExemploTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;

/**
 * A marca à mão do checklist do mês (HU-31). Hoje é 14 de maio de 2027.
 */
class MarcarRecorrenciaTest extends TestCase
{
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function marcar(): MarcarRecorrencia
    {
        return new MarcarRecorrencia(new Date('2027-05-14'));
    }

    /**
     * @return list<string>
     */
    private function marcas(): array
    {
        return array_column($this->conexao->execute('SELECT competencia FROM recorrencias_marcadas')->fetchAll('assoc'), 'competencia');
    }

    public function testMarcaNoMesDeHojeSemDuplicar(): void
    {
        $id = $this->recorrencia('Aula de música');

        $this->marcar()->marcar($id);
        $this->marcar()->marcar($id);

        $this->assertSame(['2027-05-01'], $this->marcas());
    }

    public function testDesmarcarApagaAMarca(): void
    {
        $id = $this->recorrencia('Aula de música');
        $this->marcar()->marcar($id);

        $this->marcar()->desmarcar($id);

        $this->assertSame([], $this->marcas());
    }

    public function testAssinaturaNaoSeMarca(): void
    {
        $id = $this->recorrencia('Filmes', 'assinatura');

        $this->expectException(MarcaRecusadaException::class);
        $this->marcar()->marcar($id);
    }

    public function testMarcadaPeloLancamentoNaoMarcaNemDesmarca(): void
    {
        $id = $this->recorrencia('Internet');
        $this->gasto($this->ids['categoria_refeicao'], 11990, '2027-05-05');

        try {
            $this->marcar()->desmarcar($id);
            $this->fail('Desmarcou o que o lançamento marcou.');
        } catch (MarcaRecusadaException $recusa) {
            $this->assertSame('Internet já está marcada pelo lançamento de 5 de maio.', $recusa->getMessage());
        }
        $this->expectException(MarcaRecusadaException::class);
        $this->marcar()->marcar($id);
    }

    public function testArquivadaAntesDesteMesRecusada(): void
    {
        $id = $this->recorrencia('Seguro', 'conta_fixa', ['termina_em' => '2027-04-01']);

        $this->expectException(MarcaRecusadaException::class);
        $this->marcar()->marcar($id);
    }

    public function testDeOutroPerfilNaoEncontra(): void
    {
        $id = $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'conta_fixa', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);

        $this->expectException(RecordNotFoundException::class);
        $this->marcar()->marcar($id);
    }

    public function testContaDoCartaoNaoSeMarca(): void
    {
        $id = $this->recorrencia('Sistema de exemplo', 'conta_fixa', ['conta_id' => $this->contaDoCartao()]);

        try {
            $this->marcar()->marcar($id);
            $this->fail('Marcou à mão uma conta que cai no cartão.');
        } catch (MarcaRecusadaException $recusa) {
            $this->assertSame('Sistema de exemplo cai no cartão: ela se marca sozinha quando entra na fatura.', $recusa->getMessage());
        }
        $this->assertSame([], $this->marcas());
    }
}
