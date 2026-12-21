<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Model\Entity\Orcamento;

/**
 * Define quanto dá para gastar por mês numa categoria principal de gasto (HU-27), a partir do
 * mês escolhido. Valor vazio: sem limite dali em diante. No mês que já tem um limite marcado,
 * troca o valor. Com erro, o limite volta com os erros nos campos e nada é gravado.
 */
final class DefinirLimite
{
    use LocatorAwareTrait;

    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * O primeiro mês que aceita limite: o de hoje ou, antes de o sistema começar, o primeiro dele.
     */
    public static function primeiroMes(Date $hoje): Date
    {
        $inicio = new Date(GravarLancamento::INICIO);

        return ($hoje->lessThan($inicio) ? $inicio : $hoje)->firstOfMonth();
    }

    /**
     * Os 12 meses para escolher, a partir do primeiro que aceita limite.
     *
     * @return array<string, string> "2027-05" => "Maio de 2027".
     */
    public static function meses(Date $hoje): array
    {
        $meses = [];
        for ($i = 0; $i < 12; $i++) {
            $mes = self::primeiroMes($hoje)->addMonths($i);
            $meses[$mes->format('Y-m')] = Formatador::formatarMes($mes->year, $mes->month);
        }

        return $meses;
    }

    /**
     * @param array<string, mixed> $dados `valor` (texto em reais) e `a_partir_de` (AAAA-MM).
     * @throws \Cake\Datasource\Exception\RecordNotFoundException Categoria que não aceita limite:
     *   subcategoria, entrada, arquivada ou de outro perfil.
     */
    public function definir(int $categoriaId, array $dados): Orcamento
    {
        /** @var \Financeiro\Model\Table\CategoriasTable $categorias */
        $categorias = $this->fetchTable('Financeiro.Categorias');
        if (!$categorias->aceitaSubcategoria($categoriaId)) {
            throw new RecordNotFoundException('Categoria não encontrada.');
        }
        /** @var \Financeiro\Model\Table\OrcamentosTable $orcamentos */
        $orcamentos = $this->fetchTable('Financeiro.Orcamentos');
        $valor = is_string($dados['valor'] ?? '') ? trim($dados['valor'] ?? '') : '-';
        $mes = is_string($dados['a_partir_de'] ?? null) ? $dados['a_partir_de'] : '';
        $limite = $valor === '' ? null : Dinheiro::deTexto($valor);

        $erros = [];
        if ($valor !== '' && ($limite === null || $limite === 0)) {
            $erros['valor'] = ['Informe um valor maior que zero ou deixe vazio para ficar sem limite.'];
        }
        if (!isset(self::meses($this->hoje)[$mes])) {
            $erros['a_partir_de'] = ['Escolha um mês da lista.'];
        }
        if ($erros !== []) {
            return $orcamentos->newEmptyEntity()->setErrors($erros);
        }

        return $orcamentos->getConnection()->transactional(function () use ($orcamentos, $categoriaId, $mes, $limite): Orcamento {
            $registro = ['categoria_id' => $categoriaId, 'a_partir_de' => new Date("$mes-01")];
            /** @var \Financeiro\Model\Entity\Orcamento $orcamento */
            $orcamento = $orcamentos->find()->where($registro)->first() ?? $orcamentos->newEntity($registro);
            $orcamento->set('limite_centavos', $limite);

            return $orcamentos->saveOrFail($orcamento);
        });
    }
}
