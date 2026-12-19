<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Apoio\LinkDeEntrada;
use App\Model\Entity\Usuario;
use App\Model\Table\UsuariosTable;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;

/**
 * Quem o Google pode deixar entrar: só a conta cadastrada. Dados fictícios.
 */
class UsuariosTableTest extends TestCase
{
    private Connection $conexao;

    private UsuariosTable $usuarios;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();
        /** @var \App\Model\Table\UsuariosTable $usuarios */
        $usuarios = $this->fetchTable('Usuarios');
        $this->usuarios = $usuarios;
    }

    protected function tearDown(): void
    {
        $this->conexao->rollback();
        parent::tearDown();
    }

    private function cadastrar(?string $googleId = null): int
    {
        $this->conexao->insert('users', [
            'name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido', 'google_id' => $googleId,
        ]);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    private function googleId(int $id): ?string
    {
        return $this->conexao->execute('SELECT google_id FROM users WHERE id = ?', [$id])->fetchColumn(0) ?: null;
    }

    public function testPrimeiraEntradaGravaOGoogleId(): void
    {
        $id = $this->cadastrar();

        $usuario = $this->usuarios->autorizado('g-1', 'pessoa@exemplo.invalido', true);

        $this->assertSame($id, $usuario?->id);
        $this->assertSame('g-1', $this->googleId($id));
    }

    public function testEmailComMaiusculasEhOMesmo(): void
    {
        $id = $this->cadastrar();

        $this->assertSame($id, $this->usuarios->autorizado('g-1', 'Pessoa@Exemplo.invalido', true)?->id);
    }

    public function testEmailNaoVerificadoNaoEntra(): void
    {
        $id = $this->cadastrar();

        $this->assertNull($this->usuarios->autorizado('g-1', 'pessoa@exemplo.invalido', false));
        $this->assertNull($this->googleId($id));
    }

    public function testEmailDiferenteNaoEntra(): void
    {
        $this->cadastrar();

        $this->assertNull($this->usuarios->autorizado('g-1', 'outra@exemplo.invalido', true));
    }

    public function testGoogleIdGravadoEntraMesmoComOutroEmail(): void
    {
        $id = $this->cadastrar('g-1');

        $this->assertSame($id, $this->usuarios->autorizado('g-1', 'trocado@exemplo.invalido', true)?->id);
    }

    public function testOutraContaGoogleComOMesmoEmailNaoEntra(): void
    {
        $id = $this->cadastrar('g-1');

        $this->assertNull($this->usuarios->autorizado('g-2', 'pessoa@exemplo.invalido', true));
        $this->assertSame('g-1', $this->googleId($id));
    }

    private function versao(int $id): int
    {
        return (int)$this->conexao->execute('SELECT versao_sessao FROM users WHERE id = ?', [$id])->fetchColumn(0);
    }

    /**
     * "Sair de todos os aparelhos" (HU-05): a versão da sessão sobe em 1, só da pessoa.
     */
    public function testEncerrarSessoesAumentaSoDaPessoa(): void
    {
        $id = $this->cadastrar();
        $this->conexao->insert('users', ['name' => 'Outra pessoa', 'email' => 'outra@exemplo.invalido']);
        $outra = (int)$this->conexao->getDriver()->lastInsertId();

        $this->usuarios->encerrarSessoes($id);
        $this->usuarios->encerrarSessoes($id);

        $this->assertSame(3, $this->versao($id));
        $this->assertSame(1, $this->versao($outra));
    }

    /**
     * Link de emergência (HU-06): o segundo uso do mesmo link não entra.
     */
    public function testEntrarPorLinkSoUmaVez(): void
    {
        $id = $this->cadastrar();
        $agora = new DateTime('2027-01-10 08:00:00', 'America/Sao_Paulo');
        $link = LinkDeEntrada::endereco($this->usuarios->get($id), $agora);
        parse_str((string)parse_url($link, PHP_URL_QUERY), $campos);
        $usar = fn(): ?Usuario => $this->usuarios->entrarPorLink($id, (int)$campos['expira'], (string)$campos['assinatura'], $agora);

        $this->assertInstanceOf(Usuario::class, $usar());
        $this->assertNull($usar());
        $this->assertSame(2, $this->versao($id));
    }
}
