<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Página de quem entrou não fica guardada no navegador: depois de Sair (HU-05), o botão
 * Voltar não pode mostrar a última tela a quem usar o aparelho depois. Dados fictícios.
 */
class SemCacheTest extends TestCase
{
    use IntegrationTestTrait;

    public function testPaginaDeQuemEntrouNaoFicaNoCache(): void
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('test');
        $conexao->begin();
        try {
            $conexao->insert('users', ['name' => 'Pessoa de teste', 'email' => 'pessoa@exemplo.invalido']);
            $usuario = (int)$conexao->getDriver()->lastInsertId();
            $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'pessoal']);
            $conexao->insert('perfis', ['user_id' => $usuario, 'codigo' => 'vr', 'abertura_concluida_em' => '2026-12-31 12:00:00']);
            foreach (['/pessoal', '/vr/configuracoes', '/pessoal/menu'] as $endereco) {
                $this->session(['Auth' => ['id' => $usuario, 'versao_sessao' => 1]]);
                $this->get($endereco);

                $this->assertResponseOk();
                $this->assertStringContainsString('no-store', $this->_response->getHeaderLine('Cache-Control'), $endereco);
            }
        } finally {
            $conexao->rollback();
        }
    }
}
