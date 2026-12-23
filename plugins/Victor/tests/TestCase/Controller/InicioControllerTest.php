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
 * o dinheiro livre até o 5º dia útil, com a composição, e o resumo do mês. Só abre com login.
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
        $this->assertStringNotContainsString('Livre até', $this->pagina());
    }

    public function testLivreAteO5DiaUtilComAComposicao(): void
    {
        $this->exemplo();

        $this->get('/pessoal');

        $this->assertResponseOk();
        $html = $this->pagina();
        $this->assertSame(['Maio de 2027'], $this->textos($html, '//h1'));
        $this->assertContains('Livre até o 5º dia útil de junho (7)', $this->textos($html, '//h2'));
        $this->assertSame(['R$ 1.700,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre')]"));
        $this->assertStringContainsString('É o que sobra dos R$ 5.000,00 das contas depois de separar o que já tem destino:', $html);
        $legenda = $this->textos($html, "//ul[@class='inicio__legenda']/li//span[@class='inicio__item']");
        $this->assertSame([
            'Faturas Exemplo− R$ 1.400,00maio e junho',
            'Contas− R$ 900,00ainda não pagas',
            'Reservado− R$ 1.000,00seguro do carro',
        ], $legenda);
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
        $this->assertContains('Faltam até o 5º dia útil de junho (7)', $this->textos($html, '//h2'));
        $this->assertSame(['R$ 600,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre--negativo')]"));
        $this->assertStringContainsString('Os compromissos passam dos R$ 1.000,00 que há nas contas.', $html);
    }

    public function testComODinheiroDaMaeEAAplicacaoDisponivel(): void
    {
        $this->receita(300000);
        $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'movimento_terceiro',
            'data' => '2027-05-03',
            'descricao' => 'Dinheiro da mãe',
            'valor_total_centavos' => 30000,
            'linhas' => [
                ['conta_id' => $this->ids['conta_bradesco'], 'valor_centavos' => 30000],
                ['conta_id' => $this->ids['conta_mae'], 'valor_centavos' => -30000, 'guardado_em_conta_id' => $this->ids['conta_bradesco']],
            ],
        ]);
        $aplicacao = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Reserva de exemplo', 'banco' => 'inter', 'entra_no_livre' => 1]);
        $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $aplicacao, 'tipo' => 'cdb', 'resgate' => 'no_dia']);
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
        $this->assertSame(['R$ 3.000,00'], $this->textos($html, "//p[contains(@class, 'inicio__livre')]"));
        $this->assertStringContainsString('É o que sobra dos R$ 3.300,00 das contas e das aplicações disponíveis', $html);
        $this->assertContains('Da sua mãe− R$ 300,00guardado no bradesco', $this->textos($html, "//span[@class='inicio__item']"));
        $this->assertStringContainsString('Inclui R$ 500,00 de Reserva de exemplo, marcada como disponível.', $html);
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
        $this->assertStringContainsString('Contas do mês, fora do total', $html);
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
        // Comprometido adiante: as parcelas de julho e agosto, e a fatura de junho já descontada.
        $this->assertContains('Comprometido adiante', $this->textos($html, '//h2'));
        $this->assertStringContainsString('Parcelas Exemplo', $html);
        $this->assertStringContainsString('A fatura de junho do Exemplo já foi descontada do livre.', $html);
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

        $this->assertResponseContains('0% do orçamento de R$ 900,00');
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

        $this->assertContains('Livre até o fim de maio', $this->textos($this->pagina(), '//h2'));
    }

    public function testRendimentoSemBancoApareceNoBlocoProprio(): void
    {
        $rendimentos = $this->inserir('categorias', ['perfil_id' => $this->ids['perfil_pessoal'], 'grupo' => 'rendimento', 'nome' => 'Rendimentos']);
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => 'Tesouro de exemplo']);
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

        $this->assertContains('Rendimento em maio', $this->textos($this->pagina(), '//h2'));
        $this->assertSame(['Tesouro de exemplo rendeu em maio+ R$ 61,60'], $this->textos($this->pagina(), "//p[@class='inicio__rendimento']"));
    }
}
