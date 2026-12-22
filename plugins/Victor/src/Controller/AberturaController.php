<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoConta;
use Financeiro\Form\AberturaForm;
use Financeiro\Form\CompraDaAberturaForm;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Abertura do perfil Pessoal (HU-14 e HU-32): a posição de 31/12/2026 em 7 passos. Contas e
 * saldos, reservas e terceiros, cartões, parcelas em andamento, investimentos, contas fixas e
 * o conferir, que trava. Quem grava é a GravarAbertura.
 */
class AberturaController extends AppController
{
    private const ABERTURA = '/pessoal/abertura';

    /**
     * Abre no passo onde parou. Travada, no 7.
     */
    public function index(): ?Response
    {
        $posicao = (new PosicaoDeAbertura())->ler();

        return $this->passo((string)($posicao['travada'] ? 7 : min(7, max(1, $posicao['passo']))));
    }

    /**
     * GET mostra o passo; POST grava e segue (ou, com "Continuar depois", volta ao Início).
     * O 4 e o 6 só seguem; o 7 trava.
     */
    public function passo(string $passo): ?Response
    {
        $numero = (int)$passo;
        $erros = [];
        $textos = [];
        if ($this->request->is('post')) {
            $lidos = match ($numero) {
                1 => AberturaForm::saldos($this->request->getData('saldos')),
                2 => AberturaForm::terceiros($this->request->getData('terceiros')),
                3 => AberturaForm::cartoes($this->request->getData('cartoes')),
                5 => AberturaForm::investimentos($this->request->getData('investimentos')),
                default => ['valores' => [], 'erros' => []],
            };
            $erros = $lidos['erros'];
            $textos = (array)$this->request->getData();
            if ($erros === []) {
                try {
                    $abertura = $this->abertura();
                    match ($numero) {
                        1 => $abertura->saldos($lidos['valores']),
                        2 => $abertura->terceiros($lidos['valores']),
                        3 => $abertura->cartoes($lidos['valores']),
                        4 => $abertura->parcelas(),
                        5 => $abertura->investimentos($lidos['valores']),
                        6 => $abertura->contasFixas(),
                        default => $abertura->travar(),
                    };
                    if ($numero === 7) {
                        $this->Flash->sucesso('Abertura concluída. Os saldos de 31/12/2026 estão travados.');

                        return $this->redirect('/pessoal');
                    }
                    if ($this->request->getData('depois')) {
                        $this->Flash->sucesso('Abertura guardada. Continue quando quiser.');

                        return $this->redirect('/pessoal');
                    }

                    return $this->redirect(self::ABERTURA . '/' . ($numero + 1));
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $quantos = count($erros);
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));
            }
        }

