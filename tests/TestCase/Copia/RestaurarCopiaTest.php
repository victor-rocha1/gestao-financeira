<?php
declare(strict_types=1);

namespace App\Test\TestCase\Copia;

use App\Copia\CopiaDeSeguranca;
use App\Copia\CopiaInvalida;
use App\Copia\RestaurarCopia;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Exception;
use Financeiro\Action\GravarLancamento;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * Restaurar uma cópia (HT-08): num banco vazio, volta tudo com os mesmos saldos; num banco com
 * dados, mostra antes o que muda e guarda uma cópia do que estava no ar. Dados fictícios.
 */
class RestaurarCopiaTest extends TestCase
{
    use DadosDoPerfilTrait;
    use PastaDeCopiasTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->abrirPastaDeCopias();
        $this->criarDados();
        $this->lancar(8200, 1);
        $this->lancar(1550, 2);
        $this->inserir('historico_alteracoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'entidade' => 'lancamentos',
            'entidade_id' => 1,
            'acao' => 'edicao',
            'criado_em' => '2027-01-10 10:00:00',
            'antes' => '{"descricao":"Pão \"doce\""}',
        ]);
    }

    protected function tearDown(): void
    {
        $this->conexao->execute('SET FOREIGN_KEY_CHECKS = 1');
        $this->apagarDados();
        $this->fecharPastaDeCopias();
        parent::tearDown();
    }

    private function agora(): DateTime
    {
        return new DateTime('2027-05-14 10:00:00', 'America/Sao_Paulo');
    }

    private function lancar(int $centavos, int $chave): void
    {
        (new GravarLancamento(new Date('2027-05-14')))->criar($this->despesa($centavos, 'inter', $chave));
    }

    /**
     * @return array<string, mixed>
     */
    private function copiar(): array
    {
        $copia = new CopiaDeSeguranca();

        return $copia->ler($copia->gerar($this->agora(), 'diaria'));
    }

    private function esvaziar(): void
    {
        $this->conexao->execute('SET FOREIGN_KEY_CHECKS = 0');
        foreach ((new CopiaDeSeguranca())->nomesDasTabelas() as $tabela) {
            $this->conexao->execute("DELETE FROM $tabela");
        }
        $this->conexao->execute('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * @return array<string, mixed> Tudo o que está no banco, tabela por tabela.
     */
    private function banco(): array
    {
        return (new CopiaDeSeguranca())->fotografar($this->agora())['tabelas'];
    }

    public function testNumBancoVazioVoltaTudoComOsMesmosSaldos(): void
    {
        $antes = $this->banco();
        $saldo = $this->saldo('inter');
        $this->assertSame(-9750, $saldo);
        $dados = $this->copiar();
        $this->esvaziar();
        $this->assertSame(0, $this->saldo('inter'));

        (new RestaurarCopia())->aplicar($dados, $this->agora());

        $this->assertSame($saldo, $this->saldo('inter'));
        $this->assertSame($antes, $this->banco());
        $this->assertSame('1', (string)$this->conexao->execute('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn(0));
        $this->assertCount(1, $this->arquivosDeCopia(), 'Um banco vazio não precisa da cópia de antes.');
    }

    public function testVoltaAoDiaDaCopiaEGuardaOQueEstavaNoAr(): void
    {
        $dados = $this->copiar();
        $this->lancar(99900, 3);
        $depois = $this->banco();

        (new RestaurarCopia())->aplicar($dados, $this->agora());

        $this->assertSame(-9750, $this->saldo('inter'));
        $this->assertSame(['copia-2027-05-14-100000-antes.copia', 'copia-2027-05-14-100000-diaria.copia'], $this->arquivosDeCopia());

        // E a de antes desfaz a restauração.
        $copia = new CopiaDeSeguranca();
        (new RestaurarCopia())->aplicar($copia->ler($copia->listar()[1]['caminho']), $this->agora());
        $this->assertSame($depois, $this->banco());
    }

    public function testQuemEstaUsandoContinuaEntrandoComAContaDeAgora(): void
    {
        $dados = $this->copiar();
        $this->conexao->update(
            'users',
            ['email' => 'nova@exemplo.invalido', 'google_id' => 'g-novo', 'versao_sessao' => 7, 'tema' => 'escuro'],
            ['id' => $this->ids['usuario']],
        );

        (new RestaurarCopia())->aplicar($dados, $this->agora());

        $usuario = $this->conexao->execute('SELECT * FROM users WHERE id = ?', [$this->ids['usuario']])->fetch('assoc');
        $this->assertSame(
            ['nova@exemplo.invalido', 'g-novo', 7, 'claro'],
            [$usuario['email'], $usuario['google_id'], (int)$usuario['versao_sessao'], $usuario['tema']],
        );
    }

    public function testMostraOQueMudaSemMudarNada(): void
    {
        $dados = $this->copiar();
        $this->lancar(99900, 3);
        $antes = $this->banco();

        $comparacao = (new RestaurarCopia())->comparar($dados);

        $this->assertSame($antes, $this->banco());
        $this->assertSame('2027-05-14 10:00:00', $comparacao['criada_em']->format('Y-m-d H:i:s'));
        $registros = array_column($comparacao['registros'], null, 'nome');
        $this->assertSame(['nome' => 'Lançamentos', 'agora' => 3, 'copia' => 2], $registros['Lançamentos']);
        $saldos = array_column($comparacao['saldos'], null, 'nome');
        $this->assertSame(-109650, $saldos['Conta inter']['agora']);
        $this->assertSame(-9750, $saldos['Conta inter']['copia']);
        $this->assertSame('pessoal', $saldos['Conta inter']['perfil']);
        $this->assertArrayHasKey('Conta da empresa', $saldos);
        $this->assertArrayNotHasKey('Conta patrimonio', $saldos);
    }

    public function testRecusaCopiaDeOutraVersaoDoSistemaOuSemUsuario(): void
    {
        $dados = $this->copiar();
        $antes = $this->banco();
        $outra = $dados;
        $outra['migracoes'][] = '20990101000001';
        $velha = $dados;
        array_pop($velha['migracoes']);
        $vazia = $dados;
        $vazia['tabelas']['users']['linhas'] = [];
        $semTabela = $dados;
        unset($semTabela['tabelas']['contas']);

        foreach ([$outra, $velha, $vazia, $semTabela] as $caso) {
            try {
                (new RestaurarCopia())->aplicar($caso, $this->agora());
                $this->fail('Aceitou uma cópia que não serve.');
            } catch (CopiaInvalida) {
                $this->assertSame($antes, $this->banco());
            }
        }
    }

    public function testErroNoMeioDesfazTudo(): void
    {
        $dados = $this->copiar();
        $this->lancar(99900, 3);
        $antes = $this->banco();
        // A última tabela (users) com uma linha repetida: as outras já foram trocadas.
        $dados['tabelas']['users']['linhas'][] = $dados['tabelas']['users']['linhas'][0];

        try {
            (new RestaurarCopia())->aplicar($dados, $this->agora());
            $this->fail('A linha repetida passou.');
        } catch (CopiaInvalida $erro) {
            $this->fail($erro->getMessage());
        } catch (Exception) {
            $this->assertSame($antes, $this->banco());
        }
        $this->assertSame('1', (string)$this->conexao->execute('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn(0));
    }
}
