<?php
declare(strict_types=1);

namespace App\Test\TestCase\Estrutura;

use App\Application;
use Cake\Core\Configure;
use Cake\Routing\RouteBuilder;
use Cake\Routing\RouteCollection;
use Cake\TestSuite\TestCase;

/**
 * As rotas nascem com as histórias, sem fallbacks(), que abririam qualquer controller
 * pelo endereço. Fora a entrada e a conferência (só com debug), toda rota é de um
 * perfil: começa por /pessoal ou /vr e leva o parâmetro `perfil` que o middleware confere.
 */
class RotasTest extends TestCase
{
    /**
     * @return array<\Cake\Routing\Route\Route>
     */
    private function colecao(bool $debug): array
    {
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        Configure::write('debug', $debug);
        $colecao = new RouteCollection();
        $rotas = new RouteBuilder($colecao, '/');
        $app->routes($rotas);
        $app->pluginRoutes($rotas);

        return $colecao->routes();
    }

    /**
     * @return array<string>
     */
    private function rotas(bool $debug): array
    {
        $rotas = array_map(fn($rota) => $rota->template, $this->colecao($debug));
        sort($rotas);

        return $rotas;
    }

    /**
     * Rotas dos perfis: o Início, a tela Menu do celular e as seções do menu (HU-04).
     *
     * @return array<string>
     */
    private static function dosPerfis(): array
    {
        $pessoal = ['menu', 'movimentacoes', 'cartoes', 'contas-a-pagar', 'contas-bancarias', 'investimentos',
            'orcamento', 'relatorios', 'configuracoes', 'categorias', 'lancar',
            // Preferências e o olho do Início (HU-37).
            'configuracoes/preferencias', 'configuracoes/valores', 'configuracoes/copia',
            'configuracoes/restaurar', 'configuracoes/restaurar/{nome}'];
        $vr = ['menu', 'movimentacoes', 'pagamentos', 'faturas', 'relatorios', 'configuracoes', 'categorias', 'lancar',
            // Preferências e o olho do Início (HU-37).
            'configuracoes/preferencias', 'configuracoes/valores', 'configuracoes/copia',
            'configuracoes/restaurar', 'configuracoes/restaurar/{nome}',
            // Saldo inicial da empresa (HU-33 F1).
            'saldo-inicial', 'saldo-inicial/corrigir',
            // Faturas da empresa e o cadastro de cartão (HU-33 F8).
            'faturas/novo',
            // Categorias da empresa (HU-33 F8).
            'categorias/{id}', 'categorias/{id}/subcategorias', 'categorias/{id}/arquivar',
            'categorias/{id}/reativar', 'categorias/{id}/apagar',
            // Lançar da empresa (HU-33 F2 e F3).
            'lancar/faturas', 'lancar/entrada', 'lancar/retirada',
            'lancamentos/{id}/desfazer', 'lancamentos/{id}/restaurar', 'lancamentos/{id}/desfazer-edicao',
            // Movimentações da empresa (HU-33 F5).
            'movimentacoes/{id}', 'movimentacoes/{id}/editar', 'movimentacoes/{id}/excluir', 'movimentacoes/{id}/devolver',
            // Pagamentos da empresa (HU-33 F6).
            'pagamentos/{id}/pagar', 'pagamentos/impostos', 'pagamentos/{id}/ja-estava-paga',
            // Relatórios da empresa (HU-33 F7).
            'relatorios/ano',
            // Contas fixas da empresa (HU-33 F6).
            'contas-fixas', 'contas-fixas/nova', 'contas-fixas/{id}/editar', 'contas-fixas/{id}/arquivar',
            'contas-fixas/{id}/marcar', 'contas-fixas/{id}/desmarcar'];

        // Contas bancárias (HU-07): lista, cadastro e as ações de cada conta.
        $contas = ['contas-bancarias/nova', 'contas-bancarias/{id}/editar', 'contas-bancarias/{id}/arquivar',
            'contas-bancarias/{id}/reativar', 'contas-bancarias/{id}/apagar',
            // Categorias (HU-08): a página de cada uma e as ações.
            'categorias/{id}', 'categorias/{id}/subcategorias', 'categorias/{id}/arquivar',
            'categorias/{id}/reativar', 'categorias/{id}/apagar',
            // O limite por mês da categoria (HU-27).
            'categorias/{id}/limite',
            // Os tetos de todas as categorias, no Orçamento.
            'orcamento/tetos',
            // O relatório do ano (HU-30).
            'relatorios/ano',
            // Contas fixas e assinaturas do checklist do mês (HU-31).
            'contas-fixas', 'contas-fixas/nova', 'contas-fixas/{id}/editar', 'contas-fixas/{id}/arquivar',
            'contas-fixas/{id}/marcar', 'contas-fixas/{id}/desmarcar',
            // Contas a pagar (HU-34): o "Já paguei" de cada conta.
            'contas-a-pagar/{id}/pagar', 'contas-a-pagar/recorrentes', 'contas-a-pagar/nova',
            'contas-a-pagar/avulsas/{id}/editar', 'contas-a-pagar/avulsas/{id}/pagar', 'contas-a-pagar/avulsas/{id}/cancelar', 'contas-a-pagar/{id}/ja-estava-paga',
            // Lançar gasto (HU-09): o Desfazer do aviso.
            'lancamentos/{id}/desfazer',
            // Movimentar conta (HU-10): uma aba por endereço.
            'contas-bancarias/movimentar', 'contas-bancarias/movimentar/{aba}',
            // Extrato de uma conta (HU-13).
            'contas-bancarias/{id}/extrato',
            // Ver, editar e excluir uma movimentação e desfazer (HU-12).
            'movimentacoes/{id}', 'movimentacoes/{id}/editar', 'movimentacoes/{id}/excluir', 'movimentacoes/{id}/devolver',
            'lancamentos/{id}/restaurar', 'lancamentos/{id}/desfazer-edicao',
            // Abertura (HU-14 e HU-32).
            'abertura', 'abertura/{passo}', 'abertura/compras', 'abertura/compras/{id}/excluir', 'abertura/reabrir',
            // Cartões (HU-15): cadastro, edição, arquivar e reativar.
            'cartoes/novo', 'cartoes/{id}/editar', 'cartoes/{id}/arquivar', 'cartoes/{id}/reativar',
            'cartoes/{id}', 'cartoes/{id}/faturas/{mes}', 'cartoes/{id}/faturas/{mes}/conferir',
            // Pagar uma fatura (HU-18).
            'cartoes/{id}/faturas/{mes}/pagar',
            // Compras parceladas (HU-19).
            'cartoes/parceladas',
            // Editar e excluir uma compra no cartão (HU-20).
            'cartoes/{id}/faturas/{mes}/compras/{compra}', 'cartoes/{id}/faturas/{mes}/compras/{compra}/editar',
            'cartoes/{id}/faturas/{mes}/compras/{compra}/mover',
            'cartoes/{id}/faturas/{mes}/compras/{compra}/excluir',
            // Compra no cartão (HU-16): a prévia das faturas no Lançar.
            'lancar/faturas',
            // Investimentos (HU-21): cadastro, edição, arquivar, reativar, excluir e desfazer.
            'investimentos/novo', 'investimentos/{id}/editar', 'investimentos/{id}/arquivar',
            'investimentos/{id}/reativar', 'investimentos/{id}/excluir', 'investimentos/{id}/restaurar',
            // Os detalhes de uma aplicação (HU-22).
            'investimentos/{id}', 'investimentos/ano',
            // Atualizar o saldo e excluir o último saldo informado (HU-23).
            'investimentos/saldo', 'investimentos/{id}/saldo', 'investimentos/{id}/saldo/{lancamento}/excluir',
            // Aplicar e resgatar (HU-24).
            'investimentos/movimentar/{aba}'];

        return array_merge(
            ['/pessoal', '/vr'],
            array_map(fn(string $secao): string => '/pessoal/' . $secao, [...$pessoal, ...$contas]),
            array_map(fn(string $secao): string => '/vr/' . $secao, $vr),
        );
    }

