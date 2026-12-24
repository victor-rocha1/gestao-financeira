<?php
declare(strict_types=1);

namespace Victor\Test\TestCase\Controller;

use Cake\Chronos\Chronos;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;
use Financeiro\Test\TestCase\Service\ChecklistDeExemploTrait;
use Financeiro\Test\TestCase\Service\LancamentosDeExemploTrait;
use Financeiro\Test\TestCase\View\LerHtmlTrait;

/**
 * O checklist do mês (HU-31): o bloco no Início, a marca à mão, o Lançar preenchido e o
 * cadastro em Configurações. Hoje é 14 de maio de 2027. Valores fictícios.
 */
class ContasFixasControllerTest extends TestCase
{
    use DadosDoPerfilTrait;
    use IntegrationTestTrait;
    use LancamentosDeExemploTrait;
    use ChecklistDeExemploTrait;
    use LerHtmlTrait;

    private const LISTA = '/pessoal/contas-fixas';

    private ?Chronos $antes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antes = Chronos::getTestNow();
        Chronos::setTestNow(new Chronos('2027-05-14 10:00:00', 'America/Sao_Paulo'));
        $this->criarDados();
        // Abertura feita: o Início mostra o checklist.
        $this->conexao->update('perfis', ['abertura_passo' => 3], ['id' => $this->ids['perfil_pessoal']]);
        $this->session(['Auth' => ['id' => $this->ids['usuario'], 'versao_sessao' => 1]]);
        $this->enableCsrfToken();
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

    /**
     * @return list<string>
     */
    private function textos(string $xpath): array
    {
        return array_map(
            fn($no): string => str_replace("\u{a0}", ' ', trim((string)preg_replace('/\s+/u', ' ', $no->textContent))),
            $this->nos($this->pagina(), $xpath),
        );
    }

    private function conta(string $nome = 'Internet', array $campos = []): int
    {
        return $this->recorrencia($nome, 'conta_fixa', $campos + ['conta_id' => $this->ids['conta_inter']]);
    }

    public function testInicioSemContasFixasConvidaACadastrar(): void
    {
        $this->get('/pessoal');

        $this->assertResponseOk();
        // Sem lançamentos no mês, o resumo também está vazio (HU-35); o checklist chama para o cadastro.
        $this->assertSame(['Nada lançado em maio', 'Nenhuma conta fixa ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/contas-fixas/nova'][contains(., 'Cadastrar contas fixas')]"));
    }

    public function testInicioComAberturaPendenteLevaAAbertura(): void
    {
        $this->conexao->update('perfis', ['abertura_passo' => 1], ['id' => $this->ids['perfil_pessoal']]);
        $this->conta();

        $this->get('/pessoal');

        $this->assertResponseContains('Comece pela Abertura');
        $this->assertResponseNotContains('Contas fixas');
    }

    public function testInicioMostraAbertasPagasETotais(): void
    {
        $this->conta('Seguro do carro', ['dia_vencimento' => 10, 'valor_centavos' => 23010]);
        $this->conta('Academia', ['dia_vencimento' => 20, 'valor_centavos' => 9990]);
        $internet = $this->conta('Internet', ['dia_vencimento' => 5, 'valor_centavos' => 11990]);
        $this->gasto($this->ids['categoria_refeicao'], 11990, '2027-05-05');

        $this->get('/pessoal');

        $this->assertResponseOk();
        $this->assertSame(['1 de 3 pagas Falta pagar R$ 330,00'], $this->textos("//*[contains(@class,'checklist__numeros')]"));
        $this->assertSame(['Seguro do carro', 'Academia', 'Internet'], $this->textos("//*[contains(@class,'checklist__nome')]"));
        // "conta inter": a conta do exemplo se chama "Conta inter", e a palavra não se repete.
        $this->assertSame(['Venceu em 10 de maio, conta inter', 'Vence em 20 de maio, conta inter', 'Lançada em 5 de maio'], $this->textos("//*[contains(@class,'checklist__desc')]"));
        $this->assertSame(['R$ 230,10', 'R$ 99,90', 'R$ 119,90'], $this->textos("//*[contains(@class,'checklist__valor')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[contains(@class,'checklist__desc--atrasada')]"));
        // Aberta leva ao Lançar preenchido; a marcada pelo lançamento tem a caixa travada.
        $this->assertCount(0, $this->nos($this->pagina(), "//a[@href='/pessoal/lancar?recorrencia=$internet']"), 'A paga não leva ao Lançar.');
        $this->assertCount(2, $this->nos($this->pagina(), "//a[starts-with(@href,'/pessoal/lancar?recorrencia=')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//*[@role='checkbox'][@aria-checked='true'][@aria-disabled='true'][@tabindex='0']"));
        $this->assertCount(2, $this->nos($this->pagina(), "//form[contains(@action,'/marcar')]//button[@role='checkbox'][@aria-checked='false']"));
        // A caixa tem o nome do item; o estado (marcada ou não) quem anuncia é o aria-checked.
        $this->assertCount(1, $this->nos($this->pagina(), "//button[@role='checkbox'][@aria-label='Academia']"));
    }

    public function testInicioAntesDoSistemaMostraJaneiro(): void
    {
        Chronos::setTestNow(new Chronos('2026-12-21 10:00:00', 'America/Sao_Paulo'));
        $this->conta('Internet', ['dia_vencimento' => 20]);

        $this->get('/pessoal');

        $this->assertSame(['Internet'], $this->textos("//*[contains(@class,'checklist__nome')]"));
        $this->assertSame(['Vence em 20 de janeiro, conta inter'], $this->textos("//*[contains(@class,'checklist__desc')]"));
    }

    public function testFaturaEAplicacaoLevamAoPagarEAoAplicar(): void
    {
        $this->recorrencia('Cartão de crédito', 'fatura', ['conta_id' => $this->contaDoCartao(), 'valor_centavos' => 0, 'dia_vencimento' => 16]);
        $this->compra($this->ids['categoria_refeicao'], 30000, '2027-04-20');
        $investimento = $this->investimento();
        $this->recorrencia('Reserva', 'aplicacao', ['categoria_id' => null, 'investimento_id' => $investimento, 'dia_vencimento' => 25]);

        $this->get('/pessoal');

        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/cartoes/{$this->cartao}/faturas/2027-05/pagar'][contains(., 'Cartão de crédito')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/investimentos/movimentar/aplicar?investimento=$investimento'][contains(., 'Reserva')]"));
    }

