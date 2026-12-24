<?php
declare(strict_types=1);

namespace Financeiro\Action;

use App\Apoio\Dinheiro;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Model\Entity\Recorrencia;
use Financeiro\Model\Table\RecorrenciasTable;

/**
 * O cadastro do checklist do mês (HU-31): criar, editar e arquivar uma conta fixa, fatura,
 * aplicação ou assinatura. O valor chega como texto ("99,90"). Cada tipo grava só os campos
 * dele; a fatura pega o dia do vencimento do cartão e não tem valor previsto (vem da fatura).
 * Arquivar põe o fim no mês de hoje: o item continua neste mês e some dos próximos.
 * A conta fixa e a assinatura têm ainda "valor varia", a repetição (mensal ou anual) e o
 * primeiro e o último mês (HU-34 C1), que chegam como `valor_varia`, `repeticao`, `primeiro_mes`
 * e `ultimo_mes` (AAAA-MM). Na edição, o campo que não vier fica como está.
 */
final class CadastrarRecorrencia
{
    use LocatorAwareTrait;

    /**
     * Valor do campo `repeticao` para a conta que vence uma vez por ano.
     */
    public const ANUAL = 'anual';

    /**
     * @param \Cake\I18n\Date $hoje
     */
    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * @param array<string, mixed> $dados tipo, nome, valor, dia_vencimento, categoria_id, conta_id, investimento_id
     * @return \Financeiro\Model\Entity\Recorrencia Com os erros, se não gravou.
     */
    public function criar(array $dados): Recorrencia
    {
        $tipo = TipoRecorrencia::tryFrom((string)($dados['tipo'] ?? ''));
        [$periodo, $erros] = $this->periodo($tipo, $dados);
        $campos = $this->preparar($tipo, $dados) + $periodo + [
            'tipo' => $tipo?->value ?? '',
            'inicia_em' => DefinirLimite::primeiroMes($this->hoje),
            'intervalo_meses' => 1,
        ];
        /** @var \Financeiro\Model\Entity\Recorrencia $recorrencia */
        $recorrencia = $this->recorrencias()->newEntity($campos);

        return $this->gravar($this->conferirPeriodo($recorrencia, $erros, $dados), $dados);
    }

    /**
     * O tipo não muda depois de criado.
     *
     * @param int $id
     * @param array<string, mixed> $dados
     * @return \Financeiro\Model\Entity\Recorrencia
     * @throws \Cake\Datasource\Exception\RecordNotFoundException De outro perfil ou inexistente.
     */
    public function editar(int $id, array $dados): Recorrencia
    {
        $recorrencia = $this->buscar($id);
        $tipo = TipoRecorrencia::from((string)$recorrencia->get('tipo'));
        [$periodo, $erros] = $this->periodo($tipo, $dados);
        /** @var \Financeiro\Model\Entity\Recorrencia $recorrencia */
        $recorrencia = $this->recorrencias()->patchEntity($recorrencia, $this->preparar($tipo, $dados) + $periodo + ['tipo' => $tipo->value]);

        return $this->gravar($this->conferirPeriodo($recorrencia, $erros, $dados), $dados);
    }

    /**
     * Só quanto guardar por mês num investimento, pelo Definir tetos do Orçamento.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException De outro tipo ou de outro perfil.
     */
    public function definirQuantoGuardar(int $id, mixed $valor): Recorrencia
    {
        $recorrencia = $this->buscar($id);
        if ($recorrencia->get('tipo') !== TipoRecorrencia::Aplicacao->value) {
            throw new RecordNotFoundException('Aplicação não encontrada.');
        }
        $centavos = is_string($valor) ? Dinheiro::deTexto($valor) : null;
        if ($centavos === null || $centavos <= 0) {
            return $recorrencia->setError('valor', ['Informe um valor maior que zero. Para parar de guardar, encerre em Contas fixas.']);
        }
        $recorrencia->set('valor_centavos', $centavos);
        // O investimento não muda, então as regras dele não se conferem.
        $this->recorrencias()->saveOrFail($recorrencia, ['checkRules' => false]);

        return $recorrencia;
    }

    /**
     * Termina no mês de hoje. A já arquivada antes fica como está. As regras de conta, categoria
     * e investimento ativos não valem aqui: arquivar o que aponta para algo já arquivado é o
     * caminho certo, não um erro.
     *
     * @param int $id
     * @return \Financeiro\Model\Entity\Recorrencia
     */
    public function arquivar(int $id): Recorrencia
    {
        $recorrencia = $this->buscar($id);
        $mes = DefinirLimite::primeiroMes($this->hoje);
        $termina = $recorrencia->get('termina_em');
        if ($termina !== null && !$mes->lessThan($termina)) {
            return $recorrencia;
        }
        $recorrencia->set('termina_em', $mes);
        $this->recorrencias()->getConnection()->transactional(
            fn(): bool => (bool)$this->recorrencias()->saveOrFail($recorrencia, ['checkRules' => false]),
        );

        return $recorrencia;
    }

