<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Apoio\Datas;
use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\CadastrarContaAvulsa;
use Financeiro\Action\Exception\MarcaRecusadaException;
use Financeiro\Action\Exception\EnvioRepetidoException;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\MarcarRecorrencia;
use Financeiro\Action\PagarConta;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\ContasAPagarDoMes;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\LivreNoCaixa;
use Financeiro\Service\ListaDeCartoes;
use Financeiro\Service\SaldosDasContas;

/**
 * Pagamentos do mês (HU-33 F6, na empresa; HU-34 Contas a pagar, no Pessoal): o que falta
 * pagar, o que já foi pago, o "Já paguei" de cada conta fixa e, na empresa, o separado para
 * impostos. Quem lê é a ContasAPagarDoMes; quem grava, a PagarConta. O controller de cada
 * perfil usa este trait e diz o endereço da lista em telaDePagamentos().
 */
trait TelaDePagamentos
{
    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * @return array{lista: string, titulo: string, secao: string}
     */
    abstract protected function telaDePagamentos(): array;

    /**
     * @return void
     */
    public function index(): void
    {
        $hoje = Date::today();
        $this->set($this->dadosDaLista($hoje) + ['titulo' => $this->telaDePagamentos()['titulo'], 'secao' => $this->telaDePagamentos()['secao'], 'pagando' => null]);
    }

    /**
     * GET mostra a confirmação "já foi paga?" sobre a lista; POST grava o pagamento. A conta
     * de um mês atrasado vem com `?mes=AAAA-MM`.
     */
    public function pagar(string $recorrencia): ?Response
    {
        $hoje = Date::today();
        $competencia = ContasAPagarDoMes::mesDoEndereco($this->request->getQuery('mes'));

        return $this->confirmarPagamento(
            fn(): ?array => (new ContasAPagarDoMes())->daRecorrencia((int)$recorrencia, $hoje, $competencia),
            fn(PagarConta $pagar, array $dados): Lancamento => $pagar->pagar((int)$recorrencia, $dados + ['competencia' => $competencia]),
        );
    }

    /**
     * "Já estava paga" (HU-34): a conta atrasada de um mês que passou, paga e lançada em outro
     * mês, sai da lista sem lançar de novo (a marca à mão do checklist). Só por POST, com
     * `?mes=AAAA-MM`.
     */
    public function jaEstavaPaga(string $recorrencia): Response
    {
        $this->request->allowMethod('post');
        $hoje = Date::today();
        $competencia = ContasAPagarDoMes::mesDoEndereco($this->request->getQuery('mes'));
        $item = $competencia === null ? null : (new ContasAPagarDoMes())->daRecorrencia((int)$recorrencia, $hoje, $competencia);
        if ($item === null) {
            throw new NotFoundException();
        }
        try {
            (new MarcarRecorrencia($hoje))->marcar((int)$recorrencia, $competencia);
            $this->Flash->sucesso(sprintf('%s de %s marcada como paga.', $item['nome'], Formatador::nomeDoMes($competencia)));
        } catch (MarcaRecusadaException $recusa) {
            $this->Flash->erro($recusa->getMessage());
        }

        return $this->redirect($this->telaDePagamentos()['lista']);
    }

    /**
     * O "Já paguei" da conta avulsa (HU-34 C5), como o da conta fixa.
     */
    public function pagarAvulsa(string $id): ?Response
    {
        $hoje = Date::today();

        return $this->confirmarPagamento(
            fn(): ?array => (new ContasAPagarDoMes())->daAvulsa((int)$id, $hoje),
            fn(PagarConta $pagar, array $dados): Lancamento => $pagar->pagarAvulsa((int)$id, $dados),
        );
    }

    /**
     * Nova conta avulsa (HU-34 C5): IPVA, consulta, o que não se repete.
     */
    public function novaConta(): ?Response
    {
        $conta = $this->fetchTable('Financeiro.ContasAPagar')->newEmptyEntity();
        if ($this->request->is('post')) {
            $conta = (new CadastrarContaAvulsa(Date::today()))->criar((array)$this->request->getData());
            if (!$conta->hasErrors()) {
                // A de um mês que vem só aparece no mês dela: o aviso diz quando.
                $mes = $conta->get('competencia');
                $quando = $mes->greaterThan(Date::today()->firstOfMonth()) ? ' Aparece em ' . Formatador::nomeDoMes($mes) . ' de ' . $mes->year . '.' : '';
                $this->Flash->sucesso($conta->get('nome') . ' cadastrada.' . $quando);

                return $this->redirect($this->telaDePagamentos()['lista']);
            }
            $this->Flash->erro('Não foi salvo. Confira os campos.');
        }
        $this->set($this->dadosDaLista(Date::today()) + [
            'titulo' => 'Nova conta',
            'secao' => $this->telaDePagamentos()['secao'],
            'voltar' => $this->telaDePagamentos()['lista'],
            'conta' => $conta,
            'categorias' => (new ListaDeCategorias())->opcoesDeGasto(),
        ]);

        return null;
    }

