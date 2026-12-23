<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.0.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

use App\Test\BancoDeTeste;
use Cake\Cache\Cache;
use Cake\Cache\Engine\NullEngine;
use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\ConnectionHelper;
use Migrations\TestSuite\Migrator;

/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

if (empty($_SERVER['HTTP_HOST']) && !Configure::read('App.fullBaseUrl')) {
    Configure::write('App.fullBaseUrl', 'http://localhost');
}

// As cópias de segurança dos testes nunca usam a chave nem a pasta de verdade.
Configure::write('Copia', ['chave' => '', 'pasta' => TMP . 'copias-sem-uso']);

// Limite de tentativas da entrada desligado nos testes: o EntradaLimiteTest liga o dele.
Cache::drop('limite_entrada');
Cache::setConfig('limite_entrada', ['className' => NullEngine::class]);

// Fixate now to avoid one-second-leap-issues
Chronos::setTestNow(Chronos::now());

// Fixate sessionid early on, as php7.2+
// does not allow the sessionid to be set after stdout
// has been written to.
session_id('cli');

// Trava: os testes só rodam no banco de teste.
$configDeTeste = ConnectionManager::getConfig('test');
BancoDeTeste::garantir($configDeTeste['database'] ?? null, $configDeTeste['driver'] ?? null);

// Connection aliasing needs to happen before migrations are run.
// Otherwise, table objects inside migrations would use the default datasource
ConnectionHelper::addTestAliases();

// Cria as tabelas no banco de teste: primeiro as do app (users), depois as do Financeiro.
(new Migrator())->runMany([
    ['connection' => 'test'],
    ['plugin' => 'Financeiro', 'connection' => 'test'],
]);
// O esquema guardado em cache é o de antes: sem limpar, uma coluna nova não existe para as Tables.
Cache::clear('_cake_model_');
