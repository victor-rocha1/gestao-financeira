<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Utility\Text;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\CadastrarInvestimento;
use Financeiro\Action\CadastrarNaAbertura;
use Financeiro\Action\DefinirLimite;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\ResgateInvestimento;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Form\AberturaForm;
use Financeiro\Form\CompraDaAberturaForm;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Model\Entity\Investimento;
use Financeiro\Model\Entity\Recorrencia;
use Financeiro\Service\CalculadoraDinheiroLivre;
use Financeiro\Service\LimitesDoOrcamento;
use Financeiro\Service\OpcoesDaConta;
use Financeiro\Service\OpcoesDaContaFixa;
use Financeiro\Service\OpcoesDoCartao;
use Financeiro\Service\OpcoesDoInvestimento;
use Financeiro\Service\OrcamentoDoMes;
use Financeiro\Service\PosicaoDeAbertura;
use Financeiro\Service\SaldosDasContas;

/**
 * Abertura do perfil Pessoal (HU-14 e HU-32): a posição de 31/12/2026 em 8 passos. Contas e
 * saldos, dinheiro de outras pessoas, cartões, parcelas em andamento, investimentos, contas fixas,
 * tetos de gasto e o conferir, que trava. Tudo se cadastra dentro do passo. Quem grava são a GravarAbertura e a
 * CadastrarNaAbertura.
 */
class AberturaController extends AppController
{
    private const ABERTURA = '/pessoal/abertura';

    /**
     * Abre no passo onde parou. Travada, no último.
     */
    public function index(): ?Response
    {
        $posicao = (new PosicaoDeAbertura())->ler();

        return $this->passo((string)($posicao['travada'] ? PosicaoDeAbertura::PASSOS : min(PosicaoDeAbertura::PASSOS, max(1, $posicao['passo']))));
    }

