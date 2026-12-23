<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Enum\TipoLancamento;
use Financeiro\Model\Entity\Cartao;
use Financeiro\Model\Entity\Lancamento;
use Financeiro\Service\FaturasDoCartao;

/**
 * Editar e excluir uma compra no cartão (HU-20).
 *
 * Só as parcelas em faturas abertas mudam; as de faturas fechadas ou pagas ficam travadas
 * (Arquitetura, Cartões). Categoria e descrição mudam em todas. O valor total novo, menos o que
 * já está nas travadas, se divide pelas parcelas que faltam. Cada parcela fica na fatura em que
 * foi gravada, mesmo que o ciclo do cartão tenha mudado depois; as novas seguem uma por mês
 * depois da última. Cartão e data da compra não mudam aqui.
 *
 * Mover (HU-36) leva para outra fatura aberta as parcelas de faturas sem pagamento, contando a
 * última que fechou: é depois de fechar que se vê que o banco atrasou a compra.
 *
 * Excluir sem parcela travada exclui a compra (volta com Restaurar); com travadas, tira só as
 * outras, como uma edição (volta com Desfazer). Tudo passa pela GravarLancamento, que guarda o
 * histórico para o Desfazer.
 */
final class EditarCompraNoCartao
{
    use LocatorAwareTrait;

    public const TUDO_TRAVADO = 'Todas as parcelas estão em faturas fechadas: só a categoria e a descrição mudam.';

    public const OUTRA_FATURA = 'Escolha uma fatura aberta, diferente da de agora.';

    public function __construct(private readonly GravarLancamento $gravar, private readonly Date $hoje)
    {
    }

