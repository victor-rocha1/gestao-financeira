<?php
/**
 * Formulário do gasto (HU-09 e HU-12): o Lançar e o Editar usam o mesmo.
 *
 * Valor primeiro; "Com o que foi?" com os atalhos das subcategorias mais usadas e as
 * principais; depois de escolher, as subcategorias, a descrição (com as já usadas), a conta e
 * a data. Sem JavaScript, tudo aparece de uma vez e o formulário funciona igual.
 *
 * Com cartão cadastrado (HU-16; Figma: Co-lanc-ar-compra-parcelada): "Pagar com" troca entre
 * a conta e o cartão; no cartão, as parcelas e "Como ficam as faturas", que vem de
 * `previaDasFaturas` (no Pessoal, /pessoal/lancar/faturas). O Editar (HU-12) não passa cartões:
 * lá é só conta. Nos dois perfis (HU-33): quem chama passa os endereços.
 *
 * Editar compra no cartão (HU-20; Figma: Co-compra-parcelada-editar): com `compra`, o valor
 * vira o total, o cartão e a data aparecem só para ler e as parcelas começam depois das que
 * estão em faturas fechadas, com o aviso de quantas não mudam. Com tudo em faturas fechadas,
 * sem valor nem parcelas: só a categoria e a descrição.
 *
 * @var \App\View\AppView $this
 * @var \Financeiro\Form\GastoForm $form
 * @var \Cake\I18n\Date $hoje
 * @var string $acao Endereço do envio.
 * @var array<string, string> $ocultos Campos escondidos (chave_envio e voltar, ou versao).
 * @var string $voltar Para onde o Cancelar leva.
 * @var string $botao Texto do botão de salvar.
 * @var list<\Financeiro\Model\Entity\Categoria> $atalhos
 * @var array<int, list<string>> $descricoes
 * @var \Financeiro\Service\ListaDeCategorias $categorias
 * @var list<array{conta: \Financeiro\Model\Entity\Conta, saldo: int}> $contas
 * @var list<\Financeiro\Model\Entity\Cartao> $cartoes Cartões ativos; vazio, só conta.
 * @var string|null $previaDasFaturas Endereço do "Como ficam as faturas" (só com cartão).
 * @var string|null $cabecalho HTML pronto no topo do formulário, como as abas do Lançar da empresa.
 * @var string|null $rodape HTML pronto antes dos botões, como o Livre depois de salvar da empresa.
 * @var array{cartao: string, data: string, parcelas: array<int, string>|null, travadas: int, valor_travado: int, aviso: array{titulo: string, texto: string}|null}|null $compra
 * @var list<\Financeiro\Model\Entity\Conta> $pessoas Com quem dividir (HU-36; Figma: Co-lanc-ar-despesa-restaurantes,
 *   "De quem é"). Vazio: o campo não aparece e o gasto é todo seu.
 */
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Form\GastoForm;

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
$cartoes ??= [];
$compra ??= null;
$comValor = $compra === null || $compra['parcelas'] !== null;
$noCartao = $cartoes !== [] && GastoForm::noCartao((array)$form->getData());
$opcoesDeCartao = [];
foreach ($cartoes as $cartao) {
    $opcoesDeCartao[$cartao->id] = (string)$cartao->conta?->nome;
}
$opcoesDeParcelas = [1 => 'À vista'];
foreach (range(2, LancarCompraNoCartao::MAXIMO_DE_PARCELAS) as $numero) {
    $opcoesDeParcelas[$numero] = $numero . 'x';
}
$opcoesDeConta = [];
foreach ($contas as $item) {
    $opcoesDeConta[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
}
?>
<div class="lancar-pagina">
<?= $this->Form->create($form, [
    'url' => $acao,
    'class' => 'lancar',
    'novalidate' => true,
    'x-data' => 'formularioGasto',
    'x-on:submit' => 'enviar',
    'data-categoria' => $escolhida,
    'data-principal' => $principalEscolhida,
]) ?>
    <?php foreach ($ocultos as $nome => $valor) : ?>
        <?= $this->Form->hidden($nome, ['value' => $valor]) ?>
    <?php endforeach; ?>
    <?= $cabecalho ?? '' ?>

    <div class="aviso aviso--atencao lancar__sem-internet" role="status" hidden data-sem-internet>
        <?= $this->element('icone', ['nome' => 'wifi-slash', 'preenchido' => true]) ?>
        <p class="aviso__mensagem">Sem internet. O que você digitou continua aqui: salve quando a conexão voltar.</p>
    </div>

    <?php if ($comValor) : ?>
        <?= $this->element('valor_grande', [
            'nome' => 'valor',
            'rotulo' => $compra === null ? 'Valor' : 'Valor total',
            'valor' => (string)$form->getData('valor'),
            'erro' => $erroValor,
            'autofocus' => true,
        ]) ?>
    <?php endif; ?>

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

    <div class="lancar__resto" data-resto x-on:change="mudouPagamento">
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

        <?php if ($compra !== null) : ?>
            <div class="formulario__dupla">
                <div class="campo">
                    <span class="campo__rotulo">Cartão</span>
                    <p class="compra__fixo"><?= h($compra['cartao']) ?></p>
                </div>
                <?php if ($compra['parcelas'] !== null) : ?>
                    <?= $this->Form->control('parcelas', [
                        'type' => 'select',
                        'label' => 'Parcelas',
                        'options' => $compra['parcelas'],
                        'empty' => false,
                        'required' => false,
                        'data-travadas' => (string)$compra['travadas'],
                        'data-travado' => (string)$compra['valor_travado'],
                    ]) ?>
                <?php endif; ?>
            </div>
            <div class="campo">
                <span class="campo__rotulo">Comprado em</span>
                <p class="compra__fixo"><?= h($compra['data']) ?></p>
            </div>
            <?php if ($compra['aviso'] !== null) : ?>
                <?= $this->element('aviso_fixo', ['tipo' => 'info'] + $compra['aviso']) ?>
            <?php endif; ?>
        <?php else : ?>
        <?php if ($cartoes !== []) : ?>
            <fieldset class="lancar__pagar movimentar__escolha">
                <legend class="campo__rotulo">Pagar com</legend>
                <div class="abas">
                    <?php foreach ([GastoForm::CONTA => 'Conta', GastoForm::CARTAO => 'Cartão de crédito'] as $valor => $rotulo) : ?>
                        <label class="abas__aba">
                            <input type="radio" class="chip__radio" name="pagar_com" value="<?= $valor ?>"<?= ($valor === GastoForm::CARTAO) === $noCartao ? ' checked' : '' ?>>
                            <?= h($rotulo) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endif; ?>

        <div class="lancar__pagamento" data-pagar="<?= GastoForm::CONTA ?>">
            <?= $this->Form->control('conta_id', [
                'type' => 'select',
                'label' => 'Conta',
                'options' => $opcoesDeConta,
                'required' => false,
            ]) ?>
        </div>

        <?php if ($cartoes !== []) : ?>
            <div class="lancar__pagamento formulario__dupla" data-pagar="<?= GastoForm::CARTAO ?>">
                <?= $this->Form->control('cartao_id', [
                    'type' => 'select',
                    'label' => 'Cartão',
                    'options' => $opcoesDeCartao,
                    'empty' => false,
                    'required' => false,
                ]) ?>
                <?= $this->Form->control('parcelas', [
                    'type' => 'select',
                    'label' => 'Parcelas',
                    'options' => $opcoesDeParcelas,
                    'empty' => false,
                    'required' => false,
                ]) ?>
            </div>
        <?php endif; ?>

        <?= $this->Form->control('data', [
            'type' => 'date',
            'label' => 'Data',
            'max' => $hoje->format('Y-m-d'),
            'min' => (new Date('2027-01-01'))->format('Y-m-d'),
            'required' => false,
        ]) ?>

        <?php if (($pessoas ?? []) !== []) : ?>
            <?php
            $deQuem = [GastoForm::MEU => 'Meu'];
            foreach ($pessoas as $pessoa) {
                $deQuem[$pessoa->id] = 'Dividido com ' . $pessoa->nome;
            }
            ?>
            <div class="formulario__dupla">
                <?= $this->Form->control('de_quem', [
                    'type' => 'select',
                    'label' => 'De quem é',
                    'options' => $deQuem,
                    'empty' => false,
                    'required' => false,
                ]) ?>
                <div data-parte>
                    <?= $this->Form->control('parte', [
                        'label' => 'A parte dela',
                        'inputmode' => 'decimal',
                        'autocomplete' => 'off',
                        'placeholder' => '0,00',
                        'required' => false,
                        'x-on:input' => 'mascararValor',
                    ]) ?>
                </div>
            </div>
            <p class="formulario__ajuda" data-parte>A parte dela fica como o que ela te deve, fora dos seus gastos.</p>
        <?php endif; ?>

        <?php if ($cartoes !== []) : ?>
            <section class="lancar__previa" data-previa data-endereco="<?= h($this->Url->build((string)($previaDasFaturas ?? ''))) ?>" aria-live="polite" hidden>
                <h3 class="lancar__previa-titulo">Como ficam as faturas</h3>
                <ul class="lancar__previa-lista" data-previa-lista></ul>
                <p class="lancar__previa-fim" data-previa-fim></p>
            </section>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?= $rodape ?? '' ?>

    <div class="lancar__acoes">
        <a class="botao botao--secundario" href="<?= h($this->Url->build($voltar)) ?>">Cancelar</a>
        <button type="submit" class="botao botao--principal"><?= h($botao) ?></button>
    </div>
<?= $this->Form->end() ?>
</div>
