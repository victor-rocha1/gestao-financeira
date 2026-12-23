<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Apoio\Datas;
use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\AplicarOuResgatar;
use Financeiro\Action\AtualizarSaldoDoInvestimento;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Form\GastoForm;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\FaturasDoCartao;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\PreenchimentoDaRecorrencia;
use Financeiro\Service\SaldosDasContas;
use Financeiro\Service\SugestoesDeGasto;

/**
 * Lançar gasto (HU-09), com conta ou cartão de crédito (HU-16), e os Desfazer do aviso (HU-12),
 * iguais nos dois perfis (na empresa, HU-33 F2). O controller de cada perfil usa este trait e diz
 * o endereço do perfil em enderecoDoPerfil(). A retirada e o aporte do sócio (HU-33 F3) se
 * desfazem pela MovimentarSocio, que muda os dois perfis; quem não tem essa Action devolve null
 * em movimentarSocio().
 */
trait TelaDeLancar
{
    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * A Action da retirada e do aporte (no AppController de cada perfil; null no que não tem).
     */
    abstract protected function movimentarSocio(GravarLancamento $gravar): ?MovimentarSocio;

    /**
     * Depois de salvar no Lançar: o texto que vem depois do aviso, como o Livre da empresa.
     */
    protected function depoisDeLancar(): ?string
    {
        return null;
    }

    /**
     * GET mostra o formulário; POST valida, grava e volta para a tela de origem com o aviso.
     */
    public function novo(): ?Response
    {
        $hoje = Date::today();
        $form = new GastoForm($hoje);
        $voltar = $this->voltar();
        $chave = Text::uuid();

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $form->setData($dados);
            if ($form->validate($dados)) {
                $gasto = GastoForm::limpar($dados);
                try {
                    $gravar = new GravarLancamento($hoje, $this->usuarioId());
                    $lancamento = $gasto['pagar_com'] === GastoForm::CARTAO
                        ? (new LancarCompraNoCartao($gravar))->executar($gasto + ['chave_envio' => $chave])
                        : (new LancarGasto($gravar))->executar($gasto + ['chave_envio' => $chave]);
                    $this->avisarSalvo($this->salvo($gasto), $lancamento);
                    $parecida = (new ContasAPagarDoMes())->jaPagaParecida((int)$lancamento->id, $hoje);
                    if ($parecida !== null) {
                        $this->Flash->atencao($parecida);
                    }

                    return $this->redirect($voltar);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect($voltar);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $this->avisarErros(count($form->getErrors()));
            }
        } else {
            // Do checklist do Início (HU-31): já com o valor, a categoria e a conta da conta fixa.
            $doChecklist = (new PreenchimentoDaRecorrencia($hoje))->dados($this->request->getQuery('recorrencia')) ?? [];
            $form->setData($doChecklist + ['data' => $hoje->format('Y-m-d'), 'pagar_com' => GastoForm::CONTA, 'parcelas' => 1]);
        }

        $sugestoes = new SugestoesDeGasto();
        $this->set([
            'titulo' => 'Lançar gasto',
            'secao' => 'lancar',
            'form' => $form,
            'hoje' => $hoje,
            'chave' => $chave,
            'voltar' => $voltar,
            'atalhos' => $sugestoes->atalhos(),
            'descricoes' => $sugestoes->descricoes(),
            'categorias' => new ListaDeCategorias(),
            'contas' => (new SaldosDasContas())->resumo()['contas'],
            'cartoes' => (new ListaDeCartoes())->ativos(),
            'pessoas' => $this->fetchTable('Financeiro.Contas')->find('pessoas')->all()->toList(),
        ]);

        return null;
    }

