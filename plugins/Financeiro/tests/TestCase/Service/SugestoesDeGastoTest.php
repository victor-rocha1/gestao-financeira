<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\SugestoesDeGasto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Atalhos de "Com o que foi?" e descrições já usadas (HU-09). Dados fictícios.
 */
class SugestoesDeGastoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private int $chave = 300;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $pessoal = $this->ids['perfil_pessoal'];
        foreach (['gasolina', 'uber', 'lanches', 'padaria'] as $nome) {
            $this->ids[$nome] = $this->inserir('categorias', [
                'perfil_id' => $pessoal,
                'grupo' => 'gasto',
                'categoria_pai_id' => $this->ids['categoria_refeicao'],
                'nome' => ucfirst($nome),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function gastar(string $categoria, ?string $descricao = null, int $vezes = 1): int
    {
        $id = 0;
        for ($i = 0; $i < $vezes; $i++) {
            $id = (new LancarGasto(new GravarLancamento(new Date('2027-05-14'))))->executar([
                'valor_centavos' => 1000,
                'categoria_id' => $this->ids[$categoria],
                'conta_id' => $this->ids['conta_inter'],
                'data' => new Date('2027-05-10'),
                'descricao' => $descricao,
                'chave_envio' => self::chave($this->chave++),
            ])->id;
        }

        return $id;
    }

    /**
     * @return list<string>
     */
    private function nomesDosAtalhos(int $limite = 6): array
    {
        return array_map(fn($categoria) => $categoria->nome, (new SugestoesDeGasto())->atalhos($limite));
    }

    public function testAtalhosSaoAsMaisUsadas(): void
    {
        $this->gastar('uber', vezes: 3);
        $this->gastar('lanches', vezes: 2);
        $this->gastar('gasolina');

        $this->assertSame(['Uber', 'Lanches', 'Gasolina'], $this->nomesDosAtalhos());
        $this->assertSame(['Uber', 'Lanches'], $this->nomesDosAtalhos(2));
    }

    public function testSemHistoricoSemAtalhos(): void
    {
        $this->assertSame([], $this->nomesDosAtalhos());
    }

    public function testExcluidoNaoConta(): void
    {
        $id = $this->gastar('uber');
        (new GravarLancamento(new Date('2027-05-14')))->excluir($id, 1);

        $this->assertSame([], $this->nomesDosAtalhos());
    }

    public function testArquivadaNaoApareceNosAtalhos(): void
    {
        $this->gastar('uber');
        $this->conexao->update('categorias', ['arquivada_em' => '2027-05-12 10:00:00'], ['id' => $this->ids['uber']]);

        $this->assertSame([], $this->nomesDosAtalhos());
    }

    public function testDescricoesMaisUsadasPorSubcategoria(): void
    {
        $this->gastar('lanches', 'KFC');
        $this->gastar('lanches', 'BK', 3);
        $this->gastar('lanches', 'Mania', 2);
        $this->gastar('lanches');
        $this->gastar('uber', 'Trabalho');

        $descricoes = (new SugestoesDeGasto())->descricoes(2);

        $this->assertSame(['BK', 'Mania'], $descricoes[$this->ids['lanches']]);
        $this->assertSame(['Trabalho'], $descricoes[$this->ids['uber']]);
        $this->assertArrayNotHasKey($this->ids['gasolina'], $descricoes);
    }

    public function testSoOPerfilAberto(): void
    {
        $this->gastar('uber', 'Trabalho');
        PerfilAberto::definir($this->ids['perfil_vr']);

        $this->assertSame([], (new SugestoesDeGasto())->atalhos());
        $this->assertSame([], (new SugestoesDeGasto())->descricoes());
    }
}
