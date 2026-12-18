<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Cache\Cache;
use Cake\Cache\Engine\ArrayEngine;
use Cake\Cache\Engine\NullEngine;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Limite de tentativas na entrada: 10 por minuto por IP, só nos endereços /entrar.
 * Nos outros testes a cache do limite é Null (nunca limita); aqui ela guarda as contas.
 */
class EntradaLimiteTest extends TestCase
{
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::drop('limite_entrada');
        Cache::setConfig('limite_entrada', ['className' => ArrayEngine::class]);
    }

    protected function tearDown(): void
    {
        Cache::drop('limite_entrada');
        Cache::setConfig('limite_entrada', ['className' => NullEngine::class]);
        parent::tearDown();
    }

    /**
     * O limitador conta por minuto cheio do relógio (janela fixa do CakePHP, com time()).
     * Se o minuto vira no meio das 11 tentativas, a 11ª cai numa janela nova e passa.
     * Perto da virada, espera o minuto novo começar.
     */
    private function comecarLongeDaViradaDoMinuto(): void
    {
        $resta = 60 - fmod(microtime(true), 60);
        if ($resta < 3) {
            usleep((int)ceil($resta * 1000000) + 10000);
        }
    }

    public function testOnzeTentativasNoMinutoRecebe429(): void
    {
        $this->comecarLongeDaViradaDoMinuto();
        for ($vez = 1; $vez <= 10; $vez++) {
            $this->get('/entrar');
            $this->assertResponseOk("Tentativa $vez");
        }

        $this->get('/entrar');

        $this->assertResponseCode(429);
        $this->assertResponseContains('Muitas tentativas. Espere um minuto e tente de novo.');
    }

    public function testRestoDoSistemaNaoTemLimite(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        try {
            $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
            $usuario = (int)$conexao->getDriver()->lastInsertId();
            $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
            $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);

            for ($vez = 1; $vez <= 11; $vez++) {
                $this->get('/pessoal');
                $this->assertResponseOk("Pedido $vez");
            }
        } finally {
            $conexao->rollback();
        }
    }
}