    /**
     * @param array{valor_centavos: int, parcelas: int, categoria_id: int, descricao: string|null} $dados
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function editar(int $id, int $versao, array $dados): Lancamento
    {
        $compra = $this->compra($id);
        // A compra de antes de 2027 tem só as parcelas que faltam: quem a corrige é a Abertura.
        if ($compra['lancamento']->data->lessThan(new Date(GravarLancamento::INICIO))) {
            throw new LancamentoRecusadoException('Esta compra veio da Abertura: corrija no passo 4 da Abertura.');
        }
        $total = count($compra['parcelas']);
        $travadas = $compra['travadas'];
        $parcelas = $dados['parcelas'];
        $valor = $dados['valor_centavos'];
        if ($travadas === $total) {
            if ($parcelas !== $compra['lancamento']->parcelas || $valor !== $compra['lancamento']->valor_total_centavos) {
                throw new LancamentoRecusadoException(self::TUDO_TRAVADO);
            }
            $parcelas = $total;
        } elseif ($parcelas <= $travadas) {
            throw new LancamentoRecusadoException(sprintf('Escolha pelo menos %d parcelas: %d já estão em faturas fechadas.', $travadas + 1, $travadas));
        }
        if ($parcelas > LancarCompraNoCartao::MAXIMO_DE_PARCELAS) {
            throw new LancamentoRecusadoException('Escolha de 1 a ' . LancarCompraNoCartao::MAXIMO_DE_PARCELAS . ' parcelas.');
        }
        $resto = $valor - $compra['valor_travado'];
        if ($travadas < $total && $resto < $parcelas - $travadas) {
            throw new LancamentoRecusadoException($travadas === 0
                ? 'Cada parcela precisa de pelo menos um centavo.'
                : sprintf('O valor total precisa passar de %s, que já estão em faturas fechadas.', Formatador::formatarMoeda($compra['valor_travado'])));
        }

        // A parte de outra pessoa (HU-36) fica como está, e precisa caber no valor novo.
        $dela = self::parteDela($compra['lancamento']);
        if ($dela !== null && $dela['valor'] >= $valor) {
            throw new LancamentoRecusadoException(sprintf('O valor precisa passar de %s, a parte da outra pessoa.', Formatador::formatarMoeda($dela['valor'])));
        }

        return $this->gravar($id, $versao, $compra, $dados['categoria_id'], $dados['descricao'], $valor, $parcelas);
    }

    /**
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function excluir(int $id, int $versao): Lancamento
    {
        $compra = $this->compra($id);
        $travadas = $compra['travadas'];
        if ($travadas === 0) {
            return $this->gravar->excluir($id, $versao);
        }
        if ($travadas === count($compra['parcelas'])) {
            throw new LancamentoRecusadoException(self::TUDO_TRAVADO);
        }
        $lancamento = $compra['lancamento'];

        return $this->gravar($id, $versao, $compra, $compra['categoria_id'], $lancamento->descricao, $compra['valor_travado'], $travadas);
    }

    /**
     * Para qual fatura a compra pode ir (HU-36): a aberta (ou a seguinte, se a aberta já tem
     * pagamento) e as duas depois dela, menos a que já recebe a primeira parcela que se move.
     * Nenhuma parcela se move: nenhuma.
     *
     * @return list<\Cake\I18n\Date>
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    public function destinos(int $id): array
    {
        $compra = $this->compra($id);
        $soltas = $this->soltas($compra);
        if ($soltas === []) {
            return [];
        }
        $faturas = new FaturasDoCartao();
        $inicio = $faturas->faturaAberta($compra['cartao'], $this->hoje);
        if ($faturas->fatura($compra['cartao'], $inicio, $this->hoje)['pago'] > 0) {
            $inicio = $inicio->addMonths(1);
        }
        $destinos = [];
        for ($mais = 0; $mais <= 2; $mais++) {
            $mes = $inicio->addMonths($mais);
            if (!$mes->equals($soltas[0]['mes'])) {
                $destinos[] = $mes;
            }
        }

        return $destinos;
    }

    /**
     * Move a compra para outra fatura (HU-36: o banco atrasou o lançamento). As parcelas que se
     * movem vão juntas, cada uma o mesmo tanto de meses, e continuam uma por mês. A categoria
     * fica no mês de antes: o gasto é de quando foi feito.
     *
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     * @throws \Financeiro\Action\Exception\LancamentoDesatualizadoException
     */
    public function mover(int $id, int $versao, Date $mes): Lancamento
    {
        $compra = $this->compra($id);
        $mes = $mes->firstOfMonth();
        if (array_filter($this->destinos($id), fn(Date $destino): bool => $destino->equals($mes)) === []) {
            throw new LancamentoRecusadoException(self::OUTRA_FATURA);
        }
        $soltas = $this->soltas($compra);
        $meses = (int)$soltas[0]['mes']->diffInMonths($mes, false);
        $novoMes = [];
        foreach ($soltas as $parcela) {
            $novoMes[$parcela['numero']] = $parcela['mes']->addMonths($meses);
        }
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $compra['lancamento'];
        $faturas = $this->fetchTable('Financeiro.Faturas');

        /** @var \Financeiro\Model\Entity\Lancamento */
        return $faturas->getConnection()->transactional(function () use ($id, $versao, $compra, $lancamento, $novoMes, $faturas): Lancamento {
            $linhas = [];
            foreach ($lancamento->linhas as $linha) {
                $fatura = $linha->fatura_id;
                if ($fatura !== null && isset($novoMes[$linha->parcela ?? 1])) {
                    $fatura = $faturas->garantir($compra['cartao'], $novoMes[$linha->parcela ?? 1])->id;
                }
                $linhas[] = [
                    'conta_id' => $linha->conta_id,
                    'categoria_id' => $linha->categoria_id,
                    'valor_centavos' => $linha->valor_centavos,
                    'competencia' => $linha->competencia,
                    'fatura_id' => $fatura,
                    'parcela' => $linha->parcela,
                    'guardado_em_conta_id' => $linha->guardado_em_conta_id,
                ];
            }

            return $this->gravar->editar($id, $versao, [
                'tipo' => TipoLancamento::CompraCartao->value,
                'data' => $lancamento->data,
                'descricao' => $lancamento->descricao,
                'valor_total_centavos' => $lancamento->valor_total_centavos,
                'parcelas' => $lancamento->parcelas,
                'linhas' => $linhas,
            ]);
        });
    }

    /**
     * As parcelas que se movem: as que não estão travadas e, antes delas, a da última fatura que
     * fechou, se nada foi pago nela. A aberta com pagamento segura as de antes.
     *
     * @param array<string, mixed> $compra self::compra()
     * @return list<array{numero: int, mes: \Cake\I18n\Date, valor: int, travada: bool}>
     */
    private function soltas(array $compra): array
    {
        $faturas = new FaturasDoCartao();
        $fechou = $faturas->faturaAberta($compra['cartao'], $this->hoje)->subMonths(1);
        $soltas = [];
        foreach (array_reverse($compra['parcelas']) as $parcela) {
            if ($parcela['travada'] && !($parcela['mes']->equals($fechou) && $faturas->fatura($compra['cartao'], $fechou, $this->hoje)['pago'] === 0)) {
                break;
            }
            array_unshift($soltas, $parcela);
        }

        return $soltas;
    }

    /**
     * @return array{lancamento: \Financeiro\Model\Entity\Lancamento, cartao: \Financeiro\Model\Entity\Cartao, categoria_id: int, parcelas: list<array{numero: int, mes: \Cake\I18n\Date, valor: int, travada: bool}>, travadas: int, valor_travado: int}
     * @throws \Financeiro\Action\Exception\LancamentoRecusadoException
     */
    private function compra(int $id): array
    {
        $compra = (new FaturasDoCartao())->parcelasDaCompra($id, $this->hoje);
        if ($compra === null) {
            throw new LancamentoRecusadoException('Compra no cartão não encontrada.');
        }

        return $compra;
    }

