<?php
/**
 * O aviso do que vence nos próximos dias, no Início dos dois perfis (HU-37). Liga e desliga em
 * Configurações > Preferências.
 *
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $avisos AvisosDeVencimento::ler()
 * @var \Cake\I18n\Date $hoje
 * @var string $lista Endereço da lista das contas a pagar do perfil.
 * @var bool $valoresOcultos
 */
use App\Apoio\Mascara;

if ($avisos === []) {
    return;
}
$quando = function (array $item) use ($hoje): string {
    $dias = (int)$hoje->diffInDays($item['vence_em'], false);

    return match ($dias) {
        0 => 'hoje',
        1 => 'amanhã',
        default => "em $dias dias",
    };
};
$itens = array_map(
    fn(array $item): string => sprintf('%s, %s (%s)', $item['nome'], $quando($item), Mascara::moeda((int)$item['valor'], !empty($valoresOcultos))),
    $avisos,
);
echo $this->element('aviso_fixo', [
    'tipo' => 'atencao',
    'titulo' => count($avisos) === 1 ? '1 conta vence nos próximos dias' : count($avisos) . ' contas vencem nos próximos dias',
    'texto' => implode(' · ', $itens),
    'link' => '<a class="botao botao--discreto" href="' . h($this->Url->build($lista)) . '">Ver contas a pagar</a>',
]);
