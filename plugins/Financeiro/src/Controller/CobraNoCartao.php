<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCobrancasDoCartao;
use Financeiro\Model\PerfilAberto;

/**
 * Ao abrir uma tela do perfil, as contas cobradas no cartão cujo dia chegou entram na fatura
 * (HU-31), com um aviso do que entrou. Os dois perfis chamam no beforeFilter. Só ao abrir uma
 * tela (GET) e depois da Abertura: antes dela, as faturas ainda estão sendo cadastradas.
 */
trait CobraNoCartao
{
    private function cobrarNoCartao(): void
    {
        if (!$this->request->is('get') || $this->request->is('ajax') || !PerfilAberto::definido()) {
            return;
        }
        if ($this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('abertura_concluida_em') === null) {
            return;
        }
        $hoje = Date::today();
        $entraram = (new LancarCobrancasDoCartao(new GravarLancamento($hoje, $this->usuarioId()), $hoje))->executar();
        if ($entraram === []) {
            return;
        }
        // Sem os valores: a tela pode estar com eles ocultos.
        $nomes = array_values(array_unique(array_column($entraram, 'nome')));
        $this->Flash->info(Text::toList($nomes, 'e') . (count($nomes) === 1 ? ' entrou sozinha' : ' entraram sozinhas') . ' na fatura do cartão.');
    }
}