    /**
     * GET mostra o passo; POST grava. Cada botão do passo manda o que fazer depois:
     * - "Salvar e continuar" vai para o próximo e "Continuar depois", para o Início;
     * - "Adicionar" (e o Enter) guarda e fica; "Corrigir" abre o item no formulário; "Tirar" o apaga.
     * O que estiver preenchido no bloco de adicionar entra junto em qualquer um deles.
     */
    public function passo(string $passo): ?Response
    {
        $numero = (int)$passo;
        if (!$this->request->is('post')) {
            return $this->mostrar($numero, [], [], $this->corrigir($numero));
        }
        $dados = (array)$this->request->getData();
        if ($numero === PosicaoDeAbertura::PASSOS) {
            return $this->travar();
        }
        if ($numero === 7) {
            return $this->tetos($dados);
        }
        $tirar = is_numeric($dados['tirar'] ?? null) ? (int)$dados['tirar'] : null;
        if ($tirar !== null) {
            // O valor digitado no item que sai não importa mais.
            foreach (['saldos', 'terceiros', 'cartoes', 'investimentos'] as $grupo) {
                if (is_array($dados[$grupo] ?? null)) {
                    unset($dados[$grupo][$tirar]);
                }
            }
        }
        $lidos = match ($numero) {
            1 => AberturaForm::saldos($dados['saldos'] ?? null),
            2 => AberturaForm::terceiros($dados['terceiros'] ?? null),
            3 => AberturaForm::cartoes($dados['cartoes'] ?? null),
            5 => AberturaForm::investimentos($dados['investimentos'] ?? null),
            default => ['valores' => [], 'erros' => []],
        };
        $novo = AberturaForm::novo($dados);
        $erros = $lidos['erros'] + $novo['erros'];
        $item = null;
        if ($erros === []) {
            $cadastrar = ($dados['adicionar'] ?? null) === '1' || AberturaForm::temNovo($dados);
            $corrigindo = is_numeric($dados['corrigindo'] ?? null);
            // O cartão novo ainda precisa da fatura: não passa do passo 3 sem ela.
            $fica = array_intersect_key($dados, ['adicionar' => 1, 'corrigir' => 1, 'tirar' => 1]) !== []
                || ($numero === 3 && $cadastrar && !$corrigindo);
            try {
                $item = $this->cadastro()->salvar($numero, $dados, $lidos['valores'], $novo['valor'], $cadastrar, !$fica);
                if ($item === null || !$item->hasErrors()) {
                    return $this->depoisDeSalvar($numero, $dados, $item, $fica, $tirar);
                }
                $quantos = max(1, count(array_filter($item->getErrors(), fn(string $campo): bool => array_key_exists($campo, $dados), ARRAY_FILTER_USE_KEY)));
            } catch (LancamentoRecusadoException $recusado) {
                $this->Flash->erro($recusado->getMessage());

                return $this->mostrar($numero, [], $dados, $this->corrigir($numero));
            }
        } else {
            $quantos = count($erros);
        }
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));

        return $this->mostrar($numero, $erros, $dados, $this->corrigir($numero), $item);
    }

    /**
     * Para onde vai o passo guardado, com o aviso do que mudou.
     *
     * @param array<string, mixed> $dados
     */
    private function depoisDeSalvar(int $numero, array $dados, ?EntityInterface $item, bool $fica, ?int $tirar): ?Response
    {
        $endereco = self::ABERTURA . '/' . $numero;
        if ($item !== null) {
            $nome = (string)($numero === 3 || $numero === 5 ? $item->get('conta')?->get('nome') : $item->get('nome'));
            $this->Flash->sucesso(match (true) {
                is_numeric($dados['corrigindo'] ?? null) => "Corrigido: $nome.",
                $numero === 3 => "Adicionado: $nome. Agora informe quanto ele devia.",
                default => "Adicionado: $nome.",
            });
        }
        if ($tirar !== null) {
            try {
                $this->Flash->sucesso('Tirado da Abertura: ' . $this->cadastro()->tirar($numero, $tirar) . '.');
            } catch (LancamentoRecusadoException $recusado) {
                $this->Flash->erro($recusado->getMessage());
            }

            return $this->redirect($endereco);
        }
        if (is_numeric($dados['corrigir'] ?? null)) {
            return $this->redirect($endereco . '?corrigir=' . (int)$dados['corrigir'] . '#adicionar');
        }
        if (!empty($dados['depois'])) {
            $this->Flash->sucesso('Abertura guardada. Continue quando quiser.');

            return $this->redirect('/pessoal');
        }
        if ($fica) {
            if ($item === null) {
                $this->Flash->sucesso('Guardado.');
            }

            return $this->redirect($endereco);
        }

        return $this->redirect(self::ABERTURA . '/' . ($numero + 1));
    }

    /**
     * O passo 7: os tetos de gasto, os mesmos do Orçamento. Com erro, volta o que foi digitado.
     *
     * @param array<string, mixed> $dados
     */
    private function tetos(array $dados): ?Response
    {
        $digitados = [];
        foreach (['tetos', 'faturas', 'investimentos'] as $campo) {
            $digitados[$campo] = is_array($dados[$campo] ?? null) ? $dados[$campo] : [];
        }
        $fica = isset($dados['adicionar']);
        try {
            $erros = $this->cadastro()->tetos($digitados['tetos'], $digitados['faturas'], $digitados['investimentos'], !$fica);
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());

            return $this->mostrar(7, [], [], new CompraDaAberturaForm());
        }
        $quantos = array_sum(array_map(count(...), $erros));
        if ($quantos === 0) {
            return $this->depoisDeSalvar(7, $dados, null, $fica, null);
        }
        $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));
        $this->set('tetos', (new OrcamentoDoMes(Date::today()))->camposDosTetos($digitados, $erros));

        return $this->mostrar(7, [], [], new CompraDaAberturaForm());
    }

    /**
     * O passo 8: começa a usar e trava os saldos.
     */
    private function travar(): ?Response
    {
        try {
            $this->abertura()->travar();
        } catch (LancamentoRecusadoException $recusado) {
            $this->Flash->erro($recusado->getMessage());

            return $this->mostrar(PosicaoDeAbertura::PASSOS, [], [], new CompraDaAberturaForm());
        }
        $this->Flash->sucesso('Abertura concluída. Os saldos de 31/12/2026 estão travados.');

        return $this->redirect('/pessoal');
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
        $this->Flash->sucesso('Abertura reaberta. Ao terminar, comece de novo no passo 8.');

        return $this->redirect(self::ABERTURA . '/1');
    }

    private function abertura(): GravarAbertura
    {
        return new GravarAbertura(new GravarLancamento(Date::today(), $this->usuarioId()));
    }

    private function cadastro(): CadastrarNaAbertura
    {
        return new CadastrarNaAbertura(new GravarLancamento(Date::today(), $this->usuarioId()), Date::today());
    }

    /**
     * O bloco de adicionar do passo: o item (novo, com erro ou o de `?corrigir=id`) e as escolhas
     * dos campos dele. Os elementos dos campos são os mesmos das telas de cada cadastro.
     *
     * @return array{item: \Cake\Datasource\EntityInterface, corrigindo: int|null, campos: array<string, mixed>}|null
     */
    private function blocoDeAdicionar(int $numero, ?EntityInterface $item): ?array
    {
        if (!in_array($numero, CadastrarNaAbertura::PASSOS, true)) {
            return null;
        }
        $id = $this->request->getData('corrigindo') ?? $this->request->getQuery('corrigir');
        $corrigir = is_numeric($id) ? $this->cadastro()->buscar($numero, (int)$id) : null;
        $comErro = $item !== null && $item->hasErrors() ? $item : null;
        $tabela = [1 => 'Contas', 2 => 'Contas', 3 => 'Cartoes', 5 => 'Investimentos', 6 => 'Recorrencias'][$numero];
        $item = $comErro ?? $corrigir ?? $this->fetchTable("Financeiro.$tabela")->newEmptyEntity();
        if ($comErro === null && $corrigir !== null && in_array($numero, [3, 5], true)) {
            $item->patch(['nome' => $item->get('conta')?->nome, 'banco' => $item->get('conta')?->banco]);
        }
        if ($item instanceof Cartao) {
            if ($comErro === null && $corrigir !== null) {
                $item->patch(['limite' => Formatador::formatarCampo($item->limite_centavos)]);
            }
            $campos = ['cartao' => $item] + (new OpcoesDoCartao())->ler();
        } elseif ($item instanceof Investimento) {
            if ($comErro === null && $corrigir === null) {
                $item->patch(['resgate' => ResgateInvestimento::NoDia->value]);
            }
            $campos = ['investimento' => $item, 'parteTravada' => $corrigir !== null && $this->temRegistros($item)]
                + (new OpcoesDoInvestimento())->ler($item);
        } elseif ($item instanceof Recorrencia) {
            $pedido = $corrigir?->get('tipo') ?? $this->request->getData('tipo') ?? $this->request->getQuery('tipo');
            $tipo = TipoRecorrencia::tryFrom(is_string($pedido) ? $pedido : '') ?? TipoRecorrencia::ContaFixa;
            if ($comErro === null && $corrigir === null) {
                $item->patch(['tipo' => $tipo->value, 'inicia_em' => DefinirLimite::primeiroMes(Date::today())]);
            }
            $campos = ['recorrencia' => $item, 'escolhido' => $tipo] + (new OpcoesDaContaFixa())->ler($item);
        } else {
            /** @var \Financeiro\Model\Entity\Conta $item */
            if ($numero === 2) {
                $item->set('tipo', TipoConta::Pessoa->value);
            }
            $campos = ['conta' => $item] + (new OpcoesDaConta())->ler($item, $numero === 1 ? TipoConta::comSaldo() : []);
        }

        return ['item' => $item, 'corrigindo' => $corrigir === null ? null : (int)$id, 'campos' => $campos];
    }

    private function temRegistros(Investimento $investimento): bool
    {
        return (new CadastrarInvestimento(new GravarLancamento(Date::today(), $this->usuarioId()), Date::today()))->temRegistros($investimento);
    }

    /**
     * @param array<string, string> $erros
     * @param array<string, mixed> $textos
     * @param \Cake\Datasource\EntityInterface|null $item O item recusado, com os erros nos campos.
     */
    private function mostrar(int $numero, array $erros, array $textos, CompraDaAberturaForm $compra, ?EntityInterface $item = null): ?Response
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

        if ($numero === 7 && !$posicao['travada'] && !$this->viewBuilder()->hasVar('tetos')) {
            $this->set('tetos', (new OrcamentoDoMes(Date::today()))->camposDosTetos());
        }
        $quantosTetos = count((new LimitesDoOrcamento())->doMes(DefinirLimite::primeiroMes(Date::today())))
            + count(array_filter($cartoes, fn($cartao): bool => $cartao->meta_fatura_centavos !== null));

        $this->set([
            'quantosTetos' => $quantosTetos,
            'titulo' => 'Abertura de janeiro de 2027',
            'subtitulo' => 'Posição em 31 de dezembro de 2026',
            'secao' => 'abertura',
            'passo' => $numero,
            'posicao' => $posicao,
            'paraGastar' => $numero === PosicaoDeAbertura::PASSOS && !$posicao['travada'] ? $this->paraGastar() : null,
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
            'adicionar' => $posicao['travada'] ? null : $this->blocoDeAdicionar($numero, $item),
            'pedidoDoTipo' => $this->request->getQuery('tipo') !== null,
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
     * O que o Início vai mostrar como disponível, antes de travar: o seu dinheiro em cada conta e
     * o que já sai dele.
     *
     * @return array{contas: list<array{nome: string, valor: int}>, faturas: int, outros: int, livre: int}
     */
    private function paraGastar(): array
    {
        $hoje = Date::today();
        $saldos = (new SaldosDasContas())->resumo();
        $livre = (new CalculadoraDinheiroLivre())->ler($hoje, null, $saldos);
        $contas = [];
        foreach ($saldos['contas'] as $item) {
            $valor = $item['saldo'] - $item['daPessoa'];
            if ($valor !== 0) {
                $contas[] = ['nome' => (string)$item['conta']->nome, 'valor' => $valor];
            }
        }

        return [
            'contas' => $contas,
            'faturas' => array_sum(array_column($livre['faturas'], 'total')),
            'outros' => $livre['pendentes'] + $livre['guardar'] + $livre['reservas']['total'],
            'livre' => $livre['livre'],
        ];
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
