<?php
declare(strict_types=1);

namespace Victor\Controller;

/**
 * Seções do menu do perfil Pessoal (HU-04). Cada seção mostra "Em breve" até a história
 * dela trocar a rota por uma tela de verdade.
 */
class SecoesController extends AppController
{
    /**
     * Seções que ainda não existem: endereço (em /pessoal) e título da tela.
     *
     * @var array<string, string>
     */
    public const SECOES = [
        'movimentacoes' => 'Movimentações',
        'cartoes' => 'Cartões',
        'contas-a-pagar' => 'Contas a pagar',
        'contas-bancarias' => 'Contas bancárias',
        'investimentos' => 'Investimentos',
        'orcamento' => 'Orçamento',
        'relatorios' => 'Relatórios',
        'configuracoes' => 'Configurações',
        'categorias' => 'Categorias',
        'lancar' => 'Lançar',
    ];

    /**
     * Tela "Menu" do celular: as seções que não cabem na barra.
     *
     * @return void
     */
    public function menu(): void
    {
        $this->set(['titulo' => 'Menu', 'secao' => 'menu']);
    }

    /**
     * Seção que chega numa próxima etapa.
     *
     * @return void
     */
    public function emBreve(): void
    {
        $secao = (string)$this->request->getParam('secao');
        $this->set(['titulo' => self::SECOES[$secao], 'secao' => $secao]);
        $this->viewBuilder()->setTemplate('em_breve');
    }
}
