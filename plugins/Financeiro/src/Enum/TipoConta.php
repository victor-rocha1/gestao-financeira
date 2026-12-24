<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os tipos de conta (Banco de dados, coluna contas.tipo).
 */
enum TipoConta: string
{
    case Banco = 'banco';
    case Carteira = 'carteira';
    case Cartao = 'cartao';
    case Investimento = 'investimento';
    case Pessoa = 'pessoa';
    case Socio = 'socio';
    case PatrimonioInicial = 'patrimonio_inicial';

    /**
     * Os que a tela Contas bancárias cadastra (HU-07). Cartão e investimento chegam nos MVPs deles.
     *
     * @return array<self>
     */
    public static function cadastraveis(): array
    {
        return [self::Banco, self::Carteira, self::Pessoa];
    }

    /**
     * Os que guardam dinheiro e aparecem na lista de contas: banco e carteira.
     *
     * @return array<self>
     */
    public static function comSaldo(): array
    {
        return [self::Banco, self::Carteira];
    }

    /**
     * O que é cada um, embaixo do nome na escolha do tipo.
     */
    public function ajuda(): string
    {
        return match ($this) {
            self::Banco => 'Conta corrente, digital ou poupança',
            self::Carteira => 'Dinheiro vivo, em notas e moedas',
            self::Pessoa => 'Dinheiro de outra pessoa guardado com você',
            default => '',
        };
    }

    /**
     * O que é, ao lado do nome da conta: "Inter (banco)".
     */
    public function aposto(): string
    {
        return match ($this) {
            self::Carteira => 'dinheiro vivo',
            self::Cartao => 'cartão de crédito',
            default => mb_strtolower($this->rotulo()),
        };
    }

    /**
     * Nome no formulário.
     */
    public function rotulo(): string
    {
        return match ($this) {
            self::Banco => 'Banco',
            self::Carteira => 'Carteira',
            self::Cartao => 'Cartão',
            self::Investimento => 'Investimento',
            self::Pessoa => 'Pessoa',
            self::Socio => 'Sócio',
            self::PatrimonioInicial => 'Patrimônio inicial',
        };
    }
}
