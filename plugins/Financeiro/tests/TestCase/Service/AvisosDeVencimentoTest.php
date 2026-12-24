<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Service\AvisosDeVencimento;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * O que vence de hoje até N dias (HU-37), inclusive virando o mês. Dados fictícios.
 */
class AvisosDeVencimentoTest extends TestCase
{
    use ChecklistDeExemploTrait;
    use DadosDoPerfilTrait;
    use LancamentosDeExemploTrait;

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

    private function avulsa(string $nome, string $vence): void
    {
        $this->inserir('contas_a_pagar', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => $nome,
            'valor_centavos' => 1000,
            'vence_em' => $vence,
            'competencia' => substr($vence, 0, 7) . '-01',
            'categoria_id' => $this->ids['categoria_refeicao'],
        ]);
    }

    private function fixa(string $nome, int $dia): void
    {
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'tipo' => 'conta_fixa',
            'nome' => $nome,
            'valor_centavos' => 12000,
            'dia_vencimento' => $dia,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'inicia_em' => '2027-05-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);
    }

    /**
     * @return list<string>
     */
    private function nomes(string $hoje, ?int $dias = 3): array
    {
        return array_column((new AvisosDeVencimento())->ler(new Date($hoje), $dias), 'nome');
    }

    public function testDeHojeAteTresDias(): void
    {
        $this->avulsa('Ontem', '2027-05-13');
        $this->avulsa('Hoje', '2027-05-14');
        $this->avulsa('Limite', '2027-05-17');
        $this->avulsa('Depois', '2027-05-18');

        $this->assertSame(['Hoje', 'Limite'], $this->nomes('2027-05-14'));
        $this->assertSame([], $this->nomes('2027-05-14', null));
    }

    public function testViraOMes(): void
    {
        $this->fixa('Aluguel', 2);
        $this->avulsa('Junho', '2027-06-01');

        $this->assertSame(['Junho', 'Aluguel'], $this->nomes('2027-05-30'));
        // O aluguel de maio, atrasado, não é aviso de vencimento.
        $this->assertSame(['Junho'], $this->nomes('2027-05-29'));
    }

    public function testFaturaDoCartao(): void
    {
        $this->compra($this->ids['categoria_refeicao'], 5000, '2027-05-02');

        $this->assertSame(['Fatura de exemplo'], $this->nomes('2027-05-14'));
    }

    public function testACobradaNoCartaoNaoAvisa(): void
    {
        $this->fixa('Aluguel', 15);
        $this->fixa('Filmes', 16);
        $this->conexao->update('recorrencias', ['conta_id' => $this->contaDoCartao()], ['nome' => 'Filmes']);

        $this->assertSame(['Aluguel'], $this->nomes('2027-05-14'));
    }
}
