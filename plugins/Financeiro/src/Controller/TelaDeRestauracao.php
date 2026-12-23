<?php
declare(strict_types=1);

namespace Financeiro\Controller;

use App\Copia\CopiaDeSeguranca;
use App\Copia\CopiaInvalida;
use App\Copia\RestaurarCopia;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * Restaurar uma cópia, em Configurações > Dados (HT-08), igual nos dois perfis: escolhe a cópia
 * guardada ou envia o arquivo, confere o que muda e só então troca. Vale para os dois perfis.
 */
trait TelaDeRestauracao
{
    /**
     * O endereço do perfil, como `/pessoal` ou `/vr` (no AppController de cada perfil).
     */
    abstract protected function enderecoDoPerfil(): string;

    /**
     * As cópias guardadas (GET) e o envio de um arquivo (POST), que vira mais uma delas.
     */
    public function restaurar(): ?Response
    {
        $copia = new CopiaDeSeguranca();
        if ($this->request->is('post')) {
            try {
                $conteudo = $this->conteudoEnviado();
                $criadaEm = new DateTime($copia->abrir($conteudo)['criada_em'], 'America/Sao_Paulo');
                $nome = basename($copia->guardar($conteudo, $criadaEm, 'enviada'));

                return $this->redirect($this->enderecoDaRestauracao() . '/' . $nome);
            } catch (CopiaInvalida $erro) {
                $this->Flash->erro($erro->getMessage());

                return $this->redirect($this->enderecoDaRestauracao());
            }
        }
        $this->set([
            'titulo' => 'Restaurar uma cópia',
            'secao' => 'configuracoes',
            'voltar' => $this->enderecoDoPerfil() . '/configuracoes',
            'endereco' => $this->enderecoDaRestauracao(),
            'configurada' => $copia->configurada(),
            'copias' => $copia->listar(),
        ]);

        return null;
    }

    /**
     * O que muda com a cópia escolhida (GET) e a troca (POST).
     */
    public function conferirCopia(string $nome): ?Response
    {
        $copia = new CopiaDeSeguranca();
        // Só o nome de uma cópia da lista: o endereço não abre outro arquivo do servidor.
        $caminho = array_column($copia->listar(), 'caminho', 'nome')[$nome] ?? throw new NotFoundException();
        $restaurar = new RestaurarCopia($copia);
        try {
            $dados = $copia->ler($caminho);
            if ($this->request->is('post')) {
                $restaurar->aplicar($dados, DateTime::now());
                $this->Flash->sucesso('Cópia restaurada. O que estava antes ficou guardado na lista de cópias.');

                return $this->redirect($this->enderecoDoPerfil());
            }
            $this->set($restaurar->comparar($dados));
        } catch (CopiaInvalida $erro) {
            $this->Flash->erro($erro->getMessage());

            return $this->redirect($this->enderecoDaRestauracao());
        } catch (Throwable $erro) {
            Log::error('Restaurar a cópia: ' . $erro->getMessage());
            $this->Flash->erro('Não foi possível restaurar. Nada mudou.');

            return $this->redirect($this->enderecoDaRestauracao());
        }
        $this->set([
            'titulo' => 'Conferir a cópia',
            'secao' => 'configuracoes',
            'voltar' => $this->enderecoDaRestauracao(),
            'endereco' => $this->enderecoDaRestauracao(),
            'nome' => $nome,
        ]);

        return null;
    }

    /**
     * @throws \App\Copia\CopiaInvalida Sem arquivo ou com o envio interrompido.
     */
    private function conteudoEnviado(): string
    {
        $arquivo = $this->request->getData('arquivo');
        if (!$arquivo instanceof UploadedFileInterface || $arquivo->getError() === UPLOAD_ERR_NO_FILE) {
            throw new CopiaInvalida('Escolha o arquivo da cópia.');
        }
        if ($arquivo->getError() !== UPLOAD_ERR_OK) {
            throw new CopiaInvalida('O arquivo não chegou inteiro. Tente de novo.');
        }

        return (string)$arquivo->getStream();
    }

    /**
     * O endereço das telas de restaurar no perfil aberto.
     */
    private function enderecoDaRestauracao(): string
    {
        return $this->enderecoDoPerfil() . '/configuracoes/restaurar';
    }
}
