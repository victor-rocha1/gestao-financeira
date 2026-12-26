<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\CadastrarConta;
use Financeiro\Action\Exception\ContaComMovimentacaoException;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MovimentarConta;
use Financeiro\Enum\TipoConta;
use Financeiro\Form\MovimentoForm;
use Financeiro\Model\Entity\Conta;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\ListaDeMovimentacoes;
use Financeiro\Service\OpcoesDaConta;
use Financeiro\Service\SaldosDasContas;

/**
 * Contas bancárias do perfil Pessoal (HU-07): saldos, o que é da mãe, reservas e o cadastro de
 * banco, carteira e pessoa. Movimentar conta (HU-10): transferir, entrada, retirada e ajustar
 * saldo. Recebe e responde; quem grava são as Actions CadastrarConta e MovimentarConta.
 */
class ContasController extends AppController
{
    private const LISTA = '/pessoal/contas-bancarias';

    /**
     * Extrato de uma conta no mês (HU-13): entradas, retiradas e de quem é o saldo.
     * Conta sem saldo (pessoa) ou de outro perfil: 404.
     */
    public function extrato(string $id): void
    {
        $hoje = Date::today();
        $extrato = (new ListaDeMovimentacoes($hoje))->extrato((int)$id, (string)$this->request->getQuery('mes'));
        // Hoje, quanto há no banco com o que está investido nele. Mês que passou: só o extrato.
        $contas = $extrato['periodo']['proximo'] === null ? (new SaldosDasContas())->resumo()['contas'] : [];
        $noBanco = current(array_filter($contas, fn(array $item): bool => $item['conta']->id === (int)$id && $item['noBanco'] !== $item['saldo']));
        $this->set([
            'titulo' => $extrato['conta']->nome,
            'subtitulo' => 'Entradas e retiradas, ' . mb_strtolower($extrato['periodo']['rotulo']),
            'secao' => 'contas-bancarias',
            'voltar' => '/pessoal/contas-bancarias',
            'extrato' => $extrato,
            'noBanco' => $noBanco === false ? null : $noBanco,
            'meses' => array_filter(ListaDeMovimentacoes::periodos($hoje), fn(string $valor): bool => str_contains($valor, '-'), ARRAY_FILTER_USE_KEY),
            // No Pessoal, a pessoa é a mãe (Figma). Com mais de uma, cada linha leva o nome.
            'pessoas' => $this->fetchTable('Financeiro.Contas')->find()
                ->where(['Contas.tipo' => TipoConta::Pessoa->value, 'Contas.arquivada_em IS' => null])
                ->count(),
        ]);
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $resumo = (new SaldosDasContas())->resumo();
        $this->set([
            'titulo' => 'Contas bancárias',
            'secao' => 'contas-bancarias',
            'resumo' => $resumo,
            'credito' => (new ListaDeCartoes())->aPagarPorConta(array_column($resumo['contas'], 'conta'), Date::today()),
        ]);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function nova(): ?Response
    {
        /** @var \Financeiro\Model\Entity\Conta $conta */
        $conta = $this->fetchTable('Financeiro.Contas')->newEmptyEntity();
        if ($this->request->is('post')) {
            $conta = (new CadastrarConta())->criar((array)$this->request->getData());
            if (!$conta->hasErrors()) {
                $this->Flash->sucesso('Conta cadastrada.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($conta, 'Nova conta');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function editar(string $id): ?Response
    {
        /** @var \Financeiro\Model\Entity\Conta $conta */
        $conta = $this->fetchTable('Financeiro.Contas')->get((int)$id);
        if ($this->request->is('post')) {
            $conta = (new CadastrarConta())->editar((int)$id, (array)$this->request->getData());
            if (!$conta->hasErrors()) {
                $this->Flash->sucesso('Conta salva.');

                return $this->redirect(self::LISTA);
            }
        }
        $this->formulario($conta, 'Editar conta');

        return null;
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function arquivar(string $id): Response
    {
        (new CadastrarConta())->arquivar((int)$id);
        $this->Flash->sucesso('Conta arquivada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function reativar(string $id): Response
    {
        (new CadastrarConta())->reativar((int)$id);
        $this->Flash->sucesso('Conta reativada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Apaga a conta sem movimentação; com movimentação, volta para a edição com o aviso.
     *
     * @param string $id
     * @return \Cake\Http\Response
     */
    public function apagar(string $id): Response
    {
        try {
            (new CadastrarConta())->apagar((int)$id);
        } catch (ContaComMovimentacaoException $erro) {
            $this->Flash->erro($erro->getMessage());

            return $this->redirect(self::LISTA . '/' . (int)$id . '/editar');
        }
        $this->Flash->sucesso('Conta apagada.');

        return $this->redirect(self::LISTA);
    }

    /**
     * Movimentar conta (HU-10), uma aba por vez. GET mostra a aba; POST valida, grava e volta
     * para a lista com o aviso e o Desfazer.
     */
    public function movimentar(string $aba = 'transferir'): ?Response
    {
        if (!in_array($aba, MovimentoForm::ABAS, true)) {
            throw new NotFoundException();
        }
        $hoje = Date::today();
        $form = new MovimentoForm($hoje, $aba);
        $chave = Text::uuid();
        // Vindo do extrato, a conta já vem escolhida.
        $pedida = $this->request->getQuery('conta');
        $escolhida = is_string($pedida) && ctype_digit($pedida) ? (int)$pedida : null;

        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $form->setData($dados);
            if ($form->validate($dados)) {
                $limpo = ['chave_envio' => $chave] + MovimentoForm::limpar($dados);
                if ($aba === 'ajustar') {
                    $limpo['data'] = $hoje;
                }
                try {
                    $movimentar = new MovimentarConta(new GravarLancamento($hoje, $this->usuarioId()));
                    $lancamento = match ($aba) {
                        'transferir' => $movimentar->transferir($limpo),
                        'entrada' => $movimentar->entrada($limpo),
                        'retirada' => $movimentar->retirada($limpo),
                        'ajustar' => $movimentar->ajustar($limpo),
                    };
                    $this->Flash->sucesso(
                        $this->salvo($aba, $limpo),
                        ['params' => ['desfazer' => '/pessoal/lancamentos/' . $lancamento->id . '/desfazer']],
                    );

                    return $this->redirect(self::LISTA);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect(self::LISTA);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $this->avisarErros(count($form->getErrors()));
            }
        } else {
            $form->setData([
                'data' => $hoje->format('Y-m-d'),
                'de_quem' => MovimentoForm::MEU,
                $aba === 'transferir' ? 'origem_id' : 'conta_id' => $escolhida,
            ]);
        }

        $this->set([
            'titulo' => 'Movimentar conta',
            'secao' => 'contas-bancarias',
            'form' => $form,
            'aba' => $aba,
            'escolhida' => $escolhida,
            'hoje' => $hoje,
            'chave' => $chave,
            'resumo' => (new SaldosDasContas())->resumo(),
            'entradas' => (new ListaDeCategorias())->resumo()['entradas'],
        ]);

        return null;
    }

    /**
     * O aviso de salvo de cada aba (Figma: Co-conta-*-salva).
     *
     * @param array<string, mixed> $limpo
     */
    private function salvo(string $aba, array $limpo): string
    {
        if ($aba === 'ajustar') {
            return $this->fetchTable('Financeiro.Contas')->get($limpo['conta_id'])->nome . ': saldo ajustado';
        }
        $valor = Formatador::formatarMoeda($limpo['valor_centavos']);

        return match ($aba) {
            'transferir' => "Transferência de $valor salva",
            'entrada' => "Entrada de $valor salva",
            default => "Retirada de $valor salva",
        };
    }

    /**
     * Formulário de nova conta e de edição, com as opções de tipo, banco e onde o dinheiro da
     * pessoa fica (bancos e carteira ativos do perfil, menos a própria conta).
     */
    private function formulario(Conta $conta, string $titulo): void
    {
        $this->set([
            'titulo' => $titulo,
            'secao' => 'contas-bancarias',
            'conta' => $conta,
        ] + (new OpcoesDaConta())->ler($conta, TipoConta::cadastraveis()));
        $this->viewBuilder()->setTemplate('formulario');
    }
}
