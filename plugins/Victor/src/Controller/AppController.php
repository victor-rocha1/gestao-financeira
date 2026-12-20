<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Controller\AppController as BaseController;

/**
 * Base dos controllers do plugin Victor.
 */
class AppController extends BaseController
{
    /**
     * Toda tela do perfil abre com o menu (layout `perfil`, HU-04).
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setLayout('perfil');
    }

    /**
     * A chave de envio que veio do formulário, se for um UUID (barra o mesmo envio duas vezes).
     */
    protected function chave(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $valor) ? $valor : null;
    }

    /**
     * Quem está logado, para o histórico das gravações.
     */
    protected function usuarioId(): ?int
    {
        $id = $this->Authentication->getIdentity()?->getIdentifier();

        return $id === null ? null : (int)$id;
    }
}