    public function testFaturaSemComprasNaoPedeNada(): void
    {
        $id = $this->recorrencia('Cartão de crédito', 'fatura', ['conta_id' => $this->contaDoCartao(), 'valor_centavos' => 0, 'dia_vencimento' => 16]);

        $this->get('/pessoal');

        $this->assertSame(['Sem compras no mês'], $this->textos("//*[contains(@class,'checklist__desc')]"));
        $this->assertCount(0, $this->nos($this->pagina(), "//form[contains(@action,'/$id/')]"));
        $this->post(self::LISTA . "/$id/marcar");
        $this->assertSame(0, $this->contar('recorrencias_marcadas'));
    }

    public function testAssinaturaMostraODiaDoCadastroNoMesCurto(): void
    {
        Chronos::setTestNow(new Chronos('2027-02-10 10:00:00', 'America/Sao_Paulo'));
        $this->recorrencia('Filmes', 'assinatura', ['dia_vencimento' => 31]);

        $this->get('/pessoal');

        $this->assertSame(['Todo dia 31'], $this->textos("//section[.//h2[.='Assinaturas']]//*[contains(@class,'checklist__desc')]"));
    }

    public function testAssinaturasComSeloETotal(): void
    {
        $this->recorrencia('Filmes', 'assinatura', ['valor_centavos' => 3990, 'dia_vencimento' => 2, 'conta_id' => $this->contaDoCartao()]);
        $this->recorrencia('Jornal', 'assinatura', ['valor_centavos' => 2990, 'dia_vencimento' => 28, 'categoria_id' => $this->categoria('Jornal')]);
        $this->compra($this->ids['categoria_refeicao'], 3990, '2027-05-02');

        $this->get('/pessoal');

        $this->assertSame(['Cobrada', 'A cobrar'], $this->textos("//section[.//h2[.='Assinaturas']]//*[contains(@class,'situacao')]"));
        $this->assertSame(['Todo dia 2, cartão de exemplo', 'Todo dia 28'], $this->textos("//section[.//h2[.='Assinaturas']]//*[contains(@class,'checklist__desc')]"));
        $this->assertSame(['Por mês', 'R$ 69,80', 'Já cobrado em maio', 'R$ 39,90'], $this->textos("//*[contains(@class,'checklist__rodape')]/*"));
        $this->assertResponseNotContains('checklist__numeros');
        // O ícone e a cor vêm da categoria, como no protótipo aprovado.
        $this->assertCount(1, $this->nos($this->pagina(), "//section[.//h2[.='Assinaturas']]//li[.//*[.='Jornal']]//span[contains(@class,'linha__icone--verde')]//i[contains(@class,'ph-tag')]"));
    }

