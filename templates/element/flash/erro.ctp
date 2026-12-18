<?php
/**
 * Aviso pelo Flash: $this->Flash->erro().
 *
 * @var \App\View\AppView $this
 * @var string $message
 * @var array $params
 */
echo $this->element('aviso', ['tipo' => 'erro', 'message' => $message, 'params' => $params]);
