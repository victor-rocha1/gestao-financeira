<?php
/**
 * Aviso pelo Flash: $this->Flash->info().
 *
 * @var \App\View\AppView $this
 * @var string $message
 * @var array $params
 */
echo $this->element('aviso', ['tipo' => 'info', 'message' => $message, 'params' => $params]);
