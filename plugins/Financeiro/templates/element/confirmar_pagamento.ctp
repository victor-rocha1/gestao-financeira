<?php
/**
 * Confirmação "já foi paga?" na gaveta (HU-33 F6 e HU-34; Figma: Co-vr-pagar-contabilidade e
 * Co-contas-a-pagar-condomi-nio): a conta de onde saiu e a data do pagamento.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $pagando A conta, a chave de envio, os erros, a conta, a data e o valor pago.
 * @var array<int, string> $contas
 * @var \Cake\I18n\Date $hoje
 * @var string $lista Endereço da lista (o "Ainda não" e o Fechar voltam para ela).
 * @var string $enderecoDoPerfil /pessoal ou /vr.
 * @var string $livre A frase do livre, como "O livre da empresa não muda.".
 */
use App\Apoio\Formatador;
use Financeiro\Service\ContasAPagarDoMes;

$moeda = fn(int $centavos): string => Formatador::formatarMoeda($centavos);
$item = $pagando['item'];
// Cobrada no cartão: entra na fatura no dia; aqui dá para adiantar ou dizer que saiu do banco.
$noCartao = $item['no_cartao'] !== null;
$erro = fn(string $campo): string => isset($pagando['erros'][$campo]) ? '<p class="campo__erro">' . h($pagando['erros'][$campo]) . '</p>' : '';
// O valor cadastrado errado se corrige daqui, e volta para cá.
$corrigir = ($item['recorrencia_id'] === null
    ? $lista . '/avulsas/' . $item['id'] . '/editar'
    : $enderecoDoPerfil . '/contas-fixas/' . $item['recorrencia_id'] . '/editar') . '?volta=' . $lista;
$conteudo = '<p class="pagar__valor">' . h($moeda($item['valor'])) . '</p>'
    . '<p class="pagar__corrigir"><a class="botao botao--discreto" href="' . h($corrigir) . '">' . $this->element('icone', ['nome' => 'pencil-simple']) . '<span>Corrigir valor ou vencimento</span></a></p>'
    . '<p class="pagar__ajuda">' . ($noCartao
        ? 'No cartão, a cobrança entra na fatura e nada sai da conta agora. No dia dela, isso acontece sozinho.'
        : 'O sistema só registra. O pagamento é feito no aplicativo do banco.') . '</p>'
    . $this->Form->create(null, ['url' => ContasAPagarDoMes::caminhoDoPagar($lista, $item, $hoje), 'class' => 'lancar', 'novalidate' => true])
    . $this->Form->hidden('chave_envio', ['value' => $pagando['chave']])
    . $this->Form->control('valor', ['type' => 'text', 'label' => 'Valor pago', 'value' => $pagando['valor'], 'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => false])
    . $erro('valor')
    . $this->Form->control('conta_id', ['type' => 'select', 'label' => $noCartao ? 'Onde foi cobrada' : 'Saiu de qual conta', 'options' => $contas, 'value' => $pagando['conta_id'], 'empty' => count($contas) > 1 ? 'Escolha a conta' : false, 'required' => false])
    . $erro('conta_id')
    . $this->Form->control('data', ['type' => 'date', 'label' => $noCartao ? 'Data da cobrança' : 'Data do pagamento', 'value' => $pagando['data'], 'max' => $hoje->format('Y-m-d'), 'required' => false])
    . $erro('data')
    . '<div class="aviso aviso--info" role="note">' . $this->element('icone', ['nome' => 'info', 'preenchido' => true])
    . '<p class="aviso__mensagem"><strong>' . h($livre) . '</strong> O previsto já estava descontado; se o valor pago for outro, muda só a diferença.</p></div>'
    . '<div class="lancar__acoes"><a class="botao botao--secundario" href="' . h($lista) . '">Ainda não</a>'
    . '<button type="submit" class="botao botao--principal">' . ($noCartao ? 'Já foi cobrada' : 'Já paguei') . '</button></div>'
    . $this->Form->end();
// A conta fixa atrasada de um mês que passou: lançada em outro mês, sai sem lançar de novo.
if ($item['recorrencia_id'] !== null && $item['competencia']->lessThan($hoje->firstOfMonth())) {
    $conteudo .= $this->Form->create(null, ['url' => $lista . '/' . $item['recorrencia_id'] . '/ja-estava-paga?mes=' . $item['competencia']->format('Y-m'), 'class' => 'pagar__cancelar'])
        . '<button type="submit" class="botao botao--discreto">Já estava paga</button>'
        . '<p class="pagar__ajuda">Já lancei este pagamento em outro mês. Marca sem lançar de novo.</p>'
        . $this->Form->end();
}
// A conta avulsa (HU-34 C5) também se cancela: sai da lista e fica no histórico.
if ($item['recorrencia_id'] === null) {
    $conteudo .= $this->Form->create(null, ['url' => $lista . '/avulsas/' . $item['id'] . '/cancelar', 'class' => 'pagar__cancelar'])
        . '<button type="submit" class="botao botao--discreto">Cancelar esta conta</button>'
        . '<p class="pagar__ajuda">Não será cobrada. Fica no histórico.</p>'
        . $this->Form->end();
}
echo $this->element('gaveta', [
    'id' => 'pagar',
    'titulo' => $item['nome'] . ($noCartao ? ' já foi cobrada?' : ' já foi paga?'),
    'conteudo' => $conteudo,
    'fechar' => $lista,
]);
