<?php
/**
 * O olho do Início (HU-37; Figma: Co-dashboard-valores-ocultos): mostra ou esconde os valores,
 * sem mudar a preferência "Abrir com valores ocultos".
 *
 * @var \App\View\AppView $this
 * @var bool $ocultos Se os valores estão escondidos agora.
 * @var string $url Para onde vai o POST.
 */
?>
<?= $this->Form->create(null, ['url' => $url, 'class' => 'olho']) ?>
<?= $this->Form->hidden('ocultos', ['value' => $ocultos ? '0' : '1', 'id' => false]) ?>
<button type="submit" class="olho__botao" aria-label="<?= $ocultos ? 'Mostrar valores' : 'Ocultar valores' ?>"><?= $this->element('icone', ['nome' => $ocultos ? 'eye-slash' : 'eye']) ?></button>
<?= $this->Form->end() ?>