    /**
     * @param array<string> $rotas
     * @return array<string>
     */
    private static function ordenadas(array $rotas): array
    {
        sort($rotas);

        return $rotas;
    }

    public function testSemDebugSoAEntradaOGoogleEAsTelasDosPerfis(): void
    {
        $this->assertSame(
            self::ordenadas(array_merge(['/', '/entrar', '/entrar/google', '/entrar/google/retorno', '/entrar/link', '/entrar/link', '/sair', '/sair-de-todos'], self::dosPerfis())),
            $this->rotas(false),
        );
    }

    public function testComDebugAConferenciaTambem(): void
    {
        $this->assertSame(
            self::ordenadas(array_merge(['/', '/conferencia', '/entrar', '/entrar/google', '/entrar/google/retorno', '/entrar/link', '/entrar/link', '/sair', '/sair-de-todos'], self::dosPerfis())),
            $this->rotas(true),
        );
    }

    public function testTodaRotaInternaTemOPerfil(): void
    {
        $semPerfil = [];
        foreach ($this->colecao(true) as $rota) {
            // A sessão é da pessoa, não do perfil: entrar e sair ficam fora dos perfis.
            if (in_array($rota->template, ['/', '/conferencia', '/entrar', '/entrar/google', '/entrar/google/retorno', '/entrar/link', '/sair', '/sair-de-todos'], true)) {
                continue;
            }
            $perfil = $rota->defaults['perfil'] ?? null;
            if (!is_string($perfil) || !str_starts_with($rota->template, '/' . $perfil)) {
                $semPerfil[] = $rota->template;
            }
        }

        $this->assertSame([], $semPerfil);
    }
}