    /**
     * Cancela a conta avulsa, só por POST. A já paga não se cancela.
     */
    public function cancelar(string $id): Response
    {
        $this->request->allowMethod('post');
        try {
            $conta = (new CadastrarContaAvulsa(Date::today()))->cancelar((int)$id);
            $this->Flash->sucesso($conta->get('nome') . ' cancelada.');
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());
        }

        return $this->redirect($this->telaDePagamentos()['lista']);
    }

    /**
     * A confirmação e a gravação do "Já paguei", para a conta fixa e a avulsa.
     *
     * @param callable(): (array<string, mixed>|null) $buscar A conta pendente.
     * @param callable(\Financeiro\Action\PagarConta, array<string, mixed>): \Financeiro\Model\Entity\Lancamento $gravar
     */
    private function confirmarPagamento(callable $buscar, callable $gravar): ?Response
    {
        $hoje = Date::today();
        // Duplo toque no "Já paguei": a primeira já gravou, a segunda volta com o aviso.
        $enviada = $this->request->is('post') ? $this->chave($this->request->getData('chave_envio')) : null;
        if ($enviada !== null && $this->fetchTable('Financeiro.Lancamentos')->exists(['Lancamentos.chave_envio' => $enviada])) {
            $this->Flash->info('Este lançamento já foi gravado.');

            return $this->redirect($this->telaDePagamentos()['lista']);
        }
        $item = $buscar();
        if ($item === null) {
            throw new NotFoundException();
        }
        $chave = Text::uuid();
        $erros = [];
        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $chave = $this->chave($dados['chave_envio'] ?? null) ?? $chave;
            $data = Datas::deTexto($dados['data'] ?? null);
            if ($data === null) {
                $erros['data'] = 'Informe a data do pagamento.';
            }
            if (!is_numeric($dados['conta_id'] ?? null)) {
                $erros['conta_id'] = 'Escolha a conta.';
            }
            // O valor pago, que já vem com o previsto (a conta que varia pode vir diferente).
            $valor = array_key_exists('valor', $dados) ? Dinheiro::deTexto((string)$dados['valor']) : (int)$item['valor'];
            if ($valor === null || $valor <= 0) {
                $erros['valor'] = 'Informe um valor como 1.234,56.';
            }
            if ($erros === []) {
                try {
                    $lancamento = $gravar(new PagarConta(new GravarLancamento($hoje, $this->usuarioId()), $hoje), [
                        'conta_id' => (int)$dados['conta_id'],
                        'data' => $data,
                        'chave_envio' => $chave,
                        'valor_centavos' => $valor,
                    ]);
                    $this->Flash->sucesso(
                        sprintf('%s, %s, pago', $item['nome'], Formatador::formatarMoeda((int)$valor)),
                        ['params' => ['desfazer' => $this->enderecoDoPerfil() . '/lancamentos/' . $lancamento->id . '/desfazer']],
                    );

                    return $this->redirect($this->telaDePagamentos()['lista']);
                } catch (EnvioRepetidoException $repetido) {
                    $this->Flash->info($repetido->getMessage());

                    return $this->redirect($this->telaDePagamentos()['lista']);
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            }
        }

        $this->set($this->dadosDaLista($hoje) + [
            'titulo' => $this->telaDePagamentos()['titulo'],
            'secao' => $this->telaDePagamentos()['secao'],
            'pagando' => [
                'item' => $item,
                'chave' => $chave,
                'erros' => $erros,
                'conta_id' => (string)($this->request->getData('conta_id') ?? $item['conta_id'] ?? ''),
                'data' => (string)($this->request->getData('data') ?? $hoje->format('Y-m-d')),
                'valor' => (string)($this->request->getData('valor') ?? Formatador::formatarCampo((int)$item['valor'])),
            ],
        ]);
        $this->render('index');

        return null;
    }

    /**
     * Recorrentes (HU-34 C6): as contas fixas e as assinaturas, com o custo fixo.
     *
     * @return void
     */
    public function recorrentes(): void
    {
        $hoje = Date::today();
        $this->set([
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'titulo' => $this->telaDePagamentos()['titulo'],
            'secao' => $this->telaDePagamentos()['secao'],
            'recorrentes' => (new ContasAPagarDoMes())->recorrentes($hoje),
        ]);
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

        return $this->redirect($this->telaDePagamentos()['lista']);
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

        $contas = new ContasAPagarDoMes();
        $leitura = $contas->ler($hoje);

        return [
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'hoje' => $hoje,
            'pagamentos' => $leitura,
            'grupos' => $contas->grupos($hoje, $leitura),
            'impostos' => (new LivreNoCaixa())->ler($hoje, $leitura)['impostos'],
            'cartoes' => (new ListaDeCartoes())->ativos(),
            'contas' => $opcoes,
        ];
    }
}
