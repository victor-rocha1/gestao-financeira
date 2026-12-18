<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Model\Behavior;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\TestSuite\TestCase;
use Financeiro\Model\Entity\Conta;
use Financeiro\Model\Exception\PerfilErradoException;
use Financeiro\Model\Exception\PerfilNaoDefinidoException;
use Financeiro\Model\PerfilAberto;
use Financeiro\Model\Table\ContasTable;

/**
 * Toda consulta e gravação de uma Table com perfil fica presa ao perfil aberto.
 * Usa a tabela contas, com dois perfis fictícios do mesmo usuário. Tudo numa transação desfeita.
 */
class PorPerfilBehaviorTest extends TestCase
{
    private Connection $conexao;

    private ContasTable $contas;

    private int $primeiro;

    private int $segundo;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $this->conexao = $conexao;
        $this->conexao->begin();

        $this->conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
        $usuario = (int)$this->conexao->getDriver()->lastInsertId();
        $this->primeiro = $this->perfil($usuario, 'pessoal');
        $this->segundo = $this->perfil($usuario, 'vr');
        $this->conta($this->primeiro, 'Conta do primeiro');
        $this->conta($this->segundo, 'Conta do segundo');

        /** @var \Financeiro\Model\Table\ContasTable $contas */
        $contas = $this->fetchTable('Financeiro.Contas');
        $this->contas = $contas;
    }

    protected function tearDown(): void
    {
        PerfilAberto::limpar();
        $this->conexao->rollback();
        parent::tearDown();
    }

    private function perfil(int $usuario, string $codigo): int
    {
        $this->conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => $codigo, 'livre_ate' => 'fim_do_mes']);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    private function conta(int $perfil, string $nome): int
    {
        $this->conexao->insert('contas', ['perfil_id' => $perfil, 'tipo' => 'banco', 'nome' => $nome]);

        return (int)$this->conexao->getDriver()->lastInsertId();
    }

    /**
     * @return list<string>
     */
    private function nomes(): array
    {
        return $this->contas->find()->orderBy('nome')->all()->extract('nome')->toList();
    }

    public function testSemPerfilAConsultaFalha(): void
    {
        $this->expectException(PerfilNaoDefinidoException::class);

        $this->contas->find()->all();
    }

    public function testDadoDoPrimeiroPerfilNaoApareceNoSegundo(): void
    {
        PerfilAberto::definir($this->segundo);

        $this->assertSame(['Conta do segundo'], $this->nomes());
    }

    public function testDadoDoSegundoPerfilNaoApareceNoPrimeiro(): void
    {
        PerfilAberto::definir($this->primeiro);

        $this->assertSame(['Conta do primeiro'], $this->nomes());
    }

    public function testGetDeOutroPerfilNaoAcha(): void
    {
        $doSegundo = $this->conta($this->segundo, 'Outra do segundo');
        PerfilAberto::definir($this->primeiro);

        $this->expectException(RecordNotFoundException::class);
        $this->contas->get($doSegundo);
    }

    public function testRegistroNovoGanhaOPerfilAberto(): void
    {
        PerfilAberto::definir($this->segundo);
        $conta = $this->contas->newEntity(['tipo' => 'banco', 'nome' => 'Nova']);

        $this->assertNotFalse($this->contas->save($conta));
        $this->assertSame($this->segundo, $conta->perfil_id);
    }

    public function testFormularioNaoEscolheOPerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->contas->newEntity(['perfil_id' => $this->segundo, 'tipo' => 'banco', 'nome' => 'Do formulário']);

        $this->assertNotFalse($this->contas->save($conta));
        $this->assertSame($this->primeiro, $conta->perfil_id);
    }

    public function testRecusaGravarEmOutroPerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->contas->newEntity(
            ['perfil_id' => $this->segundo, 'tipo' => 'banco', 'nome' => 'Intrusa'],
            ['accessibleFields' => ['perfil_id' => true]],
        );

        $this->expectException(PerfilErradoException::class);
        $this->contas->save($conta);
    }

    public function testRecusaMudarDePerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->contas->find()->firstOrFail();
        $conta->set('perfil_id', $this->segundo);

        $this->expectException(PerfilErradoException::class);
        $this->contas->save($conta);
    }

    /**
     * Registro de outro perfil montado à mão, com o perfil aberto na memória.
     */
    private function montadaDoSegundo(): Conta
    {
        $id = $this->conta($this->segundo, 'Do segundo');
        $conta = $this->contas->newEntity(
            ['id' => $id, 'perfil_id' => $this->primeiro, 'tipo' => 'banco', 'nome' => 'Invadida'],
            ['accessibleFields' => ['id' => true, 'perfil_id' => true]],
        );
        $conta->setNew(false);

        return $conta;
    }

    public function testRecusaGravarRegistroMontadoDeOutroPerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->montadaDoSegundo();

        $this->expectException(PerfilErradoException::class);
        $this->contas->save($conta);
    }

    public function testRecusaApagarRegistroMontadoDeOutroPerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->montadaDoSegundo();

        $this->expectException(PerfilErradoException::class);
        $this->contas->delete($conta);
    }

    public function testGravaRegistroCarregadoSemOPerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->contas->find()->select(['id', 'nome'])->firstOrFail();
        $conta->set('nome', 'Renomeada');

        $this->assertNotFalse($this->contas->save($conta));
    }

    public function testAssociacaoDoPerfilChamaPerfil(): void
    {
        PerfilAberto::definir($this->primeiro);
        $conta = $this->contas->find()->contain('Perfis')->firstOrFail();

        $this->assertSame('pessoal', $conta->perfil->codigo);
    }

    public function testRecusaApagarDeOutroPerfil(): void
    {
        PerfilAberto::definir($this->segundo);
        $doSegundo = $this->contas->find()->firstOrFail();
        PerfilAberto::definir($this->primeiro);

        $this->expectException(PerfilErradoException::class);
        $this->contas->delete($doSegundo);
    }
}
