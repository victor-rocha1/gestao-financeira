<?php
/**
 * Início do perfil Pessoal (HU-35; Figma: Co-dashboard). O conteúdo é o elemento `inicio`, que
 * o Lançar também mostra por baixo da gaveta; o título e o menu vêm do layout `perfil`.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $inicio DadosDoInicio::dadosDoInicio()
 */
echo $this->element('inicio/inicio', ['inicio' => $inicio]);
