<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Financeiro\Banco\SeedDoPerfil;

/**
 * Perfil Pessoal: categorias da página Design (seção Categorias) e a conta de abertura.
 * Rodar: bin/cake seeds run -p Victor (o bin/cake usuario criar já roda).
 */
class PessoalSeed extends SeedDoPerfil
{
    /**
     * @inheritDoc
     */
    protected function codigo(): string
    {
        return 'pessoal';
    }

    /**
     * @inheritDoc
     */
    protected function livreAte(): string
    {
        return 'quinto_dia_util';
    }

    /**
     * @inheritDoc
     */
    protected function categorias(): array
    {
        return [
            'gasto' => [
                ['nome' => 'Casa e contas', 'icone' => 'house', 'cor' => 'azul', 'subcategorias' => [
                    'Aluguel', 'Condomínio', 'Energia', 'Internet', 'Celular', 'Assinaturas',
                ]],
                ['nome' => 'Mercado', 'icone' => 'shopping-cart', 'cor' => 'verde', 'subcategorias' => [
                    'Supermercado', 'Sacolão', 'Padaria',
                ]],
                ['nome' => 'Restaurantes', 'icone' => 'fork-knife', 'cor' => 'rosa', 'subcategorias' => [
                    'Refeição', 'Lanches', 'Açaí e doces',
                ]],
                ['nome' => 'Transporte', 'icone' => 'car', 'cor' => 'roxo', 'subcategorias' => [
                    'Gasolina', 'Uber', 'Ônibus', 'Manutenção', 'Estacionamento', 'Lavagem e acessórios', 'Seguro e IPVA',
                ]],
                ['nome' => 'Saúde e cuidados', 'icone' => 'heartbeat', 'cor' => 'rosa', 'subcategorias' => [
                    'Farmácia', 'Academia', 'Cabelo', 'Higiene pessoal',
                ]],
                ['nome' => 'Compras', 'icone' => 'shopping-bag', 'cor' => 'laranja', 'subcategorias' => [
                    'Roupas e calçados', 'Eletrônicos', 'Coisas de casa', 'Outras compras',
                ]],
                ['nome' => 'Estudos', 'icone' => 'graduation-cap', 'cor' => 'petroleo', 'subcategorias' => [
                    'Cursos', 'Livros', 'Aula de música',
                ]],
                ['nome' => 'Lazer', 'icone' => 'ticket', 'cor' => 'rosa', 'subcategorias' => [
                    'Viagem', 'Sítio', 'Outros passeios',
                ]],
                ['nome' => 'Doações', 'icone' => 'hand-heart', 'cor' => 'rosa', 'subcategorias' => [
                    'Dízimo', 'Outras doações',
                ]],
                ['nome' => 'Outros', 'icone' => 'shapes', 'cor' => 'azul', 'subcategorias' => [
                    'Imprevistos', 'Juros e taxas', 'Outros',
                ]],
            ],
            'entrada' => [
                ['nome' => 'Salário'],
                ['nome' => 'Retirada da ' . Configure::read('identidade.empresa.nome')],
                ['nome' => 'Férias'],
                ['nome' => '13º salário'],
                ['nome' => 'Pai ou mãe'],
                ['nome' => 'Outras'],
            ],
            'objetivo' => [
                ['nome' => 'Reserva de emergência'],
                ['nome' => 'Casa ou carro'],
                ['nome' => 'Viagens'],
                ['nome' => 'Compras'],
                ['nome' => 'Longo prazo'],
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    protected function contas(): array
    {
        return [
            ['tipo' => 'patrimonio_inicial', 'nome' => 'Patrimônio inicial'],
        ];
    }
}
