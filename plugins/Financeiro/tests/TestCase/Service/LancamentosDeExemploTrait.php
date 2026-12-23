<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\LancarCompraNoCartao;
use Financeiro\Action\LancarGasto;
use Financeiro\Action\MovimentarConta;

/**
 * Gastos, compras no cartão e entradas fictícios para o orçamento e os relatórios (HU-28 a
 * HU-30). Usa o DadosDoPerfilTrait; hoje é 14 de maio de 2027.
 */
trait LancamentosDeExemploTrait
{
    private int $envio = 700;

    private ?int $cartao = null;

    protected function gravar(): GravarLancamento
    {
        return new GravarLancamento(new Date('2027-05-14'));
    }

    protected function gasto(int $categoria, int $centavos, string $data, string $conta = 'inter'): int
    {
        return (new LancarGasto($this->gravar()))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $categoria,
            'conta_id' => $this->ids["conta_$conta"],
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    /**
     * A compra no cartão de exemplo (fecha dia 8). Parcelada, cada parcela cai num mês.
     */
    protected function compra(int $categoria, int $centavos, string $data, int $parcelas = 1): int
    {
        if ($this->cartao === null) {
            $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo']);
            $this->ids['conta_cartao'] = $conta;
            $this->cartao = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'limite_centavos' => 900000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
        }

        return (new LancarCompraNoCartao($this->gravar()))->executar([
            'valor_centavos' => $centavos,
            'categoria_id' => $categoria,
            'cartao_id' => $this->cartao,
            'parcelas' => $parcelas,
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    protected function receita(int $centavos, string $data): int
    {
        return (new MovimentarConta($this->gravar()))->entrada([
            'valor_centavos' => $centavos,
            'data' => new Date($data),
            'descricao' => null,
            'chave_envio' => self::chave($this->envio++),
            'conta_id' => $this->ids['conta_inter'],
            'categoria_id' => $this->ids['categoria_salario'],
            'pessoa_id' => null,
        ])->id;
    }

    /**
     * O dinheiro de um gasto que voltou (HU-36): a categoria perde o valor no mês.
     */
    protected function estorno(int $categoria, int $centavos, string $data): int
    {
        return $this->gravar()->criar([
            'chave_envio' => self::chave($this->envio++),
            'tipo' => 'estorno',
            'data' => $data,
            'valor_total_centavos' => $centavos,
            'linhas' => [
                ['conta_id' => $this->ids['conta_inter'], 'valor_centavos' => $centavos],
                ['categoria_id' => $categoria, 'valor_centavos' => -$centavos, 'competencia' => substr($data, 0, 8) . '01'],
            ],
        ])->id;
    }

    protected function excluir(int $lancamento): void
    {
        $this->conexao->update('lancamentos', ['deleted_at' => '2027-05-14 10:00:00'], ['id' => $lancamento]);
    }

    protected function categoria(string $nome, ?int $pai = null, string $cor = 'verde'): int
    {
        return $this->inserir('categorias', [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'grupo' => 'gasto',
            'nome' => $nome,
            'categoria_pai_id' => $pai,
            'cor' => $pai === null ? $cor : null,
            'icone' => $pai === null ? 'tag' : null,
        ]);
    }
}
