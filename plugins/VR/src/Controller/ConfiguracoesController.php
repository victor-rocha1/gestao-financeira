<?php
declare(strict_types=1);

namespace VR\Controller;

use Financeiro\Controller\TelaDeConfiguracoes;
use Financeiro\Controller\TelaDeRestauracao;

/**
 * Configurações do perfil da empresa (HU-05 e HU-37). A lógica é a do trait TelaDeConfiguracoes,
 * a mesma nos dois perfis.
 */
class ConfiguracoesController extends AppController
{
    use TelaDeConfiguracoes;
    use TelaDeRestauracao;

    /**
     * Sem o saldo inicial esta tela não abre: aqui ele já está feito, e dá para corrigir.
     *
     * @return array{titulo: string, descricao: string, url: string|null}
     */
    protected function situacaoDaAbertura(): array
    {
        return ['titulo' => 'Saldo inicial de janeiro de 2027', 'descricao' => 'Concluído. Toque para corrigir', 'url' => $this->telaDaAbertura()];
    }
}