        return $this->mostrar($numero, $erros, $textos, $this->corrigir($numero));
    }

    /**
     * O formulário da compra parcelada. Com `?corrigir=id` no passo 4, vem com a compra para
     * corrigir.
     */
    private function corrigir(int $numero): CompraDaAberturaForm
    {
        $form = new CompraDaAberturaForm();
        $id = $this->request->getQuery('corrigir');
        if ($numero !== 4 || !is_numeric($id)) {
            return $form;
        }
        foreach ((new PosicaoDeAbertura())->ler()['parceladas'] as $compra) {
            if ($compra['id'] === (int)$id) {
                $form->setData([
                    'substitui' => $compra['id'],
                    'cartao_id' => $compra['cartao_id'],
                    'descricao' => $compra['descricao'],
                    'categoria_id' => $compra['categoria_id'],
                    'data' => $compra['data']->format('Y-m-d'),
                    'valor_parcela' => str_replace(['R$', "\u{a0}", ' '], '', Formatador::formatarMoeda($compra['parcela'])),
                    'total' => $compra['total'],
                    'faltam' => $compra['faltam'],
                ]);
            }
        }

        return $form;
    }

    /**
     * Passo 4: uma compra parcelada de antes de 2027. Com erro, volta ao passo com os campos.
     */
    public function compra(): ?Response
    {
        $form = new CompraDaAberturaForm();
        $dados = (array)$this->request->getData();
        if ($form->validate($dados)) {
            try {
                $limpos = CompraDaAberturaForm::limpar($dados);
                $this->abertura()->parcelada($limpos);
                $this->Flash->sucesso($limpos['substitui'] === null ? 'Compra adicionada.' : 'Compra corrigida.');

                return $this->redirect(self::ABERTURA . '/4');
            } catch (LancamentoRecusadoException $recusado) {
                $this->Flash->erro($recusado->getMessage());
            }
        } else {
            $quantos = count($form->getErrors());
            $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));
        }
        $form->setData($dados);

        return $this->mostrar(4, [], [], $form);
    }

    /**
     * Tira uma compra parcelada da Abertura.
     */
    public function excluirCompra(string $id): ?Response
    {
        try {
            $this->abertura()->excluirParcelada((int)$id);
            $this->Flash->sucesso('Compra tirada da Abertura.');
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect(self::ABERTURA . '/4');
    }

    /**
     * Destrava a Abertura para corrigir (fica no histórico).
     */
    public function reabrir(): ?Response
    {
        $this->abertura()->reabrir();
        $this->Flash->sucesso('Abertura reaberta. Ao terminar, comece de novo no passo 7.');

        return $this->redirect(self::ABERTURA . '/1');
    }

    private function abertura(): GravarAbertura
    {
        return new GravarAbertura(new GravarLancamento(Date::today(), $this->usuarioId()));
    }

    /**
     * @param array<string, string> $erros
     * @param array<string, mixed> $textos
     */
    private function mostrar(int $numero, array $erros, array $textos, CompraDaAberturaForm $compra): ?Response
    {
        $posicao = (new PosicaoDeAbertura())->ler();
        $contas = $this->fetchTable('Financeiro.Contas')->find()
            ->where(['Contas.arquivada_em IS' => null])
            ->orderBy(['Contas.id' => 'ASC'])
            ->all()
            ->toList();
        $comSaldo = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo());
        $campo = fn(int $centavos): string => $centavos === 0 ? '' : str_replace(['R$', "\u{a0}", ' '], '', Formatador::formatarMoeda($centavos));
        $cartoes = $this->fetchTable('Financeiro.Cartoes')->find()
            ->contain(['Contas'])
            ->where(['Contas.arquivada_em IS' => null])
            ->orderBy(['Cartoes.id' => 'ASC'])
            ->all()
            ->toList();
        $recorrencias = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->where(['Recorrencias.termina_em IS' => null])
            ->orderBy(['Recorrencias.dia_vencimento' => 'ASC', 'Recorrencias.id' => 'ASC'])
            ->all()
            ->toList();

        $this->set([
            'titulo' => 'Abertura de janeiro de 2027',
            'subtitulo' => 'Posição em 31 de dezembro de 2026',
            'secao' => 'abertura',
            'passo' => $numero,
            'posicao' => $posicao,
            'contas' => array_values(array_filter($contas, fn($conta): bool => in_array($conta->tipo, $comSaldo, true))),
            'pessoas' => array_values(array_filter($contas, fn($conta): bool => $conta->tipo === TipoConta::Pessoa->value)),
            'cartoes' => array_map(fn($cartao): array => ['cartao' => $cartao] + GravarAbertura::faturasDaAbertura($cartao), $cartoes),
            'investimentos' => $this->fetchTable('Financeiro.Investimentos')->find()
                ->contain(['Contas', 'Pessoas'])
                ->where(['Contas.arquivada_em IS' => null])
                ->orderBy(['Investimentos.id' => 'ASC'])
                ->all()
                ->toList(),
            'categorias' => $this->categoriasDeGasto(),
            'compra' => $compra,
            'chave' => Text::uuid(),
            'recorrencias' => $recorrencias,
            'erros' => $erros,
            'textos' => $textos,
            'campo' => $campo,
        ]);
        $this->render('index');

        return null;
    }

    /**
     * As categorias de gasto ativas para o select, agrupadas pela principal (como no Lançar).
     *
     * @return array<string, array<int, string>>
     */
    private function categoriasDeGasto(): array
    {
        $todas = $this->fetchTable('Financeiro.Categorias')->find()
            ->where(['Categorias.grupo' => 'gasto', 'Categorias.arquivada_em IS' => null])
            ->orderBy(['Categorias.ordem' => 'ASC', 'Categorias.id' => 'ASC'])
            ->all()
            ->toList();
        $grupos = [];
        foreach (array_filter($todas, fn($categoria): bool => $categoria->categoria_pai_id === null) as $principal) {
            $filhas = array_filter($todas, fn($categoria): bool => $categoria->categoria_pai_id === $principal->id);
            $grupos[$principal->nome] = $filhas === [] ? [$principal->id => $principal->nome] : [];
            foreach ($filhas as $filha) {
                $grupos[$principal->nome][$filha->id] = $filha->nome;
            }
        }

        return $grupos;
    }
}