    /**
     * Grava a compra com as travadas como estavam (só a categoria nova) e as outras refeitas.
     *
     * @param array<string, mixed> $compra
     */
    private function gravar(int $id, int $versao, array $compra, int $categoriaId, ?string $descricao, int $valor, int $parcelas): Lancamento
    {
        /** @var \Financeiro\Model\Entity\Lancamento $lancamento */
        $lancamento = $compra['lancamento'];
        /** @var \Financeiro\Model\Entity\Cartao $cartao */
        $cartao = $compra['cartao'];
        $travadas = $compra['travadas'];
        // A parte da outra pessoa (HU-36): na edição fica igual; quando sobram só as parcelas
        // de faturas fechadas (excluir), diminui na mesma proporção da compra.
        $dela = self::parteDela($lancamento);
        if ($dela !== null && $valor < $lancamento->valor_total_centavos && $valor === $compra['valor_travado'] && $parcelas === $travadas) {
            $dela['valor'] = intdiv($dela['valor'] * $valor, $lancamento->valor_total_centavos);
        }
        // Parcelada com parcela travada continua numerada ("Parcela 1 de 1"), mesmo que reste uma.
        $parcelado = $parcelas > 1 || ($travadas > 0 && $lancamento->parcelas > 1);
        $valores = array_column(array_slice($compra['parcelas'], 0, $travadas), 'valor');
        if ($parcelas > $travadas) {
            $valores = [...$valores, ...Dinheiro::dividir($valor - $compra['valor_travado'], $parcelas - $travadas)];
        }
        // Cada parcela fica na fatura gravada; as que passarem do que existia seguem uma por mês.
        $meses = array_column($compra['parcelas'], 'mes');
        $ultima = end($meses);
        for ($indice = 1; count($meses) < $parcelas; $indice++) {
            $meses[] = $ultima->addMonths($indice);
        }
        $meses = array_slice($meses, 0, $parcelas);

        /** @var \Financeiro\Model\Entity\Lancamento */
        return $this->fetchTable('Financeiro.Faturas')->getConnection()->transactional(
            fn(): Lancamento => $this->gravar->editar($id, $versao, [
                'tipo' => TipoLancamento::CompraCartao->value,
                'data' => $lancamento->data,
                'descricao' => $descricao,
                'valor_total_centavos' => $valor,
                'parcelas' => $parcelas,
                'linhas' => $this->linhas($cartao, $lancamento->data, $categoriaId, $valores, $meses, $parcelado, $dela),
            ]),
        );
    }

    /**
     * As linhas da categoria (uma por parcela, sem a parte da outra pessoa), as do cartão (cada
     * uma na sua fatura) e, se houver, a da pessoa, com o que ela deve.
     *
     * @param list<int> $valores
     * @param list<\Cake\I18n\Date> $meses
     * @param array{conta_id: int, valor: int}|null $dela
     * @return list<array<string, mixed>>
     */
    private function linhas(Cartao $cartao, Date $data, int $categoriaId, array $valores, array $meses, bool $parcelado, ?array $dela): array
    {
        $faturas = $this->fetchTable('Financeiro.Faturas');
        $linhas = LancarCompraNoCartao::linhasDaCategoria($categoriaId, $data, $valores, $dela['valor'] ?? 0, $parcelado);
        foreach ($valores as $indice => $valor) {
            $linhas[] = [
                'conta_id' => $cartao->conta_id,
                'valor_centavos' => -$valor,
                'fatura_id' => $faturas->garantir($cartao, $meses[$indice])->id,
                'parcela' => $parcelado ? $indice + 1 : null,
            ];
        }
        if ($dela !== null && $dela['valor'] > 0) {
            $linhas[] = ['conta_id' => $dela['conta_id'], 'valor_centavos' => $dela['valor']];
        }

        return $linhas;
    }

    /**
     * A parte de outra pessoa numa compra dividida (HU-36): a linha de conta fora do cartão.
     *
     * @return array{conta_id: int, valor: int}|null
     */
    public static function parteDela(Lancamento $lancamento): ?array
    {
        foreach ($lancamento->linhas as $linha) {
            if ($linha->conta_id !== null && $linha->fatura_id === null && $linha->guardado_em_conta_id === null) {
                return ['conta_id' => $linha->conta_id, 'valor' => $linha->valor_centavos];
            }
        }

        return null;
    }
}