    /**
     * @param int $id
     * @return \Financeiro\Model\Entity\Recorrencia
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function buscar(int $id): Recorrencia
    {
        /** @var \Financeiro\Model\Entity\Recorrencia */
        return $this->recorrencias()->find()
            ->contain(['Categorias', 'Contas', 'Investimentos.Contas'])
            ->where(['Recorrencias.id' => $id])
            ->firstOrFail();
    }

    /**
     * Os campos que o tipo usa; os outros ficam vazios.
     *
     * @param \Financeiro\Enum\TipoRecorrencia|null $tipo
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function preparar(?TipoRecorrencia $tipo, array $dados): array
    {
        $numero = fn(string $campo): ?int => isset($dados[$campo]) && is_numeric($dados[$campo]) ? (int)$dados[$campo] : null;
        $campos = [
            'nome' => is_string($dados['nome'] ?? null) ? $dados['nome'] : '',
            'valor_centavos' => is_string($dados['valor'] ?? null) ? Dinheiro::deTexto($dados['valor']) : null,
            'dia_vencimento' => is_scalar($dados['dia_vencimento'] ?? null) ? trim((string)$dados['dia_vencimento']) : '',
            'categoria_id' => $numero('categoria_id'),
            'conta_id' => $numero('conta_id'),
            'investimento_id' => null,
        ];
        if ($tipo === TipoRecorrencia::Fatura) {
            $cartao = $campos['conta_id'] === null ? null : $this->fetchTable('Financeiro.Cartoes')->find()
                ->where(['Cartoes.conta_id' => $campos['conta_id']])
                ->first();
            // Sem cartão, a regra da conta recusa; o dia fica só para não somar outro erro.
            $campos = ['valor_centavos' => 0, 'dia_vencimento' => (string)($cartao?->get('dia_vencimento') ?? 1), 'categoria_id' => null] + $campos;
        } elseif ($tipo === TipoRecorrencia::Aplicacao) {
            $campos = ['categoria_id' => null, 'conta_id' => null, 'investimento_id' => $numero('investimento_id')] + $campos;
        }

        return $campos;
    }

    /**
     * "Valor varia", a repetição e o primeiro e o último mês da conta fixa e da assinatura. Só
     * os que vieram; o mês fora do formato AAAA-MM vira erro do campo.
     *
     * @param \Financeiro\Enum\TipoRecorrencia|null $tipo
     * @param array<string, mixed> $dados
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function periodo(?TipoRecorrencia $tipo, array $dados): array
    {
        if (!in_array($tipo, [TipoRecorrencia::ContaFixa, TipoRecorrencia::Assinatura], true)) {
            return [[], []];
        }
        $campos = [];
        $erros = [];
        if (array_key_exists('valor_varia', $dados)) {
            $campos['valor_varia'] = in_array($dados['valor_varia'], ['1', 1, true, 'on'], true);
        }
        if (array_key_exists('repeticao', $dados)) {
            $campos['intervalo_meses'] = $dados['repeticao'] === self::ANUAL ? 12 : 1;
        }
        $mes = function (string $campo, bool $vazioPode) use ($dados, &$campos, &$erros): void {
            if (!array_key_exists($campo, $dados)) {
                return;
            }
            $texto = is_string($dados[$campo]) ? trim($dados[$campo]) : '';
            $coluna = $campo === 'primeiro_mes' ? 'inicia_em' : 'termina_em';
            if ($texto === '' && $vazioPode) {
                $campos[$coluna] = null;
            } elseif (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $texto) === 1) {
                $campos[$coluna] = new Date($texto . '-01');
            } elseif ($texto !== '') {
                $erros[$campo] = 'Informe o mês como 2027-05.';
            }
        };
        $mes('primeiro_mes', false);
        $mes('ultimo_mes', true);

        return [$campos, $erros];
    }

    /**
     * Põe os erros do período na entidade e recusa o último mês antes do primeiro.
     *
     * @param \Financeiro\Model\Entity\Recorrencia $recorrencia
     * @param array<string, string> $erros
     * @param array<string, mixed> $dados
     * @return \Financeiro\Model\Entity\Recorrencia
     */
    private function conferirPeriodo(Recorrencia $recorrencia, array $erros, array $dados): Recorrencia
    {
        $inicio = $recorrencia->get('inicia_em');
        $fim = $recorrencia->get('termina_em');
        if (!isset($erros['ultimo_mes']) && $inicio !== null && $fim !== null && $fim->lessThan($inicio) && array_key_exists('ultimo_mes', $dados)) {
            $erros['ultimo_mes'] = 'O último mês vem depois do primeiro.';
        }
        foreach ($erros as $campo => $mensagem) {
            $recorrencia->setError($campo, [$mensagem]);
            $recorrencia->setInvalidField($campo, $dados[$campo] ?? '');
        }

        return $recorrencia;
    }

    /**
     * Grava; com erro, devolve o valor digitado no campo do formulário (`valor`).
     *
     * @param \Financeiro\Model\Entity\Recorrencia $recorrencia
     * @param array<string, mixed> $dados
     * @return \Financeiro\Model\Entity\Recorrencia
     */
    private function gravar(Recorrencia $recorrencia, array $dados): Recorrencia
    {
        if (!$recorrencia->hasErrors()) {
            $this->recorrencias()->getConnection()->transactional(fn(): bool => (bool)$this->recorrencias()->save($recorrencia));
        }
        if ($recorrencia->getError('valor_centavos') !== []) {
            $recorrencia->setInvalidField('valor', $dados['valor'] ?? '');
            $recorrencia->setError('valor', $recorrencia->getError('valor_centavos'));
        }

        return $recorrencia;
    }

    /**
     * @return \Financeiro\Model\Table\RecorrenciasTable
     */
    private function recorrencias(): RecorrenciasTable
    {
        /** @var \Financeiro\Model\Table\RecorrenciasTable */
        return $this->fetchTable('Financeiro.Recorrencias');
    }
}
