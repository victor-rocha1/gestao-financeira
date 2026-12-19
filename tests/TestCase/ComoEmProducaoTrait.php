<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use Cake\Core\Configure;

/**
 * Pedidos como no servidor (HT-05): debug desligado, endereço do sistema configurado e HTTPS.
 * Para usar com o IntegrationTestTrait. O TestCase do CakePHP devolve o Configure no fim.
 */
trait ComoEmProducaoTrait
{
    protected const ENDERECO = 'https://sistema.exemplo.invalido';

    /**
     * @param bool $https Falso para simular quem chegou por http.
     */
    protected function comoEmProducao(bool $https = true): void
    {
        Configure::write('debug', false);
        Configure::write('App.fullBaseUrl', self::ENDERECO);
        $ambiente = ['HTTP_HOST' => (string)parse_url(self::ENDERECO, PHP_URL_HOST)];
        if ($https) {
            $ambiente['HTTPS'] = 'on';
        }
        // Troca o ambiente inteiro: o configRequest junta com array_merge_recursive.
        $this->_request['environment'] = $ambiente;
    }

    /**
     * Pedido como no computador: debug ligado e http em localhost.
     */
    protected function comoNoComputador(): void
    {
        Configure::write('debug', true);
        $this->_request['environment'] = ['HTTP_HOST' => 'localhost'];
    }
}
