<?php
/**
 * Templates do FormHelper: dão aos campos o visual do Figma (componente "campo").
 * Carregado em src/View/AppView.php. Estilo em resources/css/componentes.css.
 */
return [
    'inputContainer' => '<div class="campo campo--{{type}}{{required}}">{{content}}</div>',
    'inputContainerError' => '<div class="campo campo--{{type}}{{required}} campo--erro">{{content}}{{error}}</div>',
    'label' => '<label class="campo__rotulo"{{attrs}}>{{text}}</label>',
    'error' => '<p class="campo__erro" id="{{id}}">{{content}}</p>',
];