    /**
     * "Como ficam as faturas" no Lançar (HU-16), em JSON: as duas primeiras faturas da compra,
     * com quanto têm hoje e quanto passam a ter, e o mês da última parcela. Dados inválidos:
     * a prévia vazia, sem erro.
     */
    public function faturas(): Response
    {
        $consulta = $this->request->getQueryParams();
        $data = Datas::deTexto($consulta['data'] ?? null);
        $valor = Dinheiro::deTexto((string)($consulta['valor'] ?? '')) ?? 0;
        $parcelas = (int)($consulta['parcelas'] ?? 0);
        $previa = null;
        if ($data !== null && $valor > 0 && $parcelas >= 1 && $parcelas <= LancarCompraNoCartao::MAXIMO_DE_PARCELAS && $valor >= $parcelas) {
            $previa = (new FaturasDoCartao())->previa((int)($consulta['cartao_id'] ?? 0), $data, $valor, $parcelas);
        }
        $faturas = [];
        foreach (array_slice($previa['faturas'] ?? [], 0, 2) as $indice => $fatura) {
            $mes = Formatador::formatarMes($fatura['mes']->year, $fatura['mes']->month);
            $rotulo = explode(' de ', $mes)[0];
            $faturas[] = [
                'rotulo' => $indice === 0 ? $rotulo . ', vence dia ' . $fatura['vence_em']->day : $rotulo,
                'atual' => Formatador::formatarCampo($fatura['atual']),
                'depois' => Formatador::formatarMoeda($fatura['depois']),
            ];
        }
        $termina = null;
        if (count($previa['faturas'] ?? []) > 2) {
            $ultima = end($previa['faturas'])['mes'];
            $termina = 'Termina em ' . mb_strtolower(Formatador::formatarMes($ultima->year, $ultima->month)) . '.';
        }

        return $this->response
            ->withType('application/json')
            ->withStringBody((string)json_encode(['faturas' => $faturas, 'termina' => $termina], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Desfaz o lançamento do aviso (exclusão reversível) e volta para a tela de onde veio.
     */
    public function desfazer(string $id): ?Response
    {
        return $this->desfazerCom($id, 'excluir', 'Lançamento desfeito.');
    }

    /**
     * Desfaz a exclusão (HU-12): o lançamento volta aos cálculos.
     */
    public function restaurar(string $id): ?Response
    {
        return $this->desfazerCom($id, 'restaurar', 'Exclusão desfeita.');
    }

    /**
     * Desfaz a última edição (HU-12).
     */
    public function desfazerEdicao(string $id): ?Response
    {
        return $this->desfazerCom($id, 'desfazerEdicao', 'Alteração desfeita.');
    }

    /**
     * O aviso de salvo com o Desfazer e, se houver, o texto do perfil depois dele.
     */
    protected function avisarSalvo(string $mensagem, Lancamento $lancamento): void
    {
        $depois = $this->depoisDeLancar();
        $this->Flash->sucesso(
            $depois === null ? $mensagem : $mensagem . '. ' . $depois,
            ['params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $lancamento->id . '/desfazer']],
        );
    }

    protected function avisarErros(int $erros): void
    {
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
    }

    /**
     * O aviso de salvo: "Lanches, R$ 32,50, salvo"; no cartão parcelado, com as parcelas.
     *
     * @param array<string, mixed> $gasto
     */
    private function salvo(array $gasto): string
    {
        $categoria = $this->fetchTable('Financeiro.Categorias')->get($gasto['categoria_id']);
        $valor = Formatador::formatarMoeda($gasto['valor_centavos']);
        if ($gasto['pagar_com'] === GastoForm::CARTAO) {
            $cartao = $this->fetchTable('Financeiro.Cartoes')->get($gasto['cartao_id'], contain: ['Contas']);
            $valor .= ($gasto['parcelas'] > 1 ? " em {$gasto['parcelas']}x" : '') . ' no ' . $cartao->conta->nome;
        }

        return sprintf('%s, %s, salvo', $categoria->nome, $valor);
    }

    /**
     * Roda uma operação de desfazer no lançamento do perfil aberto e volta para a tela de onde
     * veio. A retirada e o aporte vão pela MovimentarSocio (os dois perfis juntos).
     */
    private function desfazerCom(string $id, string $operacao, string $mensagem): ?Response
    {
        $this->request->allowMethod('post');
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get((int)$id);
        $inicio = $this->enderecoDoPerfil();
        try {
            $gravar = $this->gravarParaDesfazer($lancamento, $operacao);
            $socio = MovimentarSocio::doSocio($lancamento->tipo) ? $this->movimentarSocio($gravar) : null;
            $aplicacao = in_array($lancamento->tipo, [TipoLancamento::Aporte->value, TipoLancamento::Resgate->value], true);
            if ($socio !== null && $operacao !== 'desfazerEdicao') {
                $socio->{$operacao}($lancamento->id);
            } elseif ($aplicacao && $operacao === 'desfazerEdicao') {
                // Desfazer a edição de uma aplicação ou de um resgate confere o saldo dela (HU-36).
                (new AplicarOuResgatar($gravar, Date::today()))->desfazerEdicao($lancamento->id, $lancamento->versao);
            } else {
                $gravar->{$operacao}($lancamento->id, $lancamento->versao);
            }
            $this->Flash->sucesso($mensagem);
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $erro) {
            $this->Flash->erro($erro->getMessage());
        }

        return $this->redirect($this->caminhoDoPerfil($this->referer($inicio, true)) ?? $inicio);
    }

    /**
     * A GravarLancamento, depois de conferir que o saldo informado (HU-23), a aplicação ou o
     * resgate (HU-24) ainda se desfaz. Lançamento de outro tipo passa.
     */
    private function gravarParaDesfazer(Lancamento $lancamento, string $operacao): GravarLancamento
    {
        $hoje = Date::today();
        $gravar = new GravarLancamento($hoje, $this->usuarioId());
        (new AtualizarSaldoDoInvestimento($gravar, $hoje))->conferirDesfazer($lancamento, $operacao);
        $aplicacoes = new AplicarOuResgatar($gravar, $hoje);
        match ($operacao) {
            'excluir' => $aplicacoes->conferirExclusao($lancamento),
            'restaurar' => $aplicacoes->conferirRestauracao($lancamento),
            default => null,
        };

        return $gravar;
    }

    /**
     * Para onde o formulário volta: o campo `voltar` (POST), senão a tela de origem (GET).
     */
    protected function voltar(): string
    {
        $inicio = $this->enderecoDoPerfil();
        $pedido = $this->request->is('post')
            ? (string)$this->request->getData('voltar')
            : (string)($this->request->getQuery('voltar') ?? $this->referer($inicio, true));

        return $this->caminhoDoPerfil($pedido) ?? $inicio;
    }

    /**
     * Só caminhos do próprio perfil, fora do próprio Lançar.
     */
    private function caminhoDoPerfil(string $caminho): ?string
    {
        $perfil = $this->enderecoDoPerfil();
        if (!preg_match('#^' . preg_quote($perfil, '#') . '(/[a-z0-9/-]*)?$#', $caminho) || str_starts_with($caminho, $perfil . '/lancar')) {
            return null;
        }

        return $caminho;
    }
}
