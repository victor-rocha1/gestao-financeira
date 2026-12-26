<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\Database\Exception\MissingConnectionException;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Model\PerfilAberto;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * Início do Pessoal (HU-35; Figma: Co-dashboard, Co-dashboard-faturas-abertas e Co-estado-*):
 * o dinheiro disponível no mês, com a composição, o resumo do mês e, à parte, os investimentos. Só abre com login.
 * Hoje é 14 de maio de 2027; o cartão de exemplo fecha dia 8 e vence dia 16. Valores fictícios.
 */
class InicioControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LerHtmlTrait;

    private ?Chronos $antes = null;

    private int $envio = 300;

    private int $cartao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        $this->conexao->update('perfis', ['abertura_passo' => 8, 'abertura_concluida_em' => '2026-12-31 12:00:00'], ['id' => $this->ids['perfil_pessoal']]);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão Exemplo', 'banco' => 'inter']);
        $this->cartao = $this->inserir('cartoes', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'conta_id' => $conta,
            'conta_pagamento_id' => $this->ids['conta_inter'],
            'limite_centavos' => 900000,
            'dia_fechamento' => 8,
            'dia_vencimento' => 16,
        ]);
        PerfilAberto::limpar();
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        Chronos::setTestNow($this->antes);
        parent::tearDown();
    }

    private function pagina(): string
    {
        return (string)$this->_response->getBody();
    }

    private function gravar(): GravarLancamento
    {
        PerfilAberto::definir($this->ids['perfil_pessoal']);

        return new GravarLancamento(new Date('2027-05-14'), $this->ids['usuario']);
    }

    private function receita(int $centavos, string $data = '2027-05-02', string $conta = 'inter'): void
    {
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'receita',
            'data' => $data,
            'descricao' => 'Entrada de teste',
            'valor_total_centavos' => $centavos,
            'linhas' => [
                ['conta_id' => $this->ids["conta_$conta"], 'valor_centavos' => $centavos],
                ['categoria_id' => $this->ids['categoria_salario'], 'valor_centavos' => -$centavos, 'competencia' => substr($data, 0, 8) . '01'],
            ],
        ]);
    }

    private function comprar(int $centavos, string $data, int $parcelas = 1): void
    {
        (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $this->ids['categoria_refeicao'],
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ]);
    }

    private function contaFixa(string $nome, int $dia, int $centavos): void
    {
        $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => $nome,
            'tipo' => 'conta_fixa',
            'categoria_id' => $this->ids['categoria_refeicao'],
            'conta_id' => $this->ids['conta_inter'],
            'valor_centavos' => $centavos,
            'dia_vencimento' => $dia,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
            'created_at' => '2027-05-01 09:00:00',
        ]);
    }

    /**
     * O exemplo da Arquitetura: 5.000 nas contas, 1.000 de reserva, 800 de fatura fechada, 600
     * de fatura em curso e 900 de contas pendentes dão 1.700 livres.
     */
    private function exemplo(): void
    {
        $this->receita(500000);
        $this->inserir('reservas', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $this->ids['conta_inter'], 'nome' => 'Seguro do carro', 'valor_centavos' => 100000]);
        $this->comprar(80000, '2027-04-20');
        $this->comprar(60000, '2027-05-10');
        $this->contaFixa('Condomínio', 10, 90000);
    }

    public function testSemLoginVaiParaAEntrada(): void
    {
        $this->_session = [];
        $this->get('/pessoal');

        $this->assertRedirectContains('/entrar?redirect=%2Fpessoal');
    }

    public function testSemAberturaLevaAteEla(): void
    {
        $this->conexao->update('perfis', ['abertura_passo' => 1, 'abertura_concluida_em' => null], ['id' => $this->ids['perfil_pessoal']]);

        $this->get('/pessoal');

        $this->assertResponseOk();
        $this->assertStringContainsString('Comece pela Abertura', $this->pagina());
        $this->assertStringNotContainsString('Disponível para usar', $this->pagina());
    }

    public function testDisponivelNoMesComAComposicao(): void
    {
        $this->exemplo();

        $this->get('/pessoal');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertSame(['Maio de 2027'], $this->textos($html, '//h1'));
        $this->assertContains('Disponível para usar em maio', $this->textos($html, '//h2'));
        $this->assertSame(['R$ 1.700,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre')]"));
        $this->assertStringContainsString('Precisa durar até o 5º dia útil de junho (7).', $html);
        $this->assertStringContainsString('É o que você ainda pode gastar: os R$ 5.000,00 que tem nas contas menos o que já tem destino.', $html);
        $legenda = $this->textos($html, "//ul[@class='inicio__legenda']/li//span[@class='inicio__item']");
        $this->assertSame([
            'DisponívelR$ 1.700,00para gastar',
            'Faturas Exemplo− R$ 1.400,00maio e junho',
            'Reservado− R$ 1.000,00seguro do carro',
            'Contas− R$ 900,00ainda não pagas',
        ], $legenda);
        $this->assertStringContainsString('Nas contas: R$ 5.000,00', $html);
        // O detalhe das faturas abre ao tocar (Figma: Co-dashboard-faturas-abertas).
        $this->assertCount(1, $this->nos($html, "//details[@class='inicio__detalhe']/summary"));
        $this->assertStringContainsString('O que entra nas faturas', $html);
        $this->assertStringContainsString('Exemplo, fatura de maio', $html);
        $this->assertStringContainsString('Fechada, vence em 16 de maio', $html);
        $this->assertStringContainsString('Em aberto, vence em 16 de junho', $html);
    }

    public function testLivreNegativoAparecemComoFaltam(): void
    {
        $this->receita(100000);
        $this->contaFixa('Aluguel', 20, 160000);

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertContains('Faltam para fechar maio', $this->textos($html, '//h2'));
        $this->assertSame(['R$ 600,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre--negativo')]"));
        $this->assertStringContainsString('Os compromissos passam dos R$ 1.000,00 que você tem nas contas.', $html);
    }

    private function guardarDaMae(int $centavos): void
    {
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-05-03',
            'descricao' => 'Dinheiro guardado',
            'valor_total_centavos' => $centavos,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => $centavos],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -$centavos, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
            ],
        ]);
    }

    public function testDinheiroDaMaeNaoApareceNoInicio(): void
    {
        $this->receita(300000);
        $this->receita(20000, '2027-05-02', 'bradesco');
        $this->guardarDaMae(30700);

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertSame(['R$ 3.200,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre')]"));
        $this->assertStringContainsString('É o que você ainda pode gastar: os R$ 3.200,00 que tem nas contas.', $html);
        $this->assertSame(
            ['R$ 200,00na conta'],
            $this->textos($html, "//section[@aria-label='bradesco']//*[@class='inicio__direita']"),
        );
        $inicio = $this->textos($html, "//div[@class='inicio']")[0];
        $this->assertStringNotContainsString('307,00', $inicio);
        $this->assertStringNotContainsString('507,00', $inicio, 'Nem somado ao saldo do banco.');
        $this->assertStringNotContainsStringIgnoringCase('sua mãe', $inicio);
        $this->assertStringNotContainsStringIgnoringCase('Conta mae', $inicio);

        // Nos detalhes, continua.
        $this->get('/pessoal/contas-bancarias');
        $this->assertResponseContains('307,00');
    }

    public function testInvestimentoFicaSeparadoDoDisponivel(): void
    {
        $this->receita(300000);
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Reserva de exemplo', 'banco' => 'inter', 'entra_no_livre' => 1]);
        $id = $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $aplicacao, 'tipo' => 'cdb', 'resgate' => 'no_dia']);
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => '2027-05-04',
            'valor_total_centavos' => 50000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -50000],
                ['conta_id' => $aplicacao, 'valor_centavos' => 50000],
            ],
        ]);

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertSame(['R$ 2.500,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre')]"));
        $this->assertStringContainsString('O limite do cartão e o que está investido não entram.', $html);
        $secao = "//section[@aria-labelledby='investimentos-titulo']";
        $this->assertSame(['R$ 500,00', '+ R$ 0,00'], $this->textos($html, $secao . '//dd'));
        $this->assertCount(1, $this->nos($html, $secao . "//a[@href='/pessoal/investimentos/{$id}']"));
        // Aplicar não é despesa do mês: aparece à parte, em Investido.
        $this->assertSame(['R$ 3.000,00', 'R$ 0,00', 'R$ 500,00', 'R$ 0,00'], $this->textos($html, "//section[@aria-labelledby='mes-titulo']//span[contains(@class,'inicio__valor')]"));
    }

    public function testNumerosDoMesSoComOQueEDoMes(): void
    {
        $this->receita(70000, '2027-04-10');
        $this->exemplo();

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertContains('O mês de maio', $this->textos($html, '//h2'));
        // A receita e a compra de abril ficam fora; falta pagar o condomínio e a fatura de maio.
        $this->assertSame(
            ['R$ 5.000,00', 'R$ 600,00', 'R$ 1.700,00'],
            $this->textos($html, "//section[@aria-labelledby='mes-titulo']//span[contains(@class,'inicio__valor')]"),
        );
        $this->get('/pessoal/contas-a-pagar');
        $this->assertContains('R$ 1.700,00', $this->textos($this->pagina(), "//section[@aria-labelledby='falta-pagar-titulo']//p"), 'O mesmo número de Contas a pagar.');
    }

    public function testCartaoSemBancoNaoUsaACorDoInter(): void
    {
        $this->receita(300000);
        $this->conexao->execute("UPDATE contas SET banco = NULL WHERE tipo = 'cartao'");
        $this->comprar(60000, '2027-05-10');

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertCount(1, $this->nos($html, "//ul[@class='inicio__legenda']//span[contains(@class,'chave--neutro')]"));
        $this->assertCount(1, $this->nos($html, "//section[@aria-label='Cartão Exemplo']//*[contains(@class,'arte-cartao--neutro')]"));
        $this->assertCount(0, $this->nos($html, "//ul[@class='inicio__legenda']//span[contains(@class,'--inter')]"));
    }

    public function testMesSemLancamentoMostraOVazio(): void
    {
        $this->get('/pessoal');

        $this->assertResponseOk();
        $this->assertStringContainsString('Nada lançado em maio', $this->pagina());
        $this->assertStringContainsString('Lançar a primeira', $this->pagina());
        // O checklist da HU-31 continua no Início.
        $this->assertStringContainsString('Nenhuma conta fixa ainda', $this->pagina());
    }

    public function testResumoDoMes(): void
    {
        $this->exemplo();
        $this->comprar(30000, '2027-05-11', 3);
        $this->receita(20000, '2027-05-05', 'bradesco');

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertContains('Seus gastos em maio', $this->textos($html, '//h2'));
        $this->assertStringContainsString('Já pago da conta', $html);
        $this->assertStringContainsString('Compras no Inter', $html);
        $this->assertStringContainsString('Contas, assinaturas e faturas até o fim do mês, já fora do disponível', $html);
        // O cartão: as compras do mês e as faturas de maio (fechada) e junho (aberta).
        $this->assertStringContainsString('em compras em maio', $html);
        $this->assertStringContainsString('Fatura de maio, vence em 16 de maio', $html);
        $this->assertStringContainsString('Fatura de junho, vence em 16 de junho', $html);
        // O banco, com o que entrou no mês.
        $this->assertStringContainsString('Entrou em maio', $html);
        // Os próximos vencimentos: a conta atrasada e a fatura que vence em 2 dias.
        $vencimentos = $this->textos($html, "//a[contains(@class,'inicio__vencimento')]//span[@class='inicio__conta']");
        $this->assertSame(['CondomínioVenceu há 4 dias', 'Fatura ExemploFechada, vence em 2 dias'], $vencimentos);
        $this->assertContains('Onde mais gastei', $this->textos($html, '//h2'));
        $this->assertContains('Patrimônio', $this->textos($html, '//h2'));
        // Os próximos meses: as parcelas de julho e agosto, e a fatura de junho já descontada.
        $this->assertContains('Já comprometido nos próximos meses', $this->textos($html, '//h2'));
        $this->assertStringContainsString('O que você já sabe que vai pagar em cada mês. Não muda o disponível de maio.', $html);
        $this->assertStringContainsString('Contas fixas e assinaturas', $html);
        $this->assertStringContainsString('Parcelas no Exemplo', $html);
        $this->assertStringContainsString('A fatura de junho do Exemplo não está aqui: ela já foi descontada do disponível de maio.', $html);
        $this->assertStringStartsWith('R$ ', $this->textos($html, "//span[@class='inicio__soma']")[0]);
        $this->assertCount(5, $this->nos($html, "//ol[@class='inicio__adiante']/li"));
    }

    public function testABarraDoOrcamentoSoContaAsCategoriasComLimite(): void
    {
        $outra = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => 'Com limite']);
        $this->inserir('orcamentos', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'categoria_id' => $outra,
            'a_partir_de' => '2027-05-01',
            'limite_centavos' => 90000,
        ]);
        $this->receita(500000);
        $this->comprar(12000, '2027-05-10');

        $this->get('/pessoal');

        $this->assertResponseContains('Nas categorias com teto: R$ 0,00 de R$ 900,00 (0%)');
        $this->assertCount(0, $this->nos($this->pagina(), "//*[@aria-labelledby='gastos-titulo']//*[contains(@class,'medidor__valor')]"));
    }

    public function testSemOBancoMostraOErro(): void
    {
        $this->receita(10000);
        // A consulta das reservas falha como sem conexão com o banco.
        $falhar = function (EventInterface $evento): void {
            if ($evento->getSubject()->getAlias() === 'Reservas') {
                throw new MissingConnectionException(['driver' => 'Mysql', 'reason' => 'sem conexão de teste']);
            }
        };
        EventManager::instance()->on('Model.beforeFind', $falhar);

        try {
            $this->get('/pessoal');
        } finally {
            EventManager::instance()->off('Model.beforeFind', $falhar);
        }

        $this->assertResponseOk();
        $this->assertStringContainsString('Não foi possível carregar os dados', $this->pagina());
        $this->assertStringContainsString('Tentar de novo', $this->pagina());
    }
    public function testPrazoAteOFimDoMes(): void
    {
        $this->receita(10000);
        $this->conexao->update('perfis', ['livre_ate' => 'fim_do_mes'], ['id' => $this->ids['perfil_pessoal']]);

        $this->get('/pessoal');

        $this->assertStringContainsString('Precisa durar até o fim de maio.', $this->pagina());
    }

    public function testRendimentoDoMesApareceNosInvestimentos(): void
    {
        $rendimentos = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos']);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Tesouro de exemplo']);
        $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia']);
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'rendimento',
            'data' => '2027-05-10',
            'valor_total_centavos' => 6160,
            'linhas' => [
                ['conta_id' => $conta, 'valor_centavos' => 6160],
                ['categoria_id' => $rendimentos, 'valor_centavos' => -6160, 'competencia' => '2027-05-01'],
            ],
        ]);

        $this->get('/pessoal');

        $this->assertSame(['+ R$ 61,60 em maio'], $this->textos($this->pagina(), "//section[@aria-labelledby='investimentos-titulo']//*[@class='linha__complemento']"));
        $this->assertSame(['R$ 0,00'], $this->textos($this->pagina(), "//p[contains(@class, 'inicio__livre')]"));
    }

    public function testBancoTemAArteDoCartaoEMostraOInvestidoSemSomar(): void
    {
        $this->receita(300000);
        $this->conexao->update('contas', ['banco' => 'inter'], ['id' => $this->ids['conta_inter']]);
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Reserva de exemplo', 'banco' => 'inter']);
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => '2027-05-04',
            'valor_total_centavos' => 100000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -100000],
                ['conta_id' => $aplicacao, 'valor_centavos' => 100000],
            ],
        ]);

        $this->get('/pessoal');

        $painel = "//section[@aria-label='inter']";
        $this->assertCount(1, $this->nos($this->pagina(), "$painel//*[contains(@class,'arte-cartao--inter')]"));
        $this->assertSame(['R$ 2.000,00na conta'], $this->textos($this->pagina(), "$painel//*[@class='inicio__direita']"));
        $this->assertStringContainsString('Mais R$ 1.000,00 investidos neste banco.', $this->textos($this->pagina(), $painel)[0]);
    }

    public function testBarraMostraOQueJaSaiuDaContaPorCategoria(): void
    {
        $this->exemplo();
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'gasto',
            'data' => '2027-05-06',
            'valor_total_centavos' => 20000,
            'linhas' => [
                ['categoria_id' => $this->ids['categoria_refeicao'], 'valor_centavos' => 20000, 'competencia' => '2027-05-01'],
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -20000],
            ],
        ]);

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertStringContainsString('Já saiu da conta em maio: R$ 200,00, sem contar o cartão', $html);
        // A compra de 600 no cartão, da mesma categoria, não entra.
        $this->assertSame(['Categoria refeicaoR$ 200,00'], $this->textos($html, "//ul[contains(@class,'inicio__legenda--gastos')]/li"));
        // O que está nas contas numa barra, com o disponível primeiro e as outras partes da maior
        // para a menor; o que já saiu noutra, logo abaixo, na cor da categoria.
        $grande = "//span[contains(@class,'barra-dividida--grande')]//polygon";
        $this->assertSame(['principal', 'inter', 'reservas', 'pendentes'], $this->coresDoLivre($grande));
        $this->assertSame(['principal', 'inter', 'reservas', 'pendentes', 'cinza'], $this->coresDoLivre('//polygon'));
    }

    /**
     * As cores das partes (barra ou legenda) do quadro do disponível, na ordem.
     *
     * @return list<string>
     */
    private function coresDoLivre(string $caminho): array
    {
        return array_map(
            fn($no): string => (string)preg_replace('/^.*--/', '', $no->getAttribute('class')),
            $this->nos($this->pagina(), "//section[@aria-labelledby='livre-titulo']" . $caminho),
        );
    }

    public function testInvestidoApareceNaDistribuicaoSeparadoDosGastos(): void
    {
        $this->receita(500000);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Reserva de exemplo']);
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'aporte',
            'data' => '2027-05-03',
            'valor_total_centavos' => 80000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -80000],
                ['conta_id' => $conta, 'valor_centavos' => 80000],
            ],
        ]);
        PerfilAberto::limpar();

        $this->get('/pessoal');
        $html = $this->pagina();

        foreach (['Receitas' => 'entrada', 'Despesas' => 'saida', 'Investido' => 'aplicacao'] as $rotulo => $cor) {
            $this->assertCount(1, $this->nos($html, "//li[.//*[.='$rotulo']]//*[@class='inicio__valor valor--$cor']"), $rotulo);
        }
        $this->assertSame(['Receitas', 'Despesas', 'Investido', 'Falta pagar'], $this->textos($html, "//section[.//h2[.='O mês de maio']]//li//*[contains(@class,'inicio__rotulo--forte')]"));
        $bloco = "//section[.//h2[.='Onde mais gastei']]";
        $this->assertSame(['Investido em maio: R$ 800,00'], $this->textos($html, "$bloco//p[contains(@class,'inicio__rotulo--forte')]"));
        $this->assertCount(1, $this->nos($html, "$bloco//*[contains(@class,'medidor__valor--investimento')]"));
        $this->assertCount(1, $this->nos($html, "//polygon[contains(@class,'barra-dividida__parte--investimento')]"));
        $this->assertStringContainsString('Já saiu da conta em maio: R$ 0,00 em gastos e R$ 800,00 investidos, sem contar o cartão', str_replace("\u{a0}", ' ', $html));
    }

    public function testCategoriasDaBarraFicamComACorDelas(): void
    {
        $this->receita(100000);
        foreach (['Primeira' => ['rosa', 60000], 'Segunda' => ['rosa', 4000], 'Terceira' => ['azul', 3000]] as $nome => [$cor, $centavos]) {
            $categoria = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'gasto', 'nome' => $nome, 'cor' => $cor]);
            $this->gravar()->criar([
                'chave_envio' => self::chave($this->envio++),
                'tipo' => 'gasto',
                'data' => '2027-05-06',
                'valor_total_centavos' => $centavos,
                'linhas' => [
                    ['categoria_id' => $categoria, 'valor_centavos' => $centavos, 'competencia' => '2027-05-01'],
                    ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => -$centavos],
                ],
            ]);
        }

        $this->get('/pessoal');

        // Da maior para a menor, cada uma na cor que tem no resto do sistema, mesmo repetida: o
        // ícone da legenda, na mesma cor, diz qual é qual.
        $this->assertSame(['principal', 'rosa', 'rosa', 'azul'], $this->coresDoLivre('//polygon'));
        $this->assertSame(['rosa', 'rosa', 'azul'], $this->coresDoLivre("//ul[contains(@class,'inicio__legenda--gastos')]//span[contains(@class,'cartao-painel__icone')]"));
        // Sem teto, a barra de "Onde mais gastei" também tem a cor da categoria.
        $this->assertSame(
            ['rosa', 'rosa', 'azul'],
            array_map(fn($no): string => (string)preg_replace('/^.*--/', '', $no->getAttribute('class')), $this->nos($this->pagina(), "//section[.//h2[.='Onde mais gastei']]//*[contains(@class,'medidor__valor--')]")),
        );
    }

    public function testContaDoCartaoNaoTemCaixaNoChecklist(): void
    {
        $this->contaFixa('Sistema de exemplo', 20, 5000);
        $this->conexao->execute("UPDATE recorrencias SET conta_id = (SELECT id FROM contas WHERE tipo = 'cartao' LIMIT 1)");

        $this->get('/pessoal');

        $html = $this->pagina();
        $this->assertStringContainsString('Entra sozinha na fatura em 20 de maio', $html);
        $this->assertSame([], $this->nos($html, "//form[contains(@action,'/marcar')]"));
    }

    public function testFaturaAtrasadaDizQueVenceu(): void
    {
        $this->receita(100000);
        $this->comprar(30000, '2027-05-05');
        Chronos::setTestNow(new Chronos('2027-05-18 10:00:00', 'America/Sao_Paulo'));

        foreach (['/pessoal', '/pessoal/cartoes'] as $tela) {
            $this->get($tela);

            $this->assertStringContainsString('venceu em 16 de maio', $this->pagina(), $tela);
            $this->assertStringNotContainsString('vence em 16 de maio', $this->pagina(), $tela);
        }
        $this->get("/pessoal/cartoes/{$this->cartao}/faturas/2027-05/pagar");
        $this->assertStringContainsString('Falta pagar R$ 300,00, venceu em 16 de maio.', $this->pagina());
    }
}
