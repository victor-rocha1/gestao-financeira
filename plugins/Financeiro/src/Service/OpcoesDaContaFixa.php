<?php
declare(strict_types=1);

namespace Financeiro\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Enum\TipoConta;
use Financeiro\Model\Entity\Recorrencia;

/**
 * As escolhas do cadastro de conta fixa (elemento campos_conta_fixa), em Contas fixas e na
 * Abertura. Em "Onde é paga", cada opção diz o que é: banco, dinheiro vivo ou cartão de crédito.
 */
final class OpcoesDaContaFixa
{
    use LocatorAwareTrait;

    public const NA_HORA = 'Sai da conta ou da carteira na hora';
    public const NA_FATURA = 'Entra na fatura do cartão de crédito';

    /**
     * @return array{categorias: array<string, array<int, string>>, ondePaga: array<string, array<int, string>>, cartoes: array<int, string>, investimentos: array<int, string>}
     */
    public function ler(Recorrencia $recorrencia): array
    {
        $comTipo = fn(string $nome, string $tipo): string => sprintf('%s (%s)', $nome, TipoConta::from($tipo)->aposto());
        $contas = [];
        foreach ($this->fetchTable('Financeiro.Contas')->find('comSaldo')->orderBy(['Contas.id' => 'ASC']) as $conta) {
            $contas[(int)$conta->id] = $comTipo((string)$conta->nome, (string)$conta->tipo);
        }
        $cartoes = [];
        foreach ((new ListaDeCartoes())->ativos() as $cartao) {
            $cartoes[(int)$cartao->conta_id] = (string)$cartao->conta?->nome;
        }
        // A conta (ou o cartão) já arquivada continua na lista, para não sumir sem aviso ao
        // salvar: aparece escolhida, e o salvar pede uma ativa.
        $atual = $recorrencia->get('conta');
        if ($atual !== null && !isset($contas[(int)$atual->id]) && !isset($cartoes[(int)$atual->id])) {
            $nome = $atual->nome . ' (arquivada)';
            if ($atual->tipo === TipoConta::Cartao->value) {
                $cartoes[(int)$atual->id] = $nome;
            } else {
                $contas[(int)$atual->id] = $nome;
            }
        }
        $investimentos = [];
        foreach ((new ListaDeInvestimentos())->ativos() as $item) {
            $investimentos[(int)$item['investimento']->id] = (string)$item['investimento']->conta?->nome;
        }

        return [
            'categorias' => (new ListaDeCategorias())->opcoesDeGasto(),
            'ondePaga' => array_filter([
                self::NA_HORA => $contas,
                self::NA_FATURA => array_map(fn(string $nome): string => $comTipo($nome, TipoConta::Cartao->value), $cartoes),
            ]),
            'cartoes' => $cartoes,
            'investimentos' => $investimentos,
        ];
    }
}
