<?php
declare(strict_types=1);

namespace Victor\Controller;

use Financeiro\Controller\TelaDeConfiguracoes;
use Financeiro\Controller\TelaDeRestauracao;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Configurações do perfil Pessoal (HU-05 e HU-37). A lógica é a do trait TelaDeConfiguracoes, a
 * mesma nos dois perfis.
 */
class ConfiguracoesController extends AppController
{
    use TelaDeConfiguracoes;
    use TelaDeRestauracao;

    /**
     * @return array{titulo: string, descricao: string, url: string|null}
     */
    protected function situacaoDaAbertura(): array
    {
        $posicao = (new PosicaoDeAbertura())->ler();

        return [
            'titulo' => 'Abertura de janeiro de 2027',
            'descricao' => $posicao['travada'] ? 'Concluída' : sprintf('Passo %d de %d', min(PosicaoDeAbertura::PASSOS, max(1, $posicao['passo'])), PosicaoDeAbertura::PASSOS),
            'url' => '/pessoal/abertura',
        ];
    }
}
