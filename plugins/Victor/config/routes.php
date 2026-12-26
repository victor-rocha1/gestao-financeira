<?php
declare(strict_types=1);

/**
 * Rotas do perfil Pessoal, todas em /pessoal. O parâmetro `perfil` leva o código que o
 * PerfilDoEnderecoMiddleware confere antes de abrir a tela.
 */
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->plugin('Victor', ['path' => '/pessoal'], function (RouteBuilder $rotas): void {
        $rotas->get('/', ['controller' => 'Inicio', 'action' => 'index', 'perfil' => 'pessoal']);
        $rotas->get('/menu', ['controller' => 'Secoes', 'action' => 'menu', 'perfil' => 'pessoal']);

        // Abertura (HU-14 e HU-32): os 8 passos, as compras parceladas do passo 4 e o Reabrir.
        $abertura = ['controller' => 'Abertura', 'perfil' => 'pessoal'];
        $rotas->get('/abertura', $abertura + ['action' => 'index']);
        $rotas->connect('/abertura/{passo}', $abertura + ['action' => 'passo'], [
            '_method' => ['GET', 'POST'],
            'passo' => '[1-8]',
            'pass' => ['passo'],
        ]);
        $rotas->post('/abertura/compras', $abertura + ['action' => 'compra']);
        $rotas->post('/abertura/compras/{id}/excluir', $abertura + ['action' => 'excluirCompra'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        $rotas->post('/abertura/reabrir', $abertura + ['action' => 'reabrir']);
        $rotas->get('/configuracoes', ['controller' => 'Configuracoes', 'action' => 'index', 'perfil' => 'pessoal']);
        // As preferências e o olho do Início (HU-37), só por POST.
        $rotas->post('/configuracoes/preferencias', ['controller' => 'Configuracoes', 'action' => 'preferencia', 'perfil' => 'pessoal']);
        $rotas->post('/configuracoes/valores', ['controller' => 'Configuracoes', 'action' => 'valores', 'perfil' => 'pessoal']);
        $rotas->post('/configuracoes/copia', ['controller' => 'Configuracoes', 'action' => 'copia', 'perfil' => 'pessoal']);
        // Restaurar uma cópia (HT-08): a lista com o envio (GET e POST) e a conferência, que o POST aplica.
        $rotas->connect('/configuracoes/restaurar', ['controller' => 'Configuracoes', 'action' => 'restaurar', 'perfil' => 'pessoal'])->setMethods(['GET', 'POST']);
        $rotas->connect('/configuracoes/restaurar/{nome}', ['controller' => 'Configuracoes', 'action' => 'conferirCopia', 'perfil' => 'pessoal'])
            ->setPatterns(['nome' => 'copia-[0-9-]+-[a-z]+\.copia'])
            ->setPass(['nome'])
            ->setMethods(['GET', 'POST']);

        // Contas bancárias (HU-07). Arquivar, reativar e apagar só por POST.
        $contas = ['controller' => 'Contas', 'perfil' => 'pessoal'];
        $rotas->get('/contas-bancarias', $contas + ['action' => 'index']);
        $rotas->connect('/contas-bancarias/nova', $contas + ['action' => 'nova'], ['_method' => ['GET', 'POST']]);
        $rotas->connect('/contas-bancarias/{id}/editar', $contas + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);

        // Movimentar conta (HU-10): uma aba por endereço; sem aba, Transferir.
        $rotas->connect('/contas-bancarias/movimentar', $contas + ['action' => 'movimentar'], ['_method' => ['GET', 'POST']]);
        $rotas->connect('/contas-bancarias/movimentar/{aba}', $contas + ['action' => 'movimentar'], [
            '_method' => ['GET', 'POST'],
            'aba' => '[a-z]+',
            'pass' => ['aba'],
        ]);

        // Extrato de uma conta (HU-13): o mês vai em ?mes=AAAA-MM.
        $rotas->get('/contas-bancarias/{id}/extrato', $contas + ['action' => 'extrato'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        foreach (['arquivar', 'reativar', 'apagar'] as $acao) {
            $rotas->post('/contas-bancarias/{id}/' . $acao, $contas + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }

        // Cartões (HU-15): a lista, o cadastro e a edição. Arquivar e reativar só por POST.
        $cartoes = ['controller' => 'Cartoes', 'perfil' => 'pessoal'];
        $rotas->get('/cartoes', $cartoes + ['action' => 'index']);
        $rotas->connect('/cartoes/novo', $cartoes + ['action' => 'novo'], ['_method' => ['GET', 'POST']]);
        $rotas->connect('/cartoes/{id}/editar', $cartoes + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        foreach (['arquivar', 'reativar'] as $acao) {
            $rotas->post('/cartoes/{id}/' . $acao, $cartoes + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }

        // O cartão e as faturas (HU-17). O mês da fatura vai no endereço (AAAA-MM).
        $mes = '[0-9]{4}-(0[1-9]|1[0-2])';
        $rotas->get('/cartoes/{id}', $cartoes + ['action' => 'ver'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        $rotas->get('/cartoes/{id}/faturas/{mes}', $cartoes + ['action' => 'fatura'])
            ->setPatterns(['id' => '[0-9]+', 'mes' => $mes])
            ->setPass(['id', 'mes']);
        $rotas->post('/cartoes/{id}/faturas/{mes}/conferir', $cartoes + ['action' => 'conferir'])
            ->setPatterns(['id' => '[0-9]+', 'mes' => $mes])
            ->setPass(['id', 'mes']);
        // Compras parceladas de todos os cartões (HU-19).
        $rotas->get('/cartoes/parceladas', $cartoes + ['action' => 'parceladas']);
        // Pagar uma fatura (HU-18).
        $rotas->connect('/cartoes/{id}/faturas/{mes}/pagar', $cartoes + ['action' => 'pagar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'mes' => $mes,
            'pass' => ['id', 'mes'],
        ]);

        // Uma compra da fatura na gaveta, a edição e a exclusão (HU-20).
        $compra = ['id' => '[0-9]+', 'mes' => $mes, 'compra' => '[0-9]+'];
        $rotas->get('/cartoes/{id}/faturas/{mes}/compras/{compra}', $cartoes + ['action' => 'compra'])
            ->setPatterns($compra)
            ->setPass(['id', 'mes', 'compra']);
        $rotas->connect('/cartoes/{id}/faturas/{mes}/compras/{compra}/editar', $cartoes + ['action' => 'editarCompra'], [
            '_method' => ['GET', 'POST'],
            'pass' => ['id', 'mes', 'compra'],
        ] + $compra);
        $rotas->post('/cartoes/{id}/faturas/{mes}/compras/{compra}/excluir', $cartoes + ['action' => 'excluirCompra'])
            ->setPatterns($compra)
            ->setPass(['id', 'mes', 'compra']);
        // Mover a compra para outra fatura aberta (HU-36), só por POST.
        $rotas->post('/cartoes/{id}/faturas/{mes}/compras/{compra}/mover', $cartoes + ['action' => 'moverCompra'])
            ->setPatterns($compra)
            ->setPass(['id', 'mes', 'compra']);

        // Investimentos (HU-21): a lista, o cadastro e a edição. As ações, só por POST.
        $investimentos = ['controller' => 'Investimentos', 'perfil' => 'pessoal'];
        $rotas->get('/investimentos', $investimentos + ['action' => 'index']);
        $rotas->get('/investimentos/ano', $investimentos + ['action' => 'ano']);
        $rotas->connect('/investimentos/novo', $investimentos + ['action' => 'novo'], ['_method' => ['GET', 'POST']]);
        // Os detalhes de uma aplicação (HU-22).
        $rotas->get('/investimentos/{id}', $investimentos + ['action' => 'ver'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        $rotas->connect('/investimentos/{id}/editar', $investimentos + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        foreach (['arquivar', 'reativar', 'excluir', 'restaurar'] as $acao) {
            $rotas->post('/investimentos/{id}/' . $acao, $investimentos + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }
        // Atualizar o saldo (da lista ou dos detalhes) e excluir o último saldo informado
        // (HU-23), só por POST.
        $rotas->post('/investimentos/saldo', $investimentos + ['action' => 'atualizarSaldo']);
        $rotas->post('/investimentos/{id}/saldo', $investimentos + ['action' => 'atualizarSaldo'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        $rotas->post('/investimentos/{id}/saldo/{lancamento}/excluir', $investimentos + ['action' => 'excluirSaldo'])
            ->setPatterns(['id' => '[0-9]+', 'lancamento' => '[0-9]+'])
            ->setPass(['id', 'lancamento']);

        // Aplicar e resgatar (HU-24), uma aba por endereço.
        $rotas->connect('/investimentos/movimentar/{aba}', $investimentos + ['action' => 'movimentar'], [
            '_method' => ['GET', 'POST'],
            'aba' => '[a-z]+',
            'pass' => ['aba'],
        ]);

        // Categorias (HU-08). Uma página por categoria; as ações, só por POST.
        $categorias = ['controller' => 'Categorias', 'perfil' => 'pessoal'];
        $rotas->get('/categorias', $categorias + ['action' => 'index']);
        $rotas->connect('/categorias/{id}', $categorias + ['action' => 'editar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        foreach (['subcategorias' => 'criarSubcategoria', 'limite' => 'definirLimite', 'arquivar' => 'arquivar', 'reativar' => 'reativar', 'apagar' => 'apagar'] as $caminho => $acao) {
            $rotas->post('/categorias/{id}/' . $caminho, $categorias + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }

        // Contas fixas e assinaturas do checklist do mês (HU-31): o cadastro, em Configurações,
        // e a marca à mão, do Início. As ações, só por POST.
        $contasFixas = ['controller' => 'ContasFixas', 'perfil' => 'pessoal'];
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

        // Movimentações (HU-11): a lista com os filtros por GET.
        $movimentacoes = ['controller' => 'Movimentacoes', 'perfil' => 'pessoal'];
        $rotas->get('/movimentacoes', $movimentacoes + ['action' => 'index']);
        // Detalhe, edição e exclusão (HU-12). Excluir só por POST.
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

        // Lançar gasto (HU-09) e o Desfazer do aviso, só por POST.
        $lancamentos = ['controller' => 'Lancamentos', 'perfil' => 'pessoal'];
        $rotas->connect('/lancar', $lancamentos + ['action' => 'novo'], ['_method' => ['GET', 'POST']]);
        // "Como ficam as faturas" da compra no cartão (HU-16), em JSON.
        $rotas->get('/lancar/faturas', $lancamentos + ['action' => 'faturas']);
        // Desfazer: o lançamento recém-criado, a exclusão e a última edição (HU-12).
        foreach (['desfazer' => 'desfazer', 'restaurar' => 'restaurar', 'desfazer-edicao' => 'desfazerEdicao'] as $caminho => $acao) {
            $rotas->post('/lancamentos/{id}/' . $caminho, $lancamentos + ['action' => $acao])
                ->setPatterns(['id' => '[0-9]+'])
                ->setPass(['id']);
        }

        // Orçamento do mês (HU-28): o mês vai em ?mes=AAAA-MM.
        $rotas->get('/orcamento', ['controller' => 'Orcamento', 'action' => 'index', 'perfil' => 'pessoal']);
        // Definir tetos: todas as categorias de uma vez, por cima do Orçamento.
        $rotas->connect('/orcamento/tetos', ['controller' => 'Orcamento', 'action' => 'tetos', 'perfil' => 'pessoal'], ['_method' => ['GET', 'POST']]);

        // Relatório do mês (HU-29): o mês vai em ?mes=AAAA-MM.
        $rotas->get('/relatorios', ['controller' => 'Relatorios', 'action' => 'index', 'perfil' => 'pessoal']);
        // Relatório do ano (HU-30): o ano vai em ?ano=AAAA.
        $rotas->get('/relatorios/ano', ['controller' => 'Relatorios', 'action' => 'ano', 'perfil' => 'pessoal']);

        // Contas a pagar (HU-34): a lista do mês e a confirmação do "Já paguei".
        $contasAPagar = ['controller' => 'ContasAPagar', 'perfil' => 'pessoal'];
        $rotas->get('/contas-a-pagar', $contasAPagar + ['action' => 'index']);
        $rotas->get('/contas-a-pagar/recorrentes', $contasAPagar + ['action' => 'recorrentes']);
        $rotas->post('/contas-a-pagar/{id}/ja-estava-paga', $contasAPagar + ['action' => 'jaEstavaPaga'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        // Conta avulsa (HU-34 C5): a nova, o "Já paguei", o corrigir e o cancelar (só por POST).
        $rotas->connect('/contas-a-pagar/nova', $contasAPagar + ['action' => 'novaConta'], ['_method' => ['GET', 'POST']]);
        $rotas->connect('/contas-a-pagar/avulsas/{id}/pagar', $contasAPagar + ['action' => 'pagarAvulsa'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        $rotas->connect('/contas-a-pagar/avulsas/{id}/editar', $contasAPagar + ['action' => 'editarAvulsa'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
        $rotas->post('/contas-a-pagar/avulsas/{id}/cancelar', $contasAPagar + ['action' => 'cancelar'])
            ->setPatterns(['id' => '[0-9]+'])
            ->setPass(['id']);
        $rotas->connect('/contas-a-pagar/{id}/pagar', $contasAPagar + ['action' => 'pagar'], [
            '_method' => ['GET', 'POST'],
            'id' => '[0-9]+',
            'pass' => ['id'],
        ]);
    });
};
