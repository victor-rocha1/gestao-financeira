<?php
/**
 * Restaurar uma cópia (HT-08): as cópias guardadas no servidor e o envio de um arquivo baixado.
 * Escolher só abre a conferência; nada muda aqui.
 *
 * @var \App\View\AppView $this
 * @var string $endereco
 * @var bool $configurada Se a chave da cópia está no .env.
 * @var list<array{nome: string, caminho: string, tipo: string, quando: \Cake\I18n\DateTime}> $copias
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;

$tipos = [
    'diaria' => 'Cópia diária',
    'baixada' => 'Baixada por você',
    'antes' => 'O que havia antes de uma restauração',
    'enviada' => 'Enviada por você',
];
$lista = '';
foreach ($copias as $copia) {
    $lista .= $this->element('linha', [
        'titulo' => Formatador::formatarData(new Date($copia['quando'])) . ' de ' . $copia['quando']->format('Y, H:i'),
        'descricao' => $tipos[$copia['tipo']],
        'icone' => 'clock-counter-clockwise',
        'cor' => 'principal',
        'url' => $endereco . '/' . $copia['nome'],
        'tipo' => null,
        'valor' => null,
        'complemento' => null,
        'atributos' => [],
    ]);
}
if (!$configurada) {
    $lista = $this->element('aviso_fixo', ['tipo' => 'erro', 'titulo' => 'Falta a chave da cópia', 'texto' => 'Preencha COPIA_CHAVE no .env com a chave guardada no seu gerenciador de senhas.', 'link' => null]);
} elseif ($lista === '') {
    $lista = '<p class="configuracoes__vazio">Nenhuma cópia guardada ainda.</p>';
}
$enviar = $this->Form->create(null, ['type' => 'file', 'url' => $endereco, 'class' => 'restaurar__enviar'])
    . '<div class="campo"><label class="campo__rotulo" for="arquivo">Arquivo da cópia</label>'
    . '<input type="file" id="arquivo" name="arquivo" accept=".copia" required aria-describedby="arquivo-ajuda">'
    . '<p class="restaurar__ajuda" id="arquivo-ajuda">O arquivo .copia que você baixou. Antes de trocar, o sistema mostra o que muda.</p></div>'
    . $this->element('botao', ['texto' => 'Conferir o arquivo', 'variacao' => 'principal', 'icone' => null, 'imagem' => null, 'tipo' => 'submit', 'url' => null, 'desativado' => !$configurada, 'carregando' => false, 'atributos' => []])
    . $this->Form->end();
?>
<div class="configuracoes">
    <div class="configuracoes__coluna">
        <?= $this->element('secao', ['id' => 'guardadas', 'titulo' => 'Cópias guardadas', 'conteudo' => $lista, 'complemento' => null, 'descricao' => null]) ?>
    </div>
    <div class="configuracoes__coluna">
        <?= $this->element('secao', ['id' => 'enviar', 'titulo' => 'Enviar uma cópia', 'conteudo' => $enviar, 'complemento' => null, 'descricao' => null]) ?>
    </div>
</div>
