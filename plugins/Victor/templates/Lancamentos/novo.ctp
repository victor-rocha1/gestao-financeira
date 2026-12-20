<?php
/**
 * Lançar gasto (HU-09; Figma: Co-lanc-ar-despesa, Co-lanc-ar-despesa-restaurantes,
 * Co-lanc-ar-despesa-erro e Ce-lanc-ar-despesa).
 *
 * Valor primeiro; "Com o que foi?" com os atalhos das subcategorias mais usadas e as
 * principais; depois de escolher, as subcategorias, a descrição (com as já usadas), a conta e
 * a data. Sem JavaScript, tudo aparece de uma vez e o formulário funciona igual.
 * Fora do MVP 1: "Pagar com" (cartão), "De quem é" e "Livre depois de salvar".
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\GastoForm $form
 * @var \Cake\I18n\Date $hoje
 * @var string $chave
 * @var string $voltar
 * @var list<\Financeiro\Model\Entity\Categoria> $atalhos
 * @var array<int, list<string>> $descricoes
 * @var \Financeiro\Service\ListaDeCategorias $categorias
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;

if ($contas === []) {
    echo $this->element('estado_vazio', [
        'titulo' => 'Cadastre uma conta antes de lançar.',
        'texto' => 'O gasto sai de uma conta ou da carteira.',
        'acao' => $this->element('botao', [
            'texto' => 'Cadastrar conta',
            'icone' => 'plus',
            'url' => '/pessoal/contas-bancarias/nova',
            'variacao' => 'principal',
            'imagem' => null,
            'tipo' => 'button',
            'desativado' => false,
            'carregando' => false,
            'atributos' => [],
        ]),
    ]);

    return;
}

$gastos = $categorias->resumo()['gastos'];
$escolhida = (string)$form->getData('categoria_id');
$principalEscolhida = '';
foreach ($gastos as $item) {
    $ids = array_map(fn($categoria): string => (string)$categoria->id, [$item['categoria'], ...$item['subcategorias']]);
    if ($escolhida !== '' && in_array($escolhida, $ids, true)) {
        $principalEscolhida = (string)$item['categoria']->id;
    }
}
$erro = fn(string $campo): ?string => ($form->getErrors()[$campo] ?? []) === [] ? null : (string)current($form->getErrors()[$campo]);
$erroValor = $erro('valor');
$erroCategoria = $erro('categoria_id');
$opcoesDeConta = [];
foreach ($contas as $item) {
    $opcoesDeConta[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
}
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => '/pessoal/lancar',
    'class' => 'lancar',
    'novalidate' => true,
    'x-data' => 'formularioGasto',
    'x-on:submit' => 'enviar',
    'data-categoria' => $escolhida,
    'data-principal' => $principalEscolhida,
]) ?>
    <?= $this->Form->hidden('chave_envio', ['value' => $chave]) ?>
    <?= $this->Form->hidden('voltar', ['value' => $voltar]) ?>

    <div class="aviso aviso--atencao lancar__sem-internet" role="status" hidden data-sem-internet>
        <?= $this->element('icone', ['nome' => 'wifi-slash', 'preenchido' => true]) ?>
        <p class="aviso__mensagem">Sem internet. O que você digitou continua aqui: salve quando a conexão voltar.</p>
    </div>

    <div class="campo valor-grande<?= $erroValor ? ' campo--erro' : '' ?>">
        <label class="campo__rotulo" for="valor">Valor</label>
        <span class="valor-grande__linha">
            <span class="valor-grande__moeda" aria-hidden="true">R$</span>
            <input type="text" id="valor" name="valor" class="valor-grande__campo" inputmode="decimal" autocomplete="off"
                placeholder="0,00" autofocus="autofocus" value="<?= h((string)$form->getData('valor')) ?>"
                x-on:input="mascararValor"<?= $erroValor ? ' aria-invalid="true" aria-describedby="valor-erro"' : '' ?>>
        </span>
        <?php if ($erroValor) : ?>
            <p class="campo__erro" id="valor-erro"><?= h($erroValor) ?></p>
        <?php endif; ?>
    </div>

    <fieldset class="lancar__categoria<?= $erroCategoria ? ' lancar__categoria--erro' : '' ?>" x-on:change="trocarCategoria">
        <legend class="campo__rotulo">Com o que foi?</legend>

        <div class="lancar__escolher" data-escolher>
            <?php if ($atalhos !== []) : ?>
                <div class="lancar__atalhos chips">
                    <?php foreach ($atalhos as $atalho) : ?>
                        <button type="button" class="chip" data-categoria="<?= (int)$atalho->id ?>" data-principal="<?= (int)$atalho->categoria_pai_id ?>" x-on:click="escolherAtalho"><?= h($atalho->nome) ?></button>
                    <?php endforeach; ?>
                </div>
                <p class="campo__rotulo">Ou escolha a categoria</p>
            <?php endif; ?>
            <div class="lancar__principais">
                <?php foreach ($gastos as $item) :
                    $aparencia = $categorias->aparencia($item['categoria']);
                    ?>
                    <button type="button" class="opcao" data-principal="<?= (int)$item['categoria']->id ?>" x-on:click="escolherPrincipal">
                        <span class="linha__icone linha__icone--<?= h($aparencia['cor']) ?>"><?= $this->element('icone', ['nome' => $aparencia['icone'] ?? 'tag', 'preenchido' => true]) ?></span>
                        <?= h($item['categoria']->nome) ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="formulario__ajuda" data-depois>O resto aparece depois de escolher.</p>
        </div>

        <?php foreach ($gastos as $item) :
            $principal = $item['categoria'];
            $aparencia = $categorias->aparencia($principal);
            $opcoes = $item['subcategorias'] === [] ? [$principal] : $item['subcategorias'];
            ?>
            <div class="lancar__painel" data-painel="<?= (int)$principal->id ?>">
                <div class="lancar__escolhida">
                    <span class="linha__icone linha__icone--<?= h($aparencia['cor']) ?>"><?= $this->element('icone', ['nome' => $aparencia['icone'] ?? 'tag', 'preenchido' => true]) ?></span>
                    <span class="lancar__nome"><?= h($principal->nome) ?></span>
                    <button type="button" class="botao botao--discreto" x-on:click="trocar" data-trocar hidden>Trocar</button>
                </div>
                <div class="chips">
                    <?php foreach ($opcoes as $opcao) : ?>
                        <label class="chip">
                            <input type="radio" class="chip__radio" name="categoria_id" value="<?= (int)$opcao->id ?>"<?= $escolhida === (string)$opcao->id ? ' checked' : '' ?>>
                            <?= h($opcao->nome) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if ($erroCategoria) : ?>
            <p class="campo__erro"><?= h($erroCategoria) ?></p>
        <?php endif; ?>
    </fieldset>

    <div class="lancar__resto" data-resto>
        <?= $this->Form->control('descricao', [
            'label' => 'Descrição (opcional)',
            'maxlength' => 160,
            'autocomplete' => 'off',
            'required' => false,
        ]) ?>
        <?php foreach ($descricoes as $categoriaId => $textos) : ?>
            <div class="chips" data-sugestoes="<?= (int)$categoriaId ?>" hidden>
                <?php foreach ($textos as $texto) : ?>
                    <button type="button" class="chip" data-texto="<?= h($texto) ?>" x-on:click="usarDescricao"><?= h($texto) ?></button>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <?= $this->Form->control('conta_id', [
            'type' => 'select',
            'label' => 'Conta',
            'options' => $opcoesDeConta,
            'required' => false,
        ]) ?>

        <?= $this->Form->control('data', [
            'type' => 'date',
            'label' => 'Data',
            'max' => $hoje->format('Y-m-d'),
            'min' => (new Date('2027-01-01'))->format('Y-m-d'),
            'required' => false,
        ]) ?>
    </div>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= h($this->Url->build($voltar)) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal">Salvar despesa</button>
    </div>
<?= $this->Form->end() ?>
</div>
