<?php
/**
 * Aviso pelo Flash: $this->Flash->atencao().
 *
 * @var \App\View\AppView $this
 * @var string $message
 * @var array $params
 */
echo $this->element('aviso', ['tipo' => 'atencao', 'message' => $message, 'params' => $params]);
