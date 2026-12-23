<?php
declare(strict_types=1);

namespace App\Test\TestCase\Copia;

use App\Copia\CopiaDeSeguranca;
use App\Copia\CopiaInvalida;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Financeiro\Test\TestCase\Action\DadosDoPerfilTrait;

/**
 * A cópia de segurança (HU-37): o banco inteiro num arquivo criptografado, na pasta de cópias.
 * Dados fictícios.
 */
class CopiaDeSegurancaTest extends TestCase
{
    use DadosDoPerfilTrait;
    use PastaDeCopiasTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->abrirPastaDeCopias();
        $this->criarDados();
    }

    protected function tearDown(): void
    {
        $this->apagarDados();
        $this->fecharPastaDeCopias();
        parent::tearDown();
    }

    private function agora(): DateTime
    {
        return new DateTime('2027-05-14 10:20:30', 'America/Sao_Paulo');
    }

    public function testGuardaTodasAsTabelasComTodasAsLinhas(): void
    {
        $caminho = (new CopiaDeSeguranca())->gerar($this->agora(), 'baixada');
        $this->assertSame('copia-2027-05-14-102030-baixada.copia', basename($caminho));

        $dados = (new CopiaDeSeguranca())->ler($caminho);

        $noBanco = array_column($this->conexao->execute(
            "SELECT table_name AS nome FROM information_schema.tables WHERE table_schema = DATABASE()
             AND table_type = 'BASE TABLE' AND table_name NOT IN ('cake_migrations', 'cake_seeds') ORDER BY 1",
        )->fetchAll('assoc'), 'nome');
        $this->assertSame($noBanco, array_keys($dados['tabelas']));
        foreach ($noBanco as $tabela) {
            $this->assertCount($this->contar($tabela), $dados['tabelas'][$tabela]['linhas'], $tabela);
        }
        $contas = $dados['tabelas']['contas'];
        $nomes = array_column($contas['linhas'], array_search('nome', $contas['colunas'], true));
        $this->assertContains('Conta bradesco', $nomes);
        $this->assertSame('2027-05-14 10:20:30', $dados['criada_em']);
        $this->assertNotEmpty($dados['migracoes']);
    }

    public function testOArquivoNaoMostraNenhumDado(): void
    {
        $conteudo = (string)file_get_contents((new CopiaDeSeguranca())->gerar($this->agora(), 'baixada'));

        $this->assertStringNotContainsString('pessoa@exemplo.invalido', $conteudo);
        $this->assertStringNotContainsString('contas', $conteudo);
        $this->assertStringNotContainsString((string)Configure::read('Copia.chave'), $conteudo);
        $this->assertStringNotContainsString((string)Configure::read('identidade.empresa.nome'), substr($conteudo, 0, 12));
    }

    public function testDuasCopiasIguaisSaemComArquivosDiferentes(): void
    {
        $copia = new CopiaDeSeguranca();
        $primeira = file_get_contents($copia->gerar($this->agora(), 'baixada'));

        $this->assertNotSame($primeira, file_get_contents($copia->gerar($this->agora(), 'baixada')));
    }

    public function testRecusaArquivoMexidoDeOutraChaveOuQueNaoECopia(): void
    {
        $copia = new CopiaDeSeguranca();
        $caminho = $copia->gerar($this->agora(), 'baixada');
        $bom = (string)file_get_contents($caminho);
        $mexido = $bom;
        $mexido[strlen($bom) - 5] = chr(ord($bom[strlen($bom) - 5]) ^ 1);

        foreach (['mexido' => $mexido, 'cortado' => substr($bom, 0, 20), 'outro' => 'um texto qualquer', 'vazio' => ''] as $caso => $conteudo) {
            file_put_contents($caminho, $conteudo);
            try {
                $copia->ler($caminho);
                $this->fail("Aceitou o arquivo $caso.");
            } catch (CopiaInvalida $erro) {
                $this->assertNotSame('', $erro->getMessage());
            }
        }

        file_put_contents($caminho, $bom);
        Configure::write('Copia.chave', bin2hex(random_bytes(32)));
        $this->expectException(CopiaInvalida::class);
        (new CopiaDeSeguranca())->ler($caminho);
    }

    public function testListaDaMaisNovaParaAMaisAntigaSoOsArquivosDela(): void
    {
        $copia = new CopiaDeSeguranca();
        $this->assertSame([], $copia->listar());
        $copia->gerar($this->agora()->subDays(2), 'diaria');
        $copia->gerar($this->agora(), 'baixada');
        file_put_contents($this->pastaDeCopias . DS . 'anotacoes.txt', 'x');
        file_put_contents($this->pastaDeCopias . DS . 'copia-errada.copia', 'x');

        $this->assertSame(
            [['baixada', '2027-05-14 10:20:30'], ['diaria', '2027-05-12 10:20:30']],
            array_map(fn(array $item): array => [$item['tipo'], $item['quando']->format('Y-m-d H:i:s')], $copia->listar()),
        );
    }

    public function testSemChaveCertaNaoGeraNada(): void
    {
        foreach (['', 'curta', str_repeat('z', 64)] as $chave) {
            Configure::write('Copia.chave', $chave);
            $copia = new CopiaDeSeguranca();
            $this->assertFalse($copia->configurada());
            try {
                $copia->gerar($this->agora(), 'baixada');
                $this->fail('Gerou uma cópia sem chave.');
            } catch (CopiaInvalida) {
                $this->assertSame([], $this->arquivosDeCopia());
            }
        }
    }
}
