<?php
declare(strict_types=1);

namespace VR\Controller;

use App\Apoio\Formatador;
use App\Apoio\Mascara;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarConta;
use Financeiro\Action\MovimentarSocio;
use Financeiro\Controller\TelaDeLancar;
use Financeiro\Form\MovimentoForm;
use Financeiro\Form\SocioForm;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\LivreNoCaixa;
use Financeiro\Service\SaldosDasContas;

/**
 * Lançar da empresa (HU-33 F2 e F3): as abas Gasto (o mesmo Lançar do Pessoal, pelo trait
 * TelaDeLancar), Entrada (receita, ou o aporte do sócio) e Retirada do sócio. Depois de salvar,
 * o aviso diz quanto fica livre no caixa.
 */
class LancamentosController extends AppController
{
    use TelaDeLancar {
        novo as private novoGasto;
    }

    /**
     * O valor do chip "Aporte do sócio" na aba Entrada: não é categoria, é a MovimentarSocio.
     */
    public const APORTE = 'aporte';

    /**
     * Aba Gasto: o Lançar do Pessoal (trait), com o livre de agora para o "depois de salvar".
     */
    public function novo(): ?Response
    {
        $this->set('livre', (new LivreNoCaixa())->ler(Date::today())['livre']);

        return $this->novoGasto();
    }

    protected function depoisDeLancar(): ?string
    {
        return sprintf(
            'Livre no caixa da %s: %s',
            Configure::read('identidade.empresa.nome'),
            Mascara::moeda((new LivreNoCaixa())->ler(Date::today())['livre'], $this->valoresOcultos()),
        );
    }

    /**
     * Aba Entrada: dinheiro da empresa que entrou (receita com a categoria) ou o aporte do sócio,
     * que sai de uma conta do Pessoal.
     */
    public function entrada(): ?Response
    {
        $hoje = Date::today();
        $dados = (array)$this->request->getData();
        $aporte = ($dados['categoria_id'] ?? null) === self::APORTE;
        $form = $aporte ? new SocioForm($hoje) : new MovimentoForm($hoje, 'entrada');

        return $this->lancar('entrada', $form, function (array $dados, string $chave, GravarLancamento $gravar) use ($aporte): Lancamento {
            if ($aporte) {
                return $this->socio($gravar)->aportar(['chave_envio' => $chave] + SocioForm::limpar($dados));
            }

            return (new MovimentarConta($gravar))->entrada(['chave_envio' => $chave] + MovimentoForm::limpar($dados));
        }, fn(array $dados): string => $aporte ? 'Aporte' : (string)$this->fetchTable('Financeiro.Categorias')->get((int)$dados['categoria_id'])->nome);
    }

    /**
     * Aba Retirada: dinheiro que sai da empresa para o sócio (não é gasto) e entra no Pessoal.
     */
    public function retirada(): ?Response
    {
        $hoje = Date::today();

        return $this->lancar('retirada', new SocioForm($hoje), function (array $dados, string $chave, GravarLancamento $gravar): Lancamento {
            return $this->socio($gravar)->retirar(['chave_envio' => $chave] + SocioForm::limpar($dados));
        }, fn(): string => 'Retirada');
    }

    /**
     * O fluxo comum das abas Entrada e Retirada: GET mostra a aba; POST valida, grava e volta
     * para a tela de origem com o aviso, o Livre e o Desfazer.
     *
     * @param callable(array<string, mixed>, string, \Financeiro\Action\GravarLancamento): \Financeiro\Model\Entity\Lancamento $gravar
     * @param callable(array<string, mixed>): string $rotulo
     */
    private function lancar(string $aba, MovimentoForm|SocioForm $form, callable $gravar, callable $rotulo): ?Response
    {
        $hoje = Date::today();
        $voltar = $this->voltar();
        $chave = Text::uuid();

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            if ($form instanceof MovimentoForm) {
                $dados['de_quem'] = MovimentoForm::MEU;
            }
            $form->setData($dados);
            if ($form->validate($dados)) {
                try {
                    $lancamento = $gravar($dados, $chave, new GravarLancamento($hoje, $this->usuarioId()));
                    $valor = Formatador::formatarMoeda($lancamento->valor_total_centavos);
                    $this->avisarSalvo(sprintf('%s, %s, salvo', $rotulo($dados), $valor), $lancamento);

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
            $form->setData(['data' => $hoje->format('Y-m-d')]);
        }

        $this->viewBuilder()->setTemplate('movimento');
        $this->set([
            'titulo' => $aba === 'entrada' ? 'Lançar entrada' : 'Lançar retirada',
            'secao' => 'lancar',
            'aba' => $aba,
            'form' => $form,
            'hoje' => $hoje,
            'chave' => $chave,
            'voltar' => $voltar,
            'contas' => (new SaldosDasContas())->resumo()['contas'],
            'contasDoPessoal' => $this->movimentarSocio(new GravarLancamento($hoje, $this->usuarioId()))?->contasDoPessoal() ?? [],
            'entradas' => (new ListaDeCategorias())->resumo()['entradas'],
            'livre' => (new LivreNoCaixa())->ler($hoje)['livre'],
        ]);

        return null;
    }

    private function socio(GravarLancamento $gravar): MovimentarSocio
    {
        $socio = $this->movimentarSocio($gravar);
        if ($socio === null) {
            throw new LancamentoRecusadoException('Falta o perfil Pessoal para a retirada e o aporte.');
        }

        return $socio;
    }
}