    public function testMarcarEDesmarcarAMao(): void
    {
        $id = $this->conta('Aula de música');

        $this->post(self::LISTA . "/$id/marcar");
        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Aula de música marcada como paga.');
        $this->get('/pessoal');
        $this->assertSame(['Marcada à mão em 14 de maio'], $this->textos("//*[contains(@class,'checklist__desc')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//form[contains(@action,'/desmarcar')]//button[@aria-checked='true']"));

        $this->post(self::LISTA . "/$id/desmarcar");
        $this->assertFlashMessage('Aula de música desmarcada.');
        $this->assertSame(0, $this->contar('recorrencias_marcadas'));
    }

    public function testMarcarOQueOLancamentoMarcouAvisa(): void
    {
        $id = $this->conta('Internet');
        $this->gasto($this->ids['categoria_refeicao'], 11990, '2027-05-05');

        $this->post(self::LISTA . "/$id/desmarcar");

        $this->assertRedirect('/pessoal');
        $this->assertFlashMessage('Internet já está marcada pelo lançamento de 5 de maio.');
    }

    public function testMarcarSoPorPostEDeOutroPerfilNaoAcha(): void
    {
        $id = $this->conta();
        // GET não tem rota: só POST.
        $this->get(self::LISTA . "/$id/marcar");
        $this->assertResponseCode(404);
        $this->assertSame(0, $this->contar('recorrencias_marcadas'));

        $daEmpresa = $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'conta_fixa', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);
        $this->post(self::LISTA . "/$daEmpresa/marcar");
        $this->assertResponseCode(404);
    }

    public function testPostSemTokenRecusado(): void
    {
        $id = $this->conta();
        $this->_csrfToken = false;

        $this->post(self::LISTA . "/$id/marcar");

        $this->assertResponseCode(403);
        $this->assertSame(0, $this->contar('recorrencias_marcadas'));
    }

    public function testLancarNaoPreencheDeOutroPerfilNemArquivada(): void
    {
        $daEmpresa = $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'conta_fixa', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);
        $arquivada = $this->conta('Antiga', ['valor_centavos' => 5000, 'termina_em' => '2027-03-01']);

        foreach ([$daEmpresa, $arquivada] as $id) {
            $this->get("/pessoal/lancar?recorrencia=$id");
            $this->assertResponseOk();
            $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='valor'][@value!='']"), (string)$id);
        }
    }

    public function testLancarSemACategoriaArquivada(): void
    {
        $id = $this->conta('Internet', ['valor_centavos' => 11990]);
        $this->conexao->update('categorias', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->ids['categoria_refeicao']]);

        $this->get("/pessoal/lancar?recorrencia=$id");

        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='valor'][@value='119,90']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='categoria_id'][@checked]"));
    }

    public function testLancarJaPreenchidoPelaContaFixa(): void
    {
        $id = $this->conta('Internet', ['valor_centavos' => 11990]);

        $this->get("/pessoal/lancar?recorrencia=$id");

        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='valor'][@value='119,90']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='descricao'][@value='Internet']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='categoria_id'][@value='{$this->ids['categoria_refeicao']}'][@checked]"));
    }

    public function testLancarIgnoraRecorrenciaInvalida(): void
    {
        $this->get('/pessoal/lancar?recorrencia=abc');
        $this->assertResponseOk();
        $this->get('/pessoal/lancar?recorrencia=999999');
        $this->assertResponseOk();
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='valor'][@value!='']"));
    }

    public function testConfiguracoesLevaAoCadastro(): void
    {
        $this->get('/pessoal/configuracoes');

        $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/contas-fixas'][contains(., 'Contas fixas e assinaturas')]"));
    }

    public function testListaSeparaContasEAssinaturas(): void
    {
        $this->conta('Internet', ['dia_vencimento' => 5, 'valor_centavos' => 11990]);
        $this->recorrencia('Cartão de crédito', 'fatura', ['conta_id' => $this->contaDoCartao(), 'valor_centavos' => 0, 'dia_vencimento' => 16]);
        $this->recorrencia('Filmes', 'assinatura', ['valor_centavos' => 3990, 'dia_vencimento' => 2]);
        $this->conta('Antiga', ['termina_em' => '2027-04-01']);

        $this->get(self::LISTA);

        $this->assertResponseOk();
        $this->assertSame(['Contas fixas', 'Assinaturas'], $this->textos('//main//h2'));
        $this->assertSame(['2 por mês, R$ 119,90 sem a fatura', '1 por mês, R$ 39,90'], $this->textos("//*[contains(@class,'secao__descricao')]"));
        $this->assertSame(
            ['Conta do mês, todo dia 5, conta inter', 'Fatura do cartão, vence dia 16, cartão de exemplo', 'Assinatura, todo dia 2'],
            $this->textos("//*[contains(@class,'linha__descricao')]"),
        );
        $this->assertResponseContains('Valor da fatura');
        $this->assertResponseNotContains('Antiga');
        // Cada linha leva à edição, no endereço do perfil.
        $this->assertCount(3, $this->nos($this->pagina(), "//main//a[starts-with(@href,'/pessoal/contas-fixas/')][contains(@href,'/editar')]"));
    }

    public function testListaVazia(): void
    {
        $this->get(self::LISTA);

        $this->assertSame(['Nenhuma conta fixa ainda'], $this->textos("//*[contains(@class,'estado-vazio__titulo')]"));
    }

    public function testNovaContaFixa(): void
    {
        $this->get(self::LISTA . '/nova');
        $this->assertResponseOk();
        $this->assertCount(4, $this->nos($this->pagina(), "//a[contains(@class,'contas-fixas__tipo')]"));
        $this->assertCount(1, $this->nos($this->pagina(), "//a[@aria-current='true'][contains(., 'Conta')]"));

        $this->post(self::LISTA . '/nova?tipo=conta_fixa', [
            'tipo' => 'conta_fixa', 'nome' => 'Internet', 'valor' => '119,90', 'dia_vencimento' => '5',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'conta_id' => (string)$this->ids['conta_inter'],
        ]);

        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Internet cadastrada.');
        $this->assertSame(1, $this->contar('recorrencias'));
    }

    public function testNovaComErroMostraOCampo(): void
    {
        $this->post(self::LISTA . '/nova?tipo=conta_fixa', ['tipo' => 'conta_fixa', 'nome' => 'Internet', 'valor' => '0', 'dia_vencimento' => '5', 'categoria_id' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Informe um valor maior que zero.');
        $this->assertResponseContains('Escolha a categoria do gasto.');
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testCamposDeCadaTipo(): void
    {
        $this->get(self::LISTA . '/nova?tipo=fatura');
        $this->assertCount(0, $this->nos($this->pagina(), "//input[@name='valor']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//select[@name='categoria_id']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='conta_id']"));

        $this->get(self::LISTA . '/nova?tipo=aplicacao');
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='investimento_id']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//select[@name='categoria_id']"));

        $this->get(self::LISTA . '/nova?tipo=qualquer');
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='categoria_id']"));
    }

    public function testNovaComRepeticaoAnualPeriodoEValorVaria(): void
    {
        $this->get(self::LISTA . '/nova?tipo=conta_fixa');
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='primeiro_mes'][@type='month'][@value='2027-05']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//select[@name='repeticao']"));
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='valor_varia'][@type='checkbox']"));

        $this->post(self::LISTA . '/nova?tipo=conta_fixa', [
            'tipo' => 'conta_fixa', 'nome' => 'IPVA', 'valor' => '900,00', 'dia_vencimento' => '20',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'conta_id' => '',
            'repeticao' => 'anual', 'primeiro_mes' => '2028-01', 'ultimo_mes' => '', 'valor_varia' => '1',
        ]);

        $this->assertRedirect(self::LISTA);
        $salvo = $this->conexao->execute('SELECT intervalo_meses, inicia_em, termina_em, valor_varia FROM recorrencias')->fetch('assoc');
        $this->assertEquals(['intervalo_meses' => 12, 'inicia_em' => '2028-01-01', 'termina_em' => null, 'valor_varia' => 1], $salvo);
    }

    public function testUltimoMesAntesDoPrimeiroMostraOErro(): void
    {
        $this->post(self::LISTA . '/nova?tipo=conta_fixa', [
            'tipo' => 'conta_fixa', 'nome' => 'IPVA', 'valor' => '900,00', 'dia_vencimento' => '20',
            'categoria_id' => (string)$this->ids['categoria_refeicao'], 'primeiro_mes' => '2027-08', 'ultimo_mes' => '2027-06',
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('O último mês vem depois do primeiro.');
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='ultimo_mes'][@value='2027-06']"));
        $this->assertSame(0, $this->contar('recorrencias'));
    }

    public function testEditarEArquivar(): void
    {
        $id = $this->conta('Internet', ['valor_centavos' => 11990]);

        $this->get(self::LISTA . "/$id/editar");
        $this->assertResponseOk();
        $this->assertCount(1, $this->nos($this->pagina(), "//input[@name='valor'][@value='119,90']"));
        $this->assertCount(0, $this->nos($this->pagina(), "//a[contains(@class,'contas-fixas__tipo')]"), 'O tipo não muda.');

        $this->post(self::LISTA . "/$id/editar", ['nome' => 'Internet nova', 'valor' => '129,90', 'dia_vencimento' => '5', 'categoria_id' => (string)$this->ids['categoria_refeicao']]);
        $this->assertRedirect(self::LISTA);

        $this->post(self::LISTA . "/$id/arquivar");
        $this->assertRedirect(self::LISTA);
        $this->assertFlashMessage('Internet nova arquivada. Sai da lista a partir do mês que vem.');
    }

    public function testEditarEArquivarDeOutroPerfilNaoAcha(): void
    {
        $daEmpresa = $this->inserir('recorrencias', [
            'perfil_id' => $this->ids['perfil_vr'], 'nome' => 'Da empresa', 'tipo' => 'conta_fixa', 'categoria_id' => null,
            'valor_centavos' => 1000, 'dia_vencimento' => 2, 'intervalo_meses' => 1, 'inicia_em' => '2027-01-01',
        ]);

        $this->get(self::LISTA . "/$daEmpresa/editar");
        $this->assertResponseCode(404);

        $this->post(self::LISTA . "/$daEmpresa/arquivar");
        $this->assertResponseCode(404);
        $this->assertSame(0, (int)$this->conexao->execute('SELECT COUNT(*) FROM recorrencias WHERE termina_em IS NOT NULL')->fetchColumn(0));
    }

    public function testEditarMantemAContaArquivadaNaLista(): void
    {
        $id = $this->conta('Internet');
        $this->conexao->update('contas', ['arquivada_em' => '2027-05-01 10:00:00'], ['id' => $this->ids['conta_inter']]);

        $this->get(self::LISTA . "/$id/editar");

        // Não some sem aviso: aparece escolhida, marcada como arquivada, e o salvar pede outra.
        $this->assertSame(['Conta inter (arquivada)'], $this->textos("//select[@name='conta_id']//option[@selected]"));
    }

    public function testInicioCorrigeOValorDaContaEDaAssinatura(): void
    {
        $conta = $this->conta('Internet');
        $assinatura = $this->conta('Filmes', ['tipo' => 'assinatura']);

        $this->get('/pessoal');

        foreach ([$conta, $assinatura] as $id) {
            $this->assertCount(1, $this->nos($this->pagina(), "//a[@href='/pessoal/contas-fixas/$id/editar?volta=/pessoal']"));
        }
    }

    /**
     * Como o navegador envia: os campos que a tela desenhou, inclusive os escondidos.
     */
    public function testOFormularioDeEdicaoComoOsCamposDaTelaGrava(): void
    {
        $id = $this->conta('Internet', ['valor_centavos' => 100000]);
        $this->get(self::LISTA . "/$id/editar");
        $envio = [];
        foreach ($this->nos($this->pagina(), "//form[contains(@class,'formulario')][.//input[@name='valor']]//input[@name]") as $campo) {
            // O token do teste é o do enableCsrfToken().
            if ($campo->getAttribute('type') !== 'checkbox' && $campo->getAttribute('name') !== '_csrfToken') {
                $envio[$campo->getAttribute('name')] = $campo->getAttribute('value');
            }
        }
        foreach ($this->nos($this->pagina(), "//select[@name]//option[@selected]") as $opcao) {
            $envio[$opcao->parentNode->nodeName === 'optgroup' ? $opcao->parentNode->parentNode->getAttribute('name') : $opcao->parentNode->getAttribute('name')] = $opcao->getAttribute('value');
        }
        $this->assertArrayNotHasKey('_method', $envio);

        $this->post(self::LISTA . "/$id/editar", ['valor' => '100,00'] + $envio);

        $this->assertRedirect(self::LISTA);
        $this->assertSame(10000, (int)$this->conexao->execute('SELECT valor_centavos FROM recorrencias WHERE id = ?', [$id])->fetchColumn(0));
    }
}
