<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\Service;

use Cake\I18n\Date;
use Financeiro\Action\AplicarOuResgatar;

/**
 * Cartão, investimento, aporte e recorrências fictícios para o checklist do mês (HU-31). Usa o
 * DadosDoPerfilTrait e o LancamentosDeExemploTrait; hoje é 14 de maio de 2027.
 */
trait ChecklistDeExemploTrait
{
    /**
     * A conta do cartão de exemplo (o mesmo das compras do LancamentosDeExemploTrait).
     */
    protected function contaDoCartao(): int
    {
        if ($this->cartao === null) {
            $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'cartao', 'nome' => 'Cartão de exemplo', 'banco' => 'inter']);
            $this->ids['conta_cartao'] = $conta;
            $this->cartao = $this->inserir('cartoes', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'limite_centavos' => 900000, 'dia_fechamento' => 8, 'dia_vencimento' => 16]);
        }

        return $this->ids['conta_cartao'];
    }

    protected function investimento(string $nome = 'Reserva de exemplo'): int
    {
        $conta = $this->inserir('contas', ['perfil_id' => $this->ids['perfil_pessoal'], 'tipo' => 'investimento', 'nome' => $nome]);
        $this->ids['conta_investimento'] = $conta;

        return $this->inserir('investimentos', ['perfil_id' => $this->ids['perfil_pessoal'], 'conta_id' => $conta, 'tipo' => 'cdb', 'resgate' => 'no_dia']);
    }

    protected function aporte(int $investimento, int $centavos, string $data): int
    {
        return (new AplicarOuResgatar($this->gravar(), new Date('2027-05-14')))->aplicar([
            'valor_centavos' => $centavos,
            'data' => new Date($data),
            'descricao' => null,
            'conta_id' => $this->ids['conta_inter'],
            'investimento_id' => $investimento,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    protected function resgate(int $investimento, int $centavos, string $data): int
    {
        return (new AplicarOuResgatar($this->gravar(), new Date('2027-05-14')))->resgatar([
            'valor_centavos' => $centavos,
            'data' => new Date($data),
            'descricao' => null,
            'conta_id' => $this->ids['conta_inter'],
            'investimento_id' => $investimento,
            'chave_envio' => self::chave($this->envio++),
        ])->id;
    }

    /**
     * @param array<string, mixed> $campos
     */
    protected function recorrencia(string $nome, string $tipo = 'conta_fixa', array $campos = []): int
    {
        return $this->inserir('recorrencias', $campos + [
            'perfil_id' => $this->ids['perfil_pessoal'],
            'nome' => $nome,
            'tipo' => $tipo,
            'categoria_id' => in_array($tipo, ['conta_fixa', 'assinatura'], true) ? $this->ids['categoria_refeicao'] : null,
            'valor_centavos' => 10000,
            'dia_vencimento' => 20,
            'intervalo_meses' => 1,
            'inicia_em' => '2027-01-01',
        ]);
    }
}
