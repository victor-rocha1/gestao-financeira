<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Banco;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use PDOException;

/**
 * As gravações que o banco precisa recusar: as 12 da página Banco de dados e os
 * meses guardados fora do dia 1 (fatura, competência e início da recorrência).
 * Cada teste confere o código do erro, para não passar por uma falha qualquer:
 * 1062 duplicado, 1451 e 1452 chave estrangeira, 4025 regra CHECK.
 * Tudo roda numa transação desfeita no fim. Dados fictícios.
 */
class RecusasTest extends TestCase
{
    private const DUPLICADO = 1062;
    private const TEM_DEPENDENTE = 1451;
    private const CHAVE_INEXISTENTE = 1452;
    private const REGRA_CHECK = 4025;

    private Connection $conexao;

    /**
     * @var array<string, int>
     */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        $this->ids = $this->dadosBase();
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function gravar(string $tabela, array $dados): int
    {
        $this->conexao->insert($tabela, $dados);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    /**
     * Um usuário fictício, os dois perfis e uma conta e uma categoria em cada.
     *
     * @return array<string, int>
     */
    private function dadosBase(): array
    {
        $usuario = $this->gravar('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $ids = ['usuario' => $usuario];
        foreach (['pessoal', 'vr'] as $codigo) {
            $perfil = $this->gravar('perfis', ['user_id' => $usuario, 'codigo' => $codigo]);
            $ids["perfil_$codigo"] = $perfil;
            $ids["conta_$codigo"] = $this->gravar('contas', ['perfil_id' => $perfil, 'tipo' => 'banco', 'nome' => 'Conta']);
            $ids["categoria_$codigo"] = $this->gravar('categorias', [
                'perfil_id' => $perfil, 'grupo' => 'gasto', 'nome' => 'Categoria',
            ]);
        }

        return $ids;
    }

    private function lancamento(string $perfil, string $chave = 'chave-1', string $tipo = 'gasto'): int
    {
        return $this->gravar('lancamentos', [
            'perfil_id' => $this->ids["perfil_$perfil"], 'chave_envio' => str_pad($chave, 36, '0'), 'tipo' => $tipo,
            'data' => '2027-01-10', 'valor_total_centavos' => 8200,
        ]);
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function linha(int $lancamento, array $dados): int
    {
        return $this->gravar('linhas_lancamento', $dados + [
            'perfil_id' => $this->ids['perfil_pessoal'], 'lancamento_id' => $lancamento, 'valor_centavos' => 8200,
        ]);
    }

    private function assertRecusa(int $codigo, callable $gravar): void
    {
        try {
            $gravar();
        } catch (PDOException $erro) {
            $original = $erro->getPrevious() instanceof PDOException ? $erro->getPrevious() : $erro;
            $this->assertSame($codigo, (int)($original->errorInfo[1] ?? 0), $erro->getMessage());

            return;
        }
        $this->fail("O banco aceitou uma gravação que devia recusar (erro $codigo esperado).");
    }

    public function testAceitaUmLancamentoCerto(): void
    {
        $lancamento = $this->lancamento('pessoal');
        $this->linha($lancamento, ['categoria_id' => $this->ids['categoria_pessoal'], 'competencia' => '2027-01-01']);
        $this->linha($lancamento, ['conta_id' => $this->ids['conta_pessoal'], 'valor_centavos' => -8200]);

        $soma = $this->conexao->execute(
            'SELECT SUM(valor_centavos) FROM linhas_lancamento WHERE lancamento_id = ?',
            [$lancamento],
        )->fetchColumn(0);
        $this->assertSame(0, (int)$soma);
    }

    public function testRecusaLinhaComContaDeOutroPerfil(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::CHAVE_INEXISTENTE, fn() => $this->linha($lancamento, ['conta_id' => $this->ids['conta_vr']]));
    }

    public function testRecusaCategoriaDaVrEmLancamentoDoPessoal(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::CHAVE_INEXISTENTE, fn() => $this->linha($lancamento, [
            'categoria_id' => $this->ids['categoria_vr'], 'competencia' => '2027-01-01',
        ]));
    }

    public function testRecusaLinhaComContaECategoria(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->linha($lancamento, [
            'conta_id' => $this->ids['conta_pessoal'], 'categoria_id' => $this->ids['categoria_pessoal'],
            'competencia' => '2027-01-01',
        ]));
    }

