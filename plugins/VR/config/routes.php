<?php
declare(strict_types=1);

/**
 * Rotas do perfil da empresa, todas em /vr. O parâmetro `perfil` leva o código que o
 * PerfilDoEnderecoMiddleware confere antes de abrir a tela.
 */
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->plugin('VR', ['path' => '/vr'], function (RouteBuilder $rotas): void {
        $rotas->get('/', ['controller' => 'Inicio', 'action' => 'index', 'perfil' => 'vr']);
        $rotas->get('/menu', ['controller' => 'Secoes', 'action' => 'menu', 'perfil' => 'vr']);
        $rotas->get('/configuracoes', ['controller' => 'Configuracoes', 'action' => 'index', 'perfil' => 'vr']);
        // As preferências e o olho do Início (HU-37), só por POST.
        $rotas->post('/configuracoes/preferencias', ['controller' => 'Configuracoes', 'action' => 'preferencia', 'perfil' => 'vr']);
        $rotas->post('/configuracoes/valores', ['controller' => 'Configuracoes', 'action' => 'valores', 'perfil' => 'vr']);
        $rotas->post('/configuracoes/copia', ['controller' => 'Configuracoes', 'action' => 'copia', 'perfil' => 'vr']);
        // Restaurar uma cópia (HT-08): a lista com o envio (GET e POST) e a conferência, que o POST aplica.
        $rotas->connect('/configuracoes/restaurar', ['controller' => 'Configuracoes', 'action' => 'restaurar', 'perfil' => 'vr'])->setMethods(['GET', 'POST']);
        $rotas->connect('/configuracoes/restaurar/{nome}', ['controller' => 'Configuracoes', 'action' => 'conferirCopia', 'perfil' => 'vr'])
            ->setPatterns(['nome' => 'copia-[0-9-]+-[a-z]+\.copia'])
            ->setPass(['nome'])
            ->setMethods(['GET', 'POST']);
        // Saldo inicial (HU-33 F1): a primeira tela do perfil, até ser concluída.
        $rotas->connect('/saldo-inicial', ['controller' => 'SaldoInicial', 'action' => 'index', 'perfil' => 'vr'])->setMethods(['GET', 'POST']);
        $rotas->connect('/saldo-inicial/corrigir', ['controller' => 'SaldoInicial', 'action' => 'corrigir', 'perfil' => 'vr'])->setMethods(['GET', 'POST']);
        // Faturas e cadastro de cartão da empresa (HU-33 F8).
        $rotas->get('/faturas', ['controller' => 'Faturas', 'action' => 'index', 'perfil' => 'vr']);
        $rotas->connect('/faturas/novo', ['controller' => 'Faturas', 'action' => 'novo', 'perfil' => 'vr'])->setMethods(['GET', 'POST']);
        // Categorias da empresa (HU-33 F8), como no Pessoal. As ações, só por POST.
        $categorias = ['controller' => 'Categorias', 'perfil' => 'vr'];
        $rotas->get('/categorias', $categorias + ['action' => 'index']);
        $rotas->connect('/categorias/{id}', $categorias + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        // Sem o limite por mês: a empresa não tem orçamento.
        foreach (['subcategorias' => 'criarSubcategoria', 'arquivar' => 'arquivar', 'reativar' => 'reativar', 'apagar' => 'apagar'] as $caminho => $acao) {
            $rotas->post('/categorias/{id}/' . $caminho, $categorias + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }
        // Lançar da empresa (HU-33 F2 e F3): gasto, entrada (ou aporte) e retirada do sócio, e
        // os Desfazer do aviso, só por POST.
        $lancamentos = ['controller' => 'Lancamentos', 'perfil' => 'vr'];
        $rotas->connect('/lancar', $lancamentos + ['action' => 'novo'], ['_method' => ['GET', 'POST']]);
        $rotas->get('/lancar/faturas', $lancamentos + ['action' => 'faturas']);
        $rotas->connect('/lancar/entrada', $lancamentos + ['action' => 'entrada'], ['_method' => ['GET', 'POST']]);
        $rotas->connect('/lancar/retirada', $lancamentos + ['action' => 'retirada'], ['_method' => ['GET', 'POST']]);
        foreach (['desfazer' => 'desfazer', 'restaurar' => 'restaurar', 'desfazer-edicao' => 'desfazerEdicao'] as $caminho => $acao) {
            $rotas->post('/lancamentos/{id}/' . $caminho, $lancamentos + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }
        // Movimentações da empresa (HU-33 F5), como no Pessoal. Excluir só por POST.
        $movimentacoes = ['controller' => 'Movimentacoes', 'perfil' => 'vr'];
        $rotas->get('/movimentacoes', $movimentacoes + ['action' => 'index']);
        $rotas->get('/movimentacoes/{id}', $movimentacoes + ['action' => 'ver'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        $rotas->connect('/movimentacoes/{id}/editar', $movimentacoes + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        $rotas->post('/movimentacoes/{id}/excluir', $movimentacoes + ['action' => 'excluir'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        // Recebi de volta (HU-36): o estorno, o reembolso e a parte devolvida de um gasto.
        $rotas->connect('/movimentacoes/{id}/devolver', $movimentacoes + ['action' => 'devolver'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        // Pagamentos da empresa (HU-33 F6): o "Já paguei" de cada conta fixa e o separado para
        // os impostos.
        $pagamentos = ['controller' => 'Pagamentos', 'perfil' => 'vr'];
        $rotas->get('/pagamentos', $pagamentos + ['action' => 'index']);
        $rotas->connect('/pagamentos/{id}/pagar', $pagamentos + ['action' => 'pagar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        $rotas->post('/pagamentos/impostos', $pagamentos + ['action' => 'impostos']);
        // "Já estava paga" da conta atrasada de um mês que passou (HU-34).
        $rotas->post('/pagamentos/{id}/ja-estava-paga', $pagamentos + ['action' => 'jaEstavaPaga'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        // Contas fixas da empresa (HU-33 F6), o cadastro dos Pagamentos, como no Pessoal.
        $contasFixas = ['controller' => 'ContasFixas', 'perfil' => 'vr'];
        $rotas->get('/contas-fixas', $contasFixas + ['action' => 'index']);
        $rotas->connect('/contas-fixas/nova', $contasFixas + ['action' => 'novo'], ['_method' => ['GET', 'POST']]);
        $rotas->connect('/contas-fixas/{id}/editar', $contasFixas + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        foreach (['arquivar', 'marcar', 'desmarcar'] as $acao) {
            $rotas->post('/contas-fixas/{id}/' . $acao, $contasFixas + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }
        // Relatórios da empresa (HU-33 F7): o mês e o ano, como no Pessoal.
        $rotas->get('/relatorios', ['controller' => 'Relatorios', 'action' => 'index', 'perfil' => 'vr']);
        $rotas->get('/relatorios/ano', ['controller' => 'Relatorios', 'action' => 'ano', 'perfil' => 'vr']);
    });
};
