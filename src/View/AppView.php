<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.0.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\View;

use Cake\View\Exception\MissingLayoutException;
use Cake\View\Exception\MissingTemplateException;
use Cake\View\View;

/**
 * Application View
 *
 * Your application's default view class
 *
 * @link https://book.cakephp.org/5/en/views.html#the-app-view
 * @property \App\View\Helper\ViteHelper $Vite
 */
class AppView extends View
{
    /**
     * Telas do sistema em .ctp (escolha do Victor). As páginas do próprio CakePHP,
     * em vendor (erros do modo debug), são .php: sem o .ctp, procura o .php.
     */
    protected string $_ext = '.ctp';

    /**
     * O que cada componente genérico usa quando a tela não diz. O element() do CakePHP mistura as
     * variáveis da tela com as do componente: sem isto, o botão de uma tela com `$url` viraria
     * link. A tela passa só o que muda.
     */
    private const PADROES = [
        'botao' => [
            'variacao' => 'principal', 'icone' => null, 'imagem' => null, 'tipo' => 'button', 'url' => null,
            'desativado' => false, 'carregando' => false, 'atributos' => [],
        ],
        'linha' => [
            'descricao' => null, 'icone' => null, 'cor' => 'principal', 'valor' => null, 'complemento' => null,
            'url' => null, 'tipo' => null, 'atributos' => [],
        ],
        'secao' => ['complemento' => null, 'descricao' => null],
        'Financeiro.campos/campo_data' => ['rotulo' => 'Data'],
        'Financeiro.campos/campo_descricao' => ['rotulo' => 'Descrição (opcional)', 'exemplo' => null],
    ];

    /**
     * @inheritDoc
     */
    public function element(string $name, array $data = [], array $options = []): string
    {
        return parent::element($name, $data + (self::PADROES[$name] ?? []), $options);
    }

    /**
     * @inheritDoc
     */
    protected function _getTemplateFileName(?string $name = null): string
    {
        try {
            return parent::_getTemplateFileName($name);
        } catch (MissingTemplateException $semCtp) {
            try {
                return $this->emPhp(fn(): string => parent::_getTemplateFileName($name));
            } catch (MissingTemplateException) {
                throw $semCtp;
            }
        }
    }

    /**
     * @inheritDoc
     */
    protected function _getLayoutFileName(?string $name = null): string
    {
        try {
            return parent::_getLayoutFileName($name);
        } catch (MissingLayoutException $semCtp) {
            try {
                return $this->emPhp(fn(): string => parent::_getLayoutFileName($name));
            } catch (MissingLayoutException) {
                throw $semCtp;
            }
        }
    }

    /**
     * @inheritDoc
     */
    protected function _getElementFileName(string $name, bool $pluginCheck = true): string|false
    {
        return parent::_getElementFileName($name, $pluginCheck)
            ?: $this->emPhp(fn(): string|false => parent::_getElementFileName($name, $pluginCheck));
    }

    /**
     * Procura com a extensão .php e volta para .ctp.
     *
     * @template T
     * @param callable(): T $procura
     * @return T
     */
    private function emPhp(callable $procura): mixed
    {
        $this->_ext = '.php';
        try {
            return $procura();
        } finally {
            $this->_ext = '.ctp';
        }
    }

    /**
     * Helpers das telas. O FormHelper (o do sistema, sempre por POST) usa os templates do Figma (config/formulario.php) e não
     * escreve JavaScript inline nos campos obrigatórios (oninvalid, oninput), que a política de
     * conteúdo bloqueia: a mensagem do erro vem do servidor.
     *
     * @return void
     */
    public function initialize(): void
    {
        $this->addHelper('Vite');
        $this->addHelper('Form', ['templates' => 'formulario', 'autoSetCustomValidity' => false]);
    }
}
