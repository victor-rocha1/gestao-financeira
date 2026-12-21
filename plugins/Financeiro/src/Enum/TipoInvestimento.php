<?php
declare(strict_types=1);

namespace Financeiro\Enum;

/**
 * Os tipos de aplicação (Banco de dados, coluna investimentos.tipo). Em ordem alfabética do
 * nome na tela, com Outro por último: é a ordem do select.
 */
enum TipoInvestimento: string
{
    case Acao = 'acao';
    case CasaOuCarro = 'casa_ou_carro';
    case Cdb = 'cdb';
    case Compras = 'compras';
    case Cripto = 'cripto';
    case FundoImobiliario = 'fundo_imobiliario';
    case Porquinho = 'porquinho';
    case ReservaDeEmergencia = 'reserva_de_emergencia';
    case Viagens = 'viagens';
    case Outro = 'outro';

    /**
     * Nome no formulário e nas listas.
     */
    public function rotulo(): string
    {
        return match ($this) {
            self::Acao => 'Ação',
            self::CasaOuCarro => 'Casa ou carro',
            self::Cdb => 'CDB',
            self::Compras => 'Compras',
            self::Cripto => 'Cripto',
            self::FundoImobiliario => 'Fundo imobiliário',
            self::Porquinho => 'Porquinho',
            self::ReservaDeEmergencia => 'Reserva de emergência',
            self::Viagens => 'Viagens',
            self::Outro => 'Outro',
        };
    }

    /**
     * Ícone na lista (Figma: Investimentos): o porquinho na renda fixa e a seta de alta na
     * renda variável.
     */
    public function icone(): string
    {
        return match ($this) {
            self::Acao, self::Cripto, self::FundoImobiliario => 'trend-up',
            default => 'piggy-bank',
        };
    }

    /**
     * @return array<string, string> Valor => rótulo, para o select.
     */
    public static function opcoes(): array
    {
        $opcoes = [];
        foreach (self::cases() as $caso) {
            $opcoes[$caso->value] = $caso->rotulo();
        }

        return $opcoes;
    }
}
