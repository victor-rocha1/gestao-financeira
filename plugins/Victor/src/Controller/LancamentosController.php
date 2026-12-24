<?php
declare(strict_types=1);

namespace Victor\Controller;

use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Controller\TelaDeLancar;
use Financeiro\Service\CalculadoraDinheiroLivre;

/**
 * Lançar gasto (HU-09), com conta ou cartão de crédito (HU-16), e o Desfazer do aviso, no
 * perfil Pessoal. A lógica é a do trait TelaDeLancar, a mesma da empresa. Vindo do Início, o
 * Lançar abre na gaveta por cima dele (HU-35 D3), com o "Disponível depois de salvar".
 */
class LancamentosController extends AppController
{
    use DadosDoInicio;
    use TelaDeLancar {
        novo as private novoGasto;
    }

    public function novo(): ?Response
    {
        $resposta = $this->novoGasto();
        if ($resposta !== null) {
            return $resposta;
        }
        $hoje = Date::today();
        $fundo = $this->viewBuilder()->getVar('voltar') === $this->enderecoDoPerfil() ? $this->dadosDoInicio($hoje) : null;
        if ($fundo !== null && !empty($fundo['erro'])) {
            // Sem o banco o Início não carregou: o livre também não, e o Lançar segue sem ele.
            $this->set(['livre' => null, 'fundo' => null]);

            return null;
        }
        if ($fundo !== null && $fundo['abertura']) {
            $fundo = null;
        }
        $this->set([
            'livre' => $fundo['livre']['livre'] ?? (new CalculadoraDinheiroLivre())->ler($hoje)['livre'],
            'fundo' => $fundo,
        ]);
        if ($fundo !== null) {
            $this->set(['titulo' => $this->tituloDoInicio($hoje), 'secao' => 'inicio']);
        }

        return null;
    }
}
