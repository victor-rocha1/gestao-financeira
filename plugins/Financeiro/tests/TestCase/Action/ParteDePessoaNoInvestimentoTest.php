<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Action;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\AtualizarSaldoDoInvestimento;
use Financeiro\Action\CadastrarConta;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\Exception\ContaComMovimentacaoException;
use Financeiro\Action\Exception\InvestimentoRecusadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarConta;
use Financeiro\Model\Entity\Investimento;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeInvestimentos;
use Financeiro\Service\SaldosDasContas;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Investimento com parte de outra pessoa (HU-25): 20% da aplicação é da Conta mae. O dinheiro
 * dela anda em linhas na conta dela, guardado no banco ou na aplicação. Hoje é 14 de maio de
 * 2027. Dados fictícios.
 */
class ParteDePessoaNoInvestimentoTest extends TestCase
{
    use DadosDoPerfilTrait;

    private const HOJE = '2027-05-14';

    private GravarLancamento $gravar;

    private int $envio = 20;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarDados();
        $this->gravar = new GravarLancamento(new Date(self::HOJE), $this->ids['usuario']);
        // Ela tem R$ 200,00 guardados na Conta bradesco.
        (new MovimentarConta($this->gravar))->entrada([
            'valor_centavos' => 20000,
            'data' => new Date('2027-05-02'),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
            'conta_id' => $this->ids['conta_bradesco'],
            'pessoa_id' => $this->ids['conta_mae'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        parent::tearDown();
    }

    private function cadastro(): CadastrarInvestimento
    {
        return new CadastrarInvestimento($this->gravar, new Date(self::HOJE), $this->ids['usuario']);
    }

    /**
     * @param array<string, mixed> $troca
     * @return array<string, mixed>
     */
    private function dados(array $troca = []): array
    {
        return $troca + [
            'nome' => 'Aplicação de exemplo',
            'banco' => 'bradesco',
            'tipo' => 'cdb',
            'objetivo_id' => '',
            'resgate' => 'no_dia',
            'vence_em' => '',
            'pessoa_conta_id' => (string)$this->ids['conta_mae'],
            'parte_pessoa' => '20',
            'valor' => '500,00',
            'conta_origem_id' => (string)$this->ids['conta_bradesco'],
            'data' => '2027-05-04',
            'chave_envio' => self::chave($this->envio++),
        ];
    }

    /**
     * @param array<string, mixed> $troca
     */
    private function cadastrar(array $troca = []): Investimento
    {
        $investimento = $this->cadastro()->criar($this->dados($troca));
        $this->assertSame([], $investimento->getErrors());
        $this->ids['conta_aplicacao'] ??= $investimento->conta_id;

        return $investimento;
    }

    private function mover(string $operacao, Investimento $investimento, int $centavos): Lancamento
    {
        return (new AplicarOuResgatar($this->gravar, new Date(self::HOJE)))->$operacao([
            'valor_centavos' => $centavos,
            'data' => new Date(self::HOJE),
            'descricao' => null,
            'conta_id' => $this->ids['conta_bradesco'],
            'investimento_id' => $investimento->id,
            'chave_envio' => self::chave($this->envio++),
        ]);
    }

    private function informar(int $centavos): Lancamento
    {
        return $this->saldoInformado()->atualizar('cdb.bradesco', $centavos, self::chave($this->envio++));
    }

    private function saldoInformado(): AtualizarSaldoDoInvestimento
    {
        return new AtualizarSaldoDoInvestimento($this->gravar, new Date(self::HOJE));
    }

    /**
     * O dinheiro dela guardado no banco e na aplicação.
     *
     * @return array{int, int}
     */
    private function dela(): array
    {
        $saldos = new SaldosDasContas();

        return [
            $saldos->disponivel($this->ids['conta_bradesco'], $this->ids['conta_mae']),
            $saldos->disponivel($this->ids['conta_aplicacao'], $this->ids['conta_mae']),
        ];
    }

    public function testCadastraComAParteEAAplicacaoInicialJaSaiDividida(): void
    {
        $investimento = $this->cadastrar();

        $this->assertSame([$this->ids['conta_mae'], 20], [$investimento->pessoa_conta_id, $investimento->parte_pessoa]);
        $this->assertSame([-30000, 50000], [$this->saldo('bradesco'), $this->saldo('aplicacao')]);
        $this->assertSame([10000, 10000], $this->dela());
    }

    public function testSemPessoaSaoSoDuasLinhas(): void
    {
        $investimento = $this->cadastrar(['pessoa_conta_id' => '', 'parte_pessoa' => '']);

        $this->assertNull($investimento->pessoa_conta_id);
        $this->assertCount(2, $this->mover('aplicar', $investimento, 10000)->linhas);
        $this->assertSame([20000, 0], $this->dela());
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidos(): array
    {
        return [
            'pessoa sem a porcentagem' => [['parte_pessoa' => ''], 'parte_pessoa', 'Informe a parte dela, de 1 a 99.'],
            'zero' => [['parte_pessoa' => '0'], 'parte_pessoa', 'Informe a parte dela, de 1 a 99.'],
            'cem' => [['parte_pessoa' => '100'], 'parte_pessoa', 'Informe a parte dela, de 1 a 99.'],
            'com vírgula' => [['parte_pessoa' => '12,5'], 'parte_pessoa', 'Informe a parte dela, de 1 a 99.'],
            'porcentagem sem a pessoa' => [['pessoa_conta_id' => ''], 'pessoa_conta_id', 'Escolha de quem é a parte.'],
        ];
    }

    /**
     * @param array<string, string> $troca
     */
    #[DataProvider('invalidos')]
    public function testParteInvalidaNaoGrava(array $troca, string $campo, string $mensagem): void
    {
        $investimento = $this->cadastro()->criar($this->dados($troca));

        $this->assertSame([$mensagem], array_values($investimento->getError($campo)));
        $this->assertSame(0, $this->contar('investimentos'));
    }

    public function testSoPessoaAtivaDoPerfil(): void
    {
        $arquivada = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'pessoa', 'nome' => 'Arquivada', 'arquivada_em' => '2027-05-01 10:00:00']);
        $daEmpresa = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_vr'], 'tipo' => 'pessoa', 'nome' => 'Da empresa']);

        foreach ([$this->ids['conta_inter'], $arquivada, $daEmpresa] as $conta) {
            $investimento = $this->cadastro()->criar($this->dados(['pessoa_conta_id' => (string)$conta]));
            $this->assertSame(['Escolha de quem é a parte.'], array_values($investimento->getError('pessoa_conta_id')));
        }
    }

    public function testSemDinheiroDelaNaContaRecusaENadaFica(): void
    {
        $investimento = $this->cadastro()->criar($this->dados(['valor' => '1.500,00']));

        $this->assertSame([sprintf(
            'A parte dela nesta aplicação é %s (20%%), e ela tem %s em Conta bradesco. Lance o dinheiro dela em Movimentar conta antes.',
            Formatador::formatarMoeda(30000),
            Formatador::formatarMoeda(20000),
        )], array_values($investimento->getError('valor')));
        $this->assertSame([0, 1], [$this->contar('investimentos'), $this->contar('lancamentos')]);
    }

    public function testAParteSoMudaSemRegistros(): void
    {
        $vazia = $this->cadastrar(['nome' => 'Sem registros', 'valor' => '']);
        $vazia = $this->cadastro()->editar($vazia->id, $this->dados(['nome' => 'Sem registros', 'parte_pessoa' => '30']));
        $this->assertSame([[], 30], [$vazia->getErrors(), $vazia->parte_pessoa]);

        $comRegistros = $this->cadastrar();
        $mudou = $this->cadastro()->editar($comRegistros->id, $this->dados(['parte_pessoa' => '30']));
        $this->assertSame(
            ['A parte não muda depois do primeiro registro. Se errou, exclua a aplicação e cadastre de novo.'],
            array_values($mudou->getError('pessoa_conta_id')),
        );
        // Sem os campos (o formulário não os mostra mais) ou com os mesmos valores, salva o resto.
        $dados = array_diff_key($this->dados(['nome' => 'Outro nome']), ['pessoa_conta_id' => 1, 'parte_pessoa' => 1]);
        $this->assertSame([], $this->cadastro()->editar($comRegistros->id, $dados)->getErrors());
        $this->assertSame([], $this->cadastro()->editar($comRegistros->id, $this->dados())->getErrors());
        $this->assertSame(20, $this->cadastro()->buscar($comRegistros->id)->parte_pessoa);

        // Excluído, o registro ainda volta pelo Desfazer com a divisão antiga: a parte segue travada.
        $aporte = (new ListaDeInvestimentos())->detalhe($comRegistros->id, new Date(self::HOJE))['registros'][0]['lancamento_id'];
        $this->gravar->excluir($aporte, 1);
        $this->assertNotSame([], $this->cadastro()->editar($comRegistros->id, $this->dados(['parte_pessoa' => '30']))->getErrors());
    }

    /**
     * Ela retira o que tem no banco.
     */
    private function retirarDela(int $centavos): void
    {
        (new MovimentarConta($this->gravar))->retirada([
            'valor_centavos' => $centavos,
            'data' => new Date(self::HOJE),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
            'conta_id' => $this->ids['conta_bradesco'],
            'destino_id' => $this->ids['conta_mae'],
            'pessoa_id' => $this->ids['conta_mae'],
        ]);
    }

    private function recusa(callable $operacao): string
    {
        $antes = $this->dela();
        try {
            $operacao();
        } catch (LancamentoRecusadoException | InvestimentoRecusadoException $recusado) {
            $this->assertSame($antes, $this->dela());

            return $recusado->getMessage();
        }
        $this->fail('Devia recusar.');
    }

    public function testExcluirEDesfazerNaoDeixamODinheiroDelaNegativo(): void
    {
        $usado = 'O dinheiro dela já foi usado depois disto: exclua antes a retirada ou o resgate dela.';
        $investimento = $this->cadastrar();
        $acao = new AplicarOuResgatar($this->gravar, new Date(self::HOJE));

        // O aporte sai, ela retira tudo do banco: o Desfazer não tem mais de onde tirar.
        $aporte = $this->mover('aplicar', $investimento, 25000);
        $excluido = $acao->excluir($aporte->id, $aporte->versao);
        $this->retirarDela(10000);
        $this->assertSame($usado, $this->recusa(fn() => $acao->conferirRestauracao($excluido)));

        // O resgate pôs dinheiro dela no banco e ela já retirou: nem ele nem a aplicação saem.
        $resgate = $this->mover('resgatar', $investimento, 50000);
        $this->retirarDela(10000);
        $this->assertSame($usado, $this->recusa(fn() => $acao->excluir($resgate->id, $resgate->versao)));
    }

    public function testExcluirEDesfazerAAplicacaoTambemConferemODinheiroDela(): void
    {
        $usado = 'O dinheiro dela já foi usado depois disto: exclua antes a retirada ou o resgate dela.';
        $investimento = $this->cadastrar();
        $this->informar(60000);
        $this->mover('resgatar', $investimento, 60000);
        $this->retirarDela(22000);
        // Sem a aplicação, o rendimento que ela já retirou não teria existido.
        $this->assertSame($usado, $this->recusa(fn() => $this->cadastro()->excluir($investimento->id)));
        $this->assertNull($this->cadastro()->buscar($investimento->id)->excluida_em);
    }

    public function testDesfazerAExclusaoDaAplicacaoComODinheiroDelaJaRetirado(): void
    {
        $investimento = $this->cadastrar();
        $this->cadastro()->excluir($investimento->id);
        $this->retirarDela(20000);

        $this->recusa(fn() => $this->cadastro()->restaurar($investimento->id));
    }

    public function testExcluirOSaldoNaoDeixaCentavoNegativoDela(): void
    {
        $investimento = $this->cadastrar(['parte_pessoa' => '33', 'valor' => '1,01']);
        $rendimento = $this->informar(102);
        $this->mover('resgatar', $investimento, 101);

        $this->recusa(fn() => $this->saldoInformado()->excluir($investimento->id, $rendimento->id));
        $this->recusa(fn() => $this->saldoInformado()->conferirDesfazer($rendimento, 'excluir'));
    }

    public function testRendimentoTodoDelaFicaNaOutraAplicacaoAoExcluirUma(): void
    {
        $dados = ['parte_pessoa' => '33', 'valor' => '1,01'];
        $investimento = $this->cadastrar($dados);
        $outra = $this->cadastrar(['nome' => 'Outra dividida'] + $dados);
        $rendimento = $this->informar(204);
        $this->assertSame([], array_filter(array_map(fn($linha) => $linha->categoria_id, $rendimento->linhas)));

        $this->cadastro()->excluir($investimento->id);

        $this->assertSame(102, (new SaldosDasContas())->saldoDe($outra->conta_id));
        $this->assertSame(34, (new SaldosDasContas())->disponivel($outra->conta_id, $this->ids['conta_mae']));
    }

    public function testAplicarEResgatarDividemNaProporcao(): void
    {
        $investimento = $this->cadastrar();

        $aplicado = $this->mover('aplicar', $investimento, 25000);
        $this->assertCount(4, $aplicado->linhas);
        $this->assertSame([5000, 15000], $this->dela());

        $this->mover('resgatar', $investimento, 30000);
        $this->assertSame([-25000, 45000], [$this->saldo('bradesco'), $this->saldo('aplicacao')]);
        $this->assertSame([11000, 9000], $this->dela());
    }

    public function testAplicarSemDinheiroDelaRecusa(): void
    {
        $investimento = $this->cadastrar();

        $this->expectException(LancamentoRecusadoException::class);
        $this->expectExceptionMessage('Lance o dinheiro dela em Movimentar conta antes.');
        $this->mover('aplicar', $investimento, 50010);
    }

    public function testResgatarTudoZeraAParteDela(): void
    {
        $investimento = $this->cadastrar(['parte_pessoa' => '33', 'valor' => '500,01']);
        $this->informar(50004);

        $this->mover('resgatar', $investimento, 50004);

        $this->assertSame([0, 0], [$this->saldo('aplicacao'), $this->dela()[1]]);
        $this->cadastro()->arquivar($investimento->id);
        $this->assertNotNull($this->cadastro()->buscar($investimento->id)->conta?->arquivada_em);
    }

    public function testORendimentoSeDivideESoAMinhaParteEMinha(): void
    {
        $this->cadastrar();

        $rendimento = $this->informar(52000);

        $this->assertSame([52000, 10400], [$this->saldo('aplicacao'), $this->dela()[1]]);
        $this->assertSame([-1600], array_values(array_filter(array_map(
            fn($linha) => $linha->categoria_id === null ? null : $linha->valor_centavos,
            $rendimento->linhas,
        ))));
        // Caiu: a queda também se divide.
        $this->informar(51000);
        $this->assertSame(10200, $this->dela()[1]);
    }

    public function testRendimentoDaCategoriaSoDivideAQueTemParte(): void
    {
        $this->cadastrar();
        $minha = $this->cadastrar(['nome' => 'Só minha', 'pessoa_conta_id' => '', 'parte_pessoa' => '']);

        $rendimento = $this->informar(102000);

        $this->assertSame(51000, $this->saldo('aplicacao'));
        $this->assertSame(10200, $this->dela()[1]);
        $this->assertSame(0, (new SaldosDasContas())->disponivel($minha->conta_id, $this->ids['conta_mae']));
        $this->assertSame(0, array_sum(array_map(fn($linha) => $linha->valor_centavos, $rendimento->linhas)));
    }

    public function testExcluirUmaAplicacaoTiraSoAParteDelaNaquela(): void
    {
        $investimento = $this->cadastrar();
        $outra = $this->cadastrar(['nome' => 'Outra dividida']);
        $this->informar(104000);
        $guardado = fn(int $conta): int => (new SaldosDasContas())->disponivel($conta, $this->ids['conta_mae']);
        $this->assertSame([10400, 10400], [$guardado($investimento->conta_id), $guardado($outra->conta_id)]);

        $this->cadastro()->excluir($investimento->id);
        $this->assertSame([0, 0], [$this->saldo('aplicacao'), $guardado($investimento->conta_id)]);
        $this->assertSame(10400, $guardado($outra->conta_id));

        $this->cadastro()->restaurar($investimento->id);
        $this->assertSame([10400, 10400], [$guardado($investimento->conta_id), $guardado($outra->conta_id)]);
    }

    public function testODesfazerDoSaldoNaoConfundeOutroMovimentoDela(): void
    {
        $this->cadastrar();
        $outra = $this->cadastrar(['nome' => 'Em outro tipo', 'tipo' => 'cripto']);
        $rendimento = $this->informar(52000);
        // Um resgate dela em outra aplicação não tem nada com este saldo.
        $this->mover('resgatar', $outra, 1000);

        $this->saldoInformado()->conferirDesfazer($rendimento, 'excluir');
        $excluido = $this->gravar->excluir($rendimento->id, $rendimento->versao);
        $this->assertSame(10000, $this->dela()[1]);
        $this->saldoInformado()->conferirDesfazer($excluido, 'restaurar');
        $this->assertSame(10400, $this->gravar->restaurar($excluido->id, $excluido->versao) ? $this->dela()[1] : null);
    }

    public function testOsNumerosSeparamAMinhaParteDaDela(): void
    {
        $investimento = $this->cadastrar();
        $this->cadastrar(['nome' => 'Só minha', 'banco' => 'inter', 'pessoa_conta_id' => '', 'parte_pessoa' => '', 'conta_origem_id' => (string)$this->ids['conta_inter'], 'valor' => '100,00']);
        $this->informar(52000);
        $this->mover('resgatar', $investimento, 26000);

        $lista = new ListaDeInvestimentos();
        $detalhe = $lista->detalhe($investimento->id, new Date(self::HOJE));
        $this->assertSame([26000, 25000, 1000], [$detalhe['saldo'], $detalhe['aplicado'], $detalhe['rendeu']]);
        $this->assertSame(['nome' => 'Conta mae', 'porcentagem' => 20, 'saldo' => 5200, 'aplicado' => 5000, 'rendeu' => 200], $detalhe['parte']);
        // A outra conta de um registro é a de onde o dinheiro veio, nunca a pessoa.
        $this->assertSame(['Conta bradesco', null, 'Conta bradesco'], array_column($detalhe['registros'], 'outraConta'));

        $resumo = $lista->resumo(new Date(self::HOJE));
        $this->assertSame([30800, 30000, 800], [$resumo['saldo'], $resumo['aplicado'], $resumo['rendeu']]);
        $this->assertSame([0, 0, 0, 0, 30800], array_column($resumo['evolucao'], 'valor'));
        // O total do banco é o da aplicação inteira, como no aplicativo do banco.
        $this->assertSame([10000, 26000], array_column($resumo['bancos'], 'total'));
        $this->assertNull($resumo['bancos'][0]['itens'][0]['parte']);
        $this->assertSame(26000, $lista->atualizaveis()['cdb.bradesco']['saldo']);
    }

    public function testContasBancariasMostramODinheiroDelaNaAplicacaoSemMudarOMeu(): void
    {
        $antes = (new SaldosDasContas())->resumo()['seu'];
        $this->cadastrar();

        $resumo = (new SaldosDasContas())->resumo();
        $this->assertSame([['Conta bradesco', 10000], ['Aplicação de exemplo', 10000]], array_map(
            fn(array $onde): array => [$onde['conta']->nome, $onde['valor']],
            $resumo['pessoas'][0]['guardado'],
        ));
        $this->assertSame([10000, $antes - 40000], [$resumo['daPessoa'], $resumo['seu']]);
    }

    public function testPessoaComParteNumaAplicacaoNaoSeExclui(): void
    {
        $pessoa = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'pessoa', 'nome' => 'Outra pessoa']);
        $this->cadastrar(['pessoa_conta_id' => (string)$pessoa, 'valor' => '']);

        $this->expectException(ContaComMovimentacaoException::class);
        (new CadastrarConta())->apagar($pessoa);
    }
}
