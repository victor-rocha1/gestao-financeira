<?php
/**
 * Aviso pelo Flash: $this->Flash->sucesso().
 *
 * @var \App\View\AppView $this
 * @var string $message
 * @var array $params
 */
echo $this->element('aviso', ['tipo' => 'sucesso', 'message' => $message, 'params' => $params]);
