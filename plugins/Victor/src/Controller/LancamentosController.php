<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoDesatualizadoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarGasto;
use Financeiro\Form\GastoForm;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\SaldosDasContas;
use Financeiro\Service\SugestoesDeGasto;

/**
 * Lançar gasto (HU-09) e o Desfazer do aviso, no perfil Pessoal.
 */
class LancamentosController extends AppController
{
    private const INICIO = '/pessoal';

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
                    $lancamento = (new LancarGasto(new GravarLancamento($hoje, $this->usuarioId())))
                        ->executar($gasto + ['chave_envio' => $chave]);
                    $categoria = $this->fetchTable('Financeiro.Categorias')->get($gasto['categoria_id']);
                    $this->Flash->sucesso(
                        sprintf('%s, %s, salvo', $categoria->nome, Formatador::formatarMoeda($gasto['valor_centavos'])),
                        ['params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer']],
                    );

                    return $this->redirect($voltar);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect($voltar);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $erros = count($form->getErrors());
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $erros, $erros === 1 ? 'campo' : 'campos'));
            }
        } else {
            $form->setData(['data' => $hoje->format('Y-m-d')]);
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
        ]);

        return null;
    }

    /**
     * Desfaz o lançamento do aviso (exclusão reversível) e volta para a tela de onde veio.
     */
    public function desfazer(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get((int)$id);
        try {
            (new GravarLancamento(Date::today(), $this->usuarioId()))->excluir($lancamento->id, $lancamento->versao);
            $this->Flash->sucesso('Lançamento desfeito.');
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $erro) {
            $this->Flash->erro($erro->getMessage());
        }

        return $this->redirect($this->caminhoDoPerfil($this->referer(self::INICIO, true)) ?? self::INICIO);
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
     * Roda uma operação de desfazer da GravarLancamento no lançamento do perfil aberto e volta
     * para a tela de onde veio.
     */
    private function desfazerCom(string $id, string $operacao, string $mensagem): ?Response
    {
        $this->request->allowMethod('post');
        $lancamento = $this->fetchTable('Financeiro.Lancamentos')->get((int)$id);
        try {
            (new GravarLancamento(Date::today(), $this->usuarioId()))->{$operacao}($lancamento->id, $lancamento->versao);
            $this->Flash->sucesso($mensagem);
        } catch (LancamentoRecusadoException | LancamentoDesatualizadoException $erro) {
            $this->Flash->erro($erro->getMessage());
        }

        return $this->redirect($this->caminhoDoPerfil($this->referer(self::INICIO, true)) ?? self::INICIO);
    }

    /**
     * Para onde o formulário volta: o campo `voltar` (POST), senão a tela de origem (GET).
     */
    private function voltar(): string
    {
        $pedido = $this->request->is('post')
            ? (string)$this->request->getData('voltar')
            : (string)($this->request->getQuery('voltar') ?? $this->referer(self::INICIO, true));

        return $this->caminhoDoPerfil($pedido) ?? self::INICIO;
    }

    /**
     * Só caminhos do próprio perfil, fora do próprio Lançar.
     */
    private function caminhoDoPerfil(string $caminho): ?string
    {
        if (!preg_match('#^/pessoal(/[a-z0-9/-]*)?$#', $caminho) || str_starts_with($caminho, '/pessoal/lancar')) {
            return null;
        }

        return $caminho;
    }
}
