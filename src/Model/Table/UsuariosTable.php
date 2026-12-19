<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Usuario;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * A conta autorizada a entrar (tabela users). O sistema tem uma conta só.
 *
 * @method \App\Model\Entity\Usuario newEntity(array $data, array $options = [])
 */
class UsuariosTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('users');
        $this->setEntityClass(Usuario::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => [
            'created_at' => 'new',
            'updated_at' => 'always',
        ]]]);
    }

    /**
     * @inheritDoc
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('email', 'create')
            ->email('email', false, 'E-mail inválido.')
            ->requirePresence('name', 'create')
            ->notEmptyString('name', 'Informe o nome.')
            ->maxLength('name', 255);
    }

    /**
     * A conta que o Google pode abrir.
     *
     * Primeiro pelo google_id. Sem ele, só na primeira entrada: e-mail verificado pelo Google,
     * igual ao cadastrado e conta ainda sem google_id. Nesse caso o google_id é gravado.
     */
    public function autorizado(string $googleId, string $email, bool $emailVerificado): ?Usuario
    {
        /** @var \App\Model\Entity\Usuario|null $usuario */
        $usuario = $this->find()->where(['google_id' => $googleId])->first();
        if ($usuario !== null) {
            return $usuario;
        }
        if (!$emailVerificado || $googleId === '') {
            return null;
        }

        /** @var \App\Model\Entity\Usuario|null $usuario */
        $usuario = $this->find()
            ->where(['email' => mb_strtolower(trim($email)), 'google_id IS' => null])
            ->first();
        if ($usuario === null) {
            return null;
        }
        $usuario->google_id = $googleId;
        $this->saveOrFail($usuario);

        return $usuario;
    }

    /**
     * "Sair de todos os aparelhos" (HU-05): a versão da sessão sobe, e toda sessão aberta com
     * a versão antiga é encerrada no próximo pedido (VersaoDaSessaoMiddleware). Pelo save do
     * ORM, como todo o resto (gravação em lote é proibida, EscopoDoPerfilTest). Dois cliques
     * ao mesmo tempo gravam a mesma versão nova, e o efeito é o mesmo: a versão mudou.
     */
    public function encerrarSessoes(int $id): void
    {
        /** @var \App\Model\Entity\Usuario $usuario */
        $usuario = $this->get($id);
        $usuario->versao_sessao += 1;
        $this->saveOrFail($usuario);
    }
}
