<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Model\PerfilAberto;

/**
 * Retirada e aporte do sócio (HU-33 F3; Arquitetura, "Entre a VR e o Pessoal"): uma operação,
 * dois lançamentos (um em cada perfil) com a mesma chave_envio. Valores fictícios.
 */
class MovimentarSocioTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const RETIRADA = 'Retirada da empresa';

    private const COLOCADO = 'Colocado na empresa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $vr = $this->ids['perfil_vr'];
        $this->ids['conta_socio'] = $this->inserir('contas', ['perfil_id' => $vr, 'tipo' => 'socio', 'nome' => 'Sócio']);
        $this->ids['categoria_retirada'] = $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'entrada', 'nome' => self::RETIRADA,
        ]);
        $this->ids['categoria_projetos'] = $this->inserir('categorias', ['perfil_id' => $vr, 'grupo' => 'entrada', 'nome' => 'Projetos']);
        PerfilAberto::definir($vr);
        $this->gravar()->criar([
            'chave_envio' => self::chave(90),
            'tipo' => 'receita',
            'data' => '2027-05-02',
            'descricao' => 'Entrada de teste',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_vr'], 'valor_centavos' => 100000],
                ['categoria_id' => $this->ids['categoria_projetos'], 'valor_centavos' => -100000, 'competencia' => '2027-05-01'],
            ],
        ]);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $this->gravar()->criar($this->despesa(1000, "inter", 77));
        PerfilAberto::definir($vr);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']);
    }

    private function acao(): MovimentarSocio
    {
        return new MovimentarSocio($this->gravar(), $this->ids['perfil_vr'], $this->ids['perfil_pessoal'], self::RETIRADA, self::COLOCADO);
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(int $valor = 30000, int $chave = 1): array
    {
        return [
            'chave_envio' => self::chave($chave),
            'valor_centavos' => $valor,
            'data' => new Date('2027-05-14'),
            'descricao' => null,
            'conta_id' => $this->ids['conta_vr'],
            'pessoal_conta_id' => $this->ids['conta_inter'],
        ];
    }

    /**
     * @return list<array{perfil: int, tipo: string, soma: int}>
     */
    private function lados(string $chave): array
    {
        return array_map(fn(array $linha): array => ['perfil' => (int)$linha['perfil_id'], 'tipo' => $linha['tipo'], 'soma' => (int)$linha['soma']], $this->conexao->execute(
            'SELECT x.perfil_id, x.tipo, SUM(l.valor_centavos) AS soma FROM lancamentos x JOIN linhas_lancamento l ON l.lancamento_id = x.id
             WHERE x.chave_envio = ? AND x.deleted_at IS NULL GROUP BY x.id, x.perfil_id, x.tipo ORDER BY x.perfil_id',
            [$chave],
        )->fetchAll('assoc'));
    }

    private function colocado(): ?int
    {
        $id = $this->conexao->execute(
            "SELECT id FROM contas WHERE perfil_id = ? AND tipo = 'socio' AND nome = ?",
            [$this->ids['perfil_pessoal'], self::COLOCADO],
        )->fetchColumn(0);

        return $id === false ? null : (int)$id;
    }

    public function testRetiradaGravaOsDoisLadosComAMesmaChave(): void
    {
        $this->acao()->retirar($this->dados());

        $this->assertSame(70000, $this->saldo('vr'));
        $this->assertSame(30000, $this->saldo('socio'));
        $this->assertSame(30000 - 1000, $this->saldo('inter'));
        $lados = $this->lados(self::chave(1));
        $this->assertSame([
            ['perfil' => $this->ids['perfil_pessoal'], 'tipo' => 'retirada_socio', 'soma' => 0],
            ['perfil' => $this->ids['perfil_vr'], 'tipo' => 'retirada_socio', 'soma' => 0],
        ], $lados);
        // No Pessoal, é entrada na categoria da retirada; na empresa, nenhuma categoria.
        $this->assertSame(-30000, (int)$this->conexao->execute(
            'SELECT SUM(valor_centavos) FROM linhas_lancamento WHERE categoria_id = ?',
            [$this->ids['categoria_retirada']],
        )->fetchColumn(0));
        $this->assertSame(0, (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM linhas_lancamento l JOIN lancamentos x ON x.id = l.lancamento_id
             WHERE x.perfil_id = ? AND x.tipo = 'retirada_socio' AND l.categoria_id IS NOT NULL",
            [$this->ids['perfil_vr']],
        )->fetchColumn(0));
        $this->assertSame($this->ids['perfil_vr'], PerfilAberto::id());
    }

    public function testAporteSaiDoPessoalParaAEmpresaSemSerGastoNemReceita(): void
    {
        $this->acao()->aportar($this->dados(20000, 2));

        $this->assertSame(120000, $this->saldo('vr'));
        $this->assertSame(-20000, $this->saldo('socio'));
        $this->assertSame(-1000 - 20000, $this->saldo('inter'));
        $colocado = $this->colocado();
        $this->assertNotNull($colocado);
        $this->ids['conta_colocado'] = $colocado;
        $this->assertSame(20000, $this->saldo('colocado'));
        $this->assertSame(0, (int)$this->conexao->execute(
            "SELECT COUNT(*) FROM linhas_lancamento l JOIN lancamentos x ON x.id = l.lancamento_id
             WHERE x.tipo = 'aporte_socio' AND l.categoria_id IS NOT NULL",
        )->fetchColumn(0));
    }

    public function testExcluirUmLadoTiraOsDois(): void
    {
        $retirada = $this->acao()->retirar($this->dados());

        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $pessoal = (int)$this->conexao->execute(
            'SELECT id FROM lancamentos WHERE perfil_id = ? AND chave_envio = ?',
            [$this->ids['perfil_pessoal'], self::chave(1)],
        )->fetchColumn(0);
        $this->acao()->excluir($pessoal);

        $this->assertSame([], $this->lados(self::chave(1)));
        $this->assertSame(100000, $this->saldo('vr'));
        $this->assertSame(-1000, $this->saldo('inter'));
        $this->assertSame($this->ids['perfil_pessoal'], PerfilAberto::id());

        $this->acao()->restaurar($pessoal);
        $this->assertCount(2, $this->lados(self::chave(1)));
        $this->assertNotNull($retirada->id);
    }

    public function testEditarMudaOsDois(): void
    {
        $retirada = $this->acao()->retirar($this->dados());

        $this->acao()->editar($retirada->id, ['valor_centavos' => 35000] + $this->dados());

        $this->assertSame(65000, $this->saldo('vr'));
        $this->assertSame(35000 - 1000, $this->saldo('inter'));
        $this->assertCount(2, $this->lados(self::chave(1)));
    }

    public function testRetiradaMaiorQueOSaldoERecusadaSemGravarNada(): void
    {
        try {
            $this->acao()->retirar($this->dados(100001));
            $this->fail('Deveria recusar.');
        } catch (LancamentoRecusadoException $recusado) {
            $this->assertStringStartsWith('Maior que o disponível', $recusado->getMessage());
        }
        $this->assertSame([], $this->lados(self::chave(1)));
    }

    public function testFalhaNoPessoalDesfazAEmpresa(): void
    {
        $dados = ['pessoal_conta_id' => $this->ids['conta_vr']] + $this->dados();

        try {
            $this->acao()->retirar($dados);
            $this->fail('Deveria recusar.');
        } catch (LancamentoRecusadoException $recusado) {
            $this->assertSame('Escolha a conta do perfil Pessoal.', $recusado->getMessage());
        }
        $this->assertSame([], $this->lados(self::chave(1)));
        $this->assertSame(100000, $this->saldo('vr'));
        $this->assertSame($this->ids['perfil_vr'], PerfilAberto::id());
    }

    public function testEnvioRepetidoGravaUmaVezSo(): void
    {
        $this->acao()->retirar($this->dados());

        try {
            $this->acao()->retirar($this->dados());
        } catch (LancamentoRecusadoException) {
        }

        $this->assertCount(2, $this->lados(self::chave(1)));
        $this->assertSame(70000, $this->saldo('vr'));
    }

    public function testExcluirPeloGravarLancamentoDiretoERecusado(): void
    {
        $retirada = $this->acao()->retirar($this->dados());

        $this->expectException(LancamentoRecusadoException::class);
        $this->gravar()->excluir($retirada->id, $retirada->versao);
    }

    public function testRetiradaDeUmLadoSoPelaGravarLancamentoERecusada(): void
    {
        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Retirada e aporte do sócio se lançam pela tela da empresa, que grava os dois perfis.');

        $this->gravar()->criar([
            'chave_envio' => self::chave(55),
            'tipo' => 'retirada_socio',
            'data' => '2027-05-14',
            'descricao' => null,
            'valor_total_centavos' => 1000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_vr'], 'valor_centavos' => -1000],
                ['conta_id' => $this->ids['conta_socio'], 'valor_centavos' => 1000],
            ],
        ]);
    }

    public function testRetiradaEReceitaNoPessoalENaoNaEmpresa(): void
    {
        $this->acao()->retirar($this->dados(30000));
        $mes = new Date('2027-05-01');

        $this->assertSame(100000, (new \Financeiro\Service\Relatorio(new Date('2027-05-14')))->doMes($mes)['receitas']);
        PerfilAberto::definir($this->ids['perfil_pessoal']);
        $this->assertSame(30000, (new \Financeiro\Service\Relatorio(new Date('2027-05-14')))->doMes($mes)['receitas']);
    }
}
