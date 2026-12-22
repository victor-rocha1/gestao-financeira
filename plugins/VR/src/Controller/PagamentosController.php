<?php
declare(strict_types=1);

namespace VR\Controller;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\PagarConta;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\LivreNoCaixa;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\SaldosDasContas;

/**
 * Pagamentos da empresa (HU-33 F6; Figma: Co-vr-pagamentos, Co-vr-pagar-contabilidade e as
 * versões do celular): o que falta pagar no mês, o que já foi pago, o separado para impostos e
 * o cartão. "Já paguei" e "Separar" gravam pela PagarConta.
 */
class PagamentosController extends AppController
{
    private const LISTA = '/vr/pagamentos';

    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        $this->set($this->dadosDaLista($hoje) + ['titulo' => 'Pagamentos', 'secao' => 'pagamentos', 'pagando' => null]);
    }

    /**
     * GET mostra a confirmação "já foi paga?" sobre a lista; POST grava o pagamento.
     */
    public function pagar(string $recorrencia): ?Response
    {
        $hoje = Date::today();
        // Duplo toque no "Já paguei": a primeira já gravou, a segunda volta com o aviso.
        $enviada = $this->request->is('post') ? $this->chave($this->request->getData('chave_envio')) : null;
        if ($enviada !== null && $this->fetchTable('Financeiro.Lancamentos')->exists(['Lancamentos.chave_envio' => $enviada])) {
            $this->Flash->info('Este lançamento já foi gravado.');

            return $this->redirect(self::LISTA);
        }
        $item = (new ContasAPagarDoMes())->daRecorrencia((int)$recorrencia, $hoje);
        if ($item === null) {
            throw new NotFoundException();
        }
        $chave = Text::uuid();
        $erros = [];
        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $data = is_string($dados['data'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dados['data']) ? new Date($dados['data']) : null;
            if ($data === null) {
                $erros['data'] = 'Informe a data do pagamento.';
            }
            if (!is_numeric($dados['conta_id'] ?? null)) {
                $erros['conta_id'] = 'Escolha a conta.';
            }
            if ($erros === []) {
                try {
                    $lancamento = (new PagarConta(new GravarLancamento($hoje, $this->usuarioId()), $hoje))->pagar((int)$recorrencia, [
                        'conta_id' => (int)$dados['conta_id'],
                        'data' => $data,
                        'chave_envio' => $chave,
                    ]);
                    $this->Flash->sucesso(
                        sprintf('%s, %s, pago', $item['nome'], Formatador::formatarMoeda($item['valor'])),
                        ['params' => ['desfazer' => '/vr/lancamentos/' . $lancamento->id . '/desfazer']],
                    );

                    return $this->redirect(self::LISTA);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect(self::LISTA);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            }
        }

        $this->set($this->dadosDaLista($hoje) + [
            'titulo' => 'Pagamentos',
            'secao' => 'pagamentos',
            'pagando' => [
                'item' => $item,
                'chave' => $chave,
                'erros' => $erros,
                'conta_id' => (string)($this->request->getData('conta_id') ?? $item['conta_id'] ?? ''),
                'data' => (string)($this->request->getData('data') ?? $hoje->format('Y-m-d')),
            ],
        ]);
        $this->render('index');

        return null;
    }

    /**
     * Separa um valor para os impostos (reserva "Impostos"), só por POST.
     */
    public function impostos(): Response
    {
        $this->request->allowMethod('post');
        $hoje = Date::today();
        $valor = Dinheiro::deTexto((string)$this->request->getData('valor'));
        $contas = (new SaldosDasContas())->resumo()['contas'];
        try {
            if ($valor === null || $valor <= 0) {
                throw new LancamentoRecusadoException('Informe um valor como 1.234,56.');
            }
            if ($contas === []) {
                throw new LancamentoRecusadoException('Cadastre uma conta antes de separar.');
            }
            (new PagarConta(new GravarLancamento($hoje, $this->usuarioId()), $hoje))
                ->separarParaImpostos((int)($contas[0]['conta']->id ?? 0), $valor);
            $this->Flash->sucesso(sprintf('%s separado para impostos', Formatador::formatarMoeda($valor)));
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect(self::LISTA);
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDaLista(Date $hoje): array
    {
        $resumo = (new SaldosDasContas())->resumo();
        $opcoes = [];
        foreach ($resumo['contas'] as $item) {
            $opcoes[$item['conta']->id] = $item['conta']->nome . ', ' . Formatador::formatarMoeda($item['saldo']);
        }

        return [
            'hoje' => $hoje,
            'pagamentos' => (new ContasAPagarDoMes())->ler($hoje),
            'impostos' => (new LivreNoCaixa())->ler($hoje)['impostos'],
            'cartoes' => (new ListaDeCartoes())->ativos(),
            'contas' => $opcoes,
        ];
    }
}
