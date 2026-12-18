<?php
declare(strict_types=1);

use Financeiro\Banco\SeedDoPerfil;

/**
 * Perfil da empresa: categorias da página Design (Categorias da VR), a conta de abertura
 * e a do sócio. Rodar: bin/cake seeds run -p VR (o bin/cake usuario criar já roda).
 */
class VRSeed extends SeedDoPerfil
{
    /**
     * @inheritDoc
     */
    protected function codigo(): string
    {
        return 'vr';
    }

    /**
     * @inheritDoc
     */
    protected function livreAte(): string
    {
        return 'fim_do_mes';
    }

    /**
     * @inheritDoc
     */
    protected function categorias(): array
    {
        return [
            'gasto' => [
                ['nome' => 'Impostos e taxas', 'icone' => 'percent', 'cor' => 'roxo', 'subcategorias' => [
                    'Imposto mensal', 'Taxas e licenças',
                ]],
                ['nome' => 'Contabilidade', 'icone' => 'calculator', 'cor' => 'verde', 'subcategorias' => [
                    'Contador', 'Certificado digital',
                ]],
                ['nome' => 'Ferramentas e assinaturas', 'icone' => 'wrench', 'cor' => 'azul', 'subcategorias' => [
                    'Software', 'Inteligência artificial', 'Design',
                ]],
                ['nome' => 'Hospedagem e domínios', 'icone' => 'cloud', 'cor' => 'petroleo', 'subcategorias' => [
                    'Hospedagem', 'Domínios', 'E-mail',
                ]],
                ['nome' => 'Serviços de terceiros', 'icone' => 'handshake', 'cor' => 'rosa', 'subcategorias' => [
                    'Programação', 'Design', 'Edição de vídeo',
                ]],
                ['nome' => 'Equipamentos', 'icone' => 'monitor', 'cor' => 'laranja', 'subcategorias' => [
                    'Computador', 'Acessórios', 'Manutenção',
                ]],
                ['nome' => 'Internet e telefone', 'icone' => 'wifi-high', 'cor' => 'azul', 'subcategorias' => [
                    'Internet', 'Telefone',
                ]],
                ['nome' => 'Divulgação', 'icone' => 'megaphone', 'cor' => 'rosa', 'subcategorias' => [
                    'Anúncios', 'Materiais',
                ]],
                ['nome' => 'Cursos', 'icone' => 'graduation-cap', 'cor' => 'petroleo', 'subcategorias' => [
                    'Cursos', 'Livros',
                ]],
                ['nome' => 'Tarifas do banco', 'icone' => 'bank', 'cor' => 'cinza', 'subcategorias' => [
                    'Tarifas', 'Taxa de recebimento', 'Juros',
                ]],
                ['nome' => 'Outros', 'icone' => 'shapes', 'cor' => 'cinza', 'subcategorias' => [
                    'Imprevistos', 'Outros',
                ]],
            ],
            'entrada' => [
                ['nome' => 'Projetos'],
                ['nome' => 'Manutenção mensal'],
                ['nome' => 'YouTube'],
                ['nome' => 'Outras entradas'],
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
            ['tipo' => 'socio', 'nome' => 'Sócio'],
        ];
    }
}
