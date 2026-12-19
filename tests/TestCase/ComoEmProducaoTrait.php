<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use Cake\Core\Configure;

/**
 * Pedidos como no servidor (HT-05): debug desligado, endereço do sistema configurado e HTTPS.
 * Para usar com o IntegrationTestTrait. Chame voltarAoComputador() no tearDown.
 */
trait ComoEmProducaoTrait
{
    protected const ENDERECO = 'https://sistema.exemplo.invalido';

    /**
     * @var array{debug: mixed, base: mixed}|null
     */
    private ?array $antesDaProducao = null;

    /**
     * @param bool $https Falso para simular quem chegou por http.
     */
    protected function comoEmProducao(bool $https = true): void
    {
        $this->antesDaProducao ??= ['debug' => Configure::read('debug'), 'base' => Configure::read('App.fullBaseUrl')];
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

    protected function voltarAoComputador(): void
    {
        if ($this->antesDaProducao === null) {
            return;
        }
        Configure::write('debug', $this->antesDaProducao['debug']);
        Configure::write('App.fullBaseUrl', $this->antesDaProducao['base']);
        $this->antesDaProducao = null;
    }
}
