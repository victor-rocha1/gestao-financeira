<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Copia\CopiaDeSeguranca;
use App\Copia\CopiaInvalida;
use Cake\Chronos\Chronos;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\ListaDeCategorias;
use Financeiro\Service\SaldosDasContas;

/**
 * Configurações (HU-05 e HU-37), igual nos dois perfis: preferências, pessoas, dados e
 * segurança. Cada preferência é um formulário só dela, por POST. A tela é o elemento
 * Financeiro.configuracoes.
 */
trait TelaDeConfiguracoes
{
    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * A situação da Abertura ou do saldo inicial, a primeira linha de Dados.
     *
     * @return array{titulo: string, descricao: string, url: string|null}
     */
    abstract protected function situacaoDaAbertura(): array;

    /**
     * A tela: preferências, pessoas, dados e segurança.
     */
    public function index(): void
    {
        $gastos = (new ListaDeCategorias())->resumo()['gastos'];
        $copia = new CopiaDeSeguranca();
        $this->set([
            'titulo' => 'Configurações',
            'secao' => 'configuracoes',
            'enderecoDoPerfil' => $this->enderecoDoPerfil(),
            'preferencias' => $this->request->getAttribute('preferencias'),
            'livreAte' => $this->fetchTable('Financeiro.Perfis')->get(PerfilAberto::id())->get('livre_ate'),
            'pessoas' => (new SaldosDasContas())->resumo()['pessoas'],
            'abertura' => $this->situacaoDaAbertura(),
            'categorias' => [
                'gastos' => count($gastos),
                'comSubcategorias' => array_filter(array_column($gastos, 'subcategorias')) !== [],
            ],
            'copia' => [
                'configurada' => $copia->configurada(),
                'ultima' => $copia->listar()[0]['quando'] ?? null,
            ],
        ]);
    }

    /**
     * Guarda uma preferência: as do usuário valem nos dois perfis; o prazo do livre é do perfil.
     */
    public function preferencia(): ?Response
    {
        $dados = (array)$this->request->getData();
        if (array_key_exists('livre_ate', $dados)) {
            $certo = $this->gravarPrazoDoLivre($dados['livre_ate']);
        } else {
            /** @var \App\Model\Table\UsuariosTable $usuarios */
            $usuarios = $this->fetchTable('Usuarios');
            $certo = $usuarios->gravarPreferencias((int)$this->usuarioId(), $dados);
        }
        if (!$certo) {
            $this->Flash->erro('Não foi possível guardar a preferência. Tente de novo.');
        } elseif (array_key_exists('valores_ocultos', $dados)) {
            $this->request->getSession()->delete('Valores');
        }

        return $this->redirect($this->enderecoDoPerfil() . '/configuracoes');
    }

    /**
     * O olho do Início: mostra ou esconde os valores, sem mudar a preferência.
     */
    public function valores(): ?Response
    {
        $this->request->getSession()->write('Valores', [
            'ocultos' => $this->request->getData('ocultos') === '1',
            'em' => Chronos::now()->getTimestamp(),
        ]);

        return $this->redirect($this->enderecoDoPerfil());
    }

    /**
     * Baixar cópia de segurança: copia o banco (os dois perfis), guarda na pasta e envia o arquivo.
     */
    public function copia(): ?Response
    {
        try {
            $caminho = (new CopiaDeSeguranca())->gerar(DateTime::now(), 'baixada');
        } catch (CopiaInvalida $erro) {
            Log::error('Cópia de segurança: ' . $erro->getMessage());
            $this->Flash->erro($erro->getMessage());

            return $this->redirect($this->enderecoDoPerfil() . '/configuracoes');
        }

        return $this->response
            ->withFile($caminho, ['download' => true, 'name' => basename($caminho)])
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * O prazo do livre fica no perfil aberto.
     */
    private function gravarPrazoDoLivre(mixed $prazo): bool
    {
        if (!in_array($prazo, ['quinto_dia_util', 'fim_do_mes'], true)) {
            return false;
        }
        $perfis = $this->fetchTable('Financeiro.Perfis');
        $perfil = $perfis->get(PerfilAberto::id());
        $perfil->set('livre_ate', $prazo);

        return $perfis->save($perfil) !== false;
    }
}