    public function testRecusaLinhaSemContaNemCategoria(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->linha($lancamento, []));
    }

    public function testRecusaLinhaComValorZero(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->linha($lancamento, [
            'conta_id' => $this->ids['conta_pessoal'], 'valor_centavos' => 0,
        ]));
    }

    public function testRecusaLinhaDeCategoriaSemMes(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->linha($lancamento, [
            'categoria_id' => $this->ids['categoria_pessoal'],
        ]));
    }

    public function testAceitaGastoNoDia15ComCompetenciaNoDia1(): void
    {
        $lancamento = $this->gravar('lancamentos', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'chave_envio' => str_pad('dia-15', 36, '0'), 'tipo' => 'gasto',
            'data' => '2027-01-15', 'valor_total_centavos' => 2000,
        ]);
        $this->linha($lancamento, ['categoria_id' => $this->ids['categoria_pessoal'], 'competencia' => '2027-01-01']);

        $data = $this->conexao->execute('SELECT data FROM lancamentos WHERE id = ?', [$lancamento])->fetchColumn(0);
        $this->assertSame('2027-01-15', $data);
    }

    public function testRecusaCompetenciaForaDoDia1(): void
    {
        $lancamento = $this->lancamento('pessoal');

        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->linha($lancamento, [
            'categoria_id' => $this->ids['categoria_pessoal'], 'competencia' => '2027-01-15',
        ]));
    }

    public function testRecusaRecorrenciaQueNaoComecaNoDia1(): void
    {
        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->gravar('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'], 'nome' => 'Internet', 'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['categoria_pessoal'], 'valor_centavos' => 10000, 'dia_vencimento' => 10,
            'inicia_em' => '2027-01-15',
        ]));
    }

    public function testRecusaFaturaForaDoDia1(): void
    {
        $perfil = $this->ids['perfil_pessoal'];
        $contaCartao = $this->gravar('contas', ['perfil_id' => $perfil, 'tipo' => 'cartao', 'nome' => 'Cartão']);
        $cartao = $this->gravar('cartoes', [
            'perfil_id' => $perfil, 'conta_id' => $contaCartao, 'limite_centavos' => 100000,
            'dia_fechamento' => 1, 'dia_vencimento' => 10,
        ]);

        $this->assertRecusa(self::REGRA_CHECK, fn() => $this->gravar('faturas', [
            'perfil_id' => $perfil, 'cartao_id' => $cartao, 'mes' => '2027-01-15',
            'fecha_em' => '2027-01-15', 'vence_em' => '2027-01-22',
        ]));
    }

    public function testRecusaMesmoFormularioDuasVezes(): void
    {
        $this->lancamento('pessoal', 'formulario-1');

        $this->assertRecusa(self::DUPLICADO, fn() => $this->lancamento('pessoal', 'formulario-1'));
    }

    public function testRecusaRetiradaDoSocioDuasVezesNoMesmoPerfil(): void
    {
        $this->lancamento('vr', 'retirada-1', 'retirada_socio');

        $this->assertRecusa(self::DUPLICADO, fn() => $this->lancamento('vr', 'retirada-1', 'retirada_socio'));
    }

    public function testRetiradaDoSocioUsaAMesmaChaveNosDoisPerfis(): void
    {
        $this->lancamento('vr', 'retirada-2', 'retirada_socio');
        $this->lancamento('pessoal', 'retirada-2', 'retirada_socio');

        $this->addToAssertionCount(1);
    }

    public function testRecusaMesmaRecorrenciaDuasVezesNoMes(): void
    {
        $perfil = $this->ids['perfil_pessoal'];
        $recorrencia = $this->gravar('recorrencias', [
            'perfil_id' => $perfil, 'nome' => 'Internet', 'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['categoria_pessoal'], 'valor_centavos' => 10000, 'dia_vencimento' => 10,
            'inicia_em' => '2027-01-01',
        ]);
        $conta = fn() => $this->gravar('contas_a_pagar', [
            'perfil_id' => $perfil, 'recorrencia_id' => $recorrencia, 'nome' => 'Internet',
            'categoria_id' => $this->ids['categoria_pessoal'], 'valor_centavos' => 10000,
            'competencia' => '2027-01-01', 'vence_em' => '2027-01-10',
        ]);
        $conta();

        $this->assertRecusa(self::DUPLICADO, $conta);
    }

    public function testRecusaMesmaFaturaDuasVezesNoMes(): void
    {
        $perfil = $this->ids['perfil_pessoal'];
        $contaCartao = $this->gravar('contas', ['perfil_id' => $perfil, 'tipo' => 'cartao', 'nome' => 'Cartão']);
        $cartao = $this->gravar('cartoes', [
            'perfil_id' => $perfil, 'conta_id' => $contaCartao, 'limite_centavos' => 100000,
            'dia_fechamento' => 1, 'dia_vencimento' => 10,
        ]);
        $fatura = fn() => $this->gravar('faturas', [
            'perfil_id' => $perfil, 'cartao_id' => $cartao, 'mes' => '2027-01-01',
            'fecha_em' => '2027-01-01', 'vence_em' => '2027-01-10',
        ]);
        $fatura();

        $this->assertRecusa(self::DUPLICADO, $fatura);
    }

    public function testRecusaPerfilRepetidoParaOMesmoUsuario(): void
    {
        $this->assertRecusa(self::DUPLICADO, fn() => $this->gravar('perfis', [
            'user_id' => $this->ids['usuario'], 'codigo' => 'pessoal',
        ]));
    }

    public function testRecusaApagarContaComMovimentacao(): void
    {
        $lancamento = $this->lancamento('pessoal');
        $this->linha($lancamento, ['conta_id' => $this->ids['conta_pessoal'], 'valor_centavos' => -8200]);

        $this->assertRecusa(
            self::TEM_DEPENDENTE,
            fn() => $this->conexao->delete('contas', ['id' => $this->ids['conta_pessoal']]),
        );
    }
}
