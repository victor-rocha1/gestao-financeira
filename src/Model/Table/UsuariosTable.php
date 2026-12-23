<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Apoio\LinkDeEntrada;
use App\Model\Entity\Usuario;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use DateTimeInterface;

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
     * As preferências de Configurações (HU-37).
     */
    public function validationPreferencias(Validator $validator): Validator
    {
        return $validator
            ->inList('valores_ocultos', ['0', '1'])
            ->inList('tema', ['claro', 'escuro', 'sistema'])
            ->allowEmptyString('dias_aviso_vencimento')
            ->range('dias_aviso_vencimento', [1, 30]);
    }

    /**
     * Guarda as preferências que vieram (HU-37), e só elas. Devolve se deu certo.
     *
     * @param array<string, mixed> $dados
     */
    public function gravarPreferencias(int $id, array $dados): bool
    {
        $campos = ['valores_ocultos', 'tema', 'dias_aviso_vencimento'];
        $usuario = $this->get($id);
        $this->patchEntity($usuario, $dados, [
            'validate' => 'preferencias',
            'fields' => $campos,
            'accessibleFields' => array_fill_keys($campos, true),
        ]);

        return !$usuario->hasErrors() && $this->save($usuario) !== false;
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

    /**
     * Link de emergência (HU-06) ainda vale? Só confere, sem gastar.
     */
    public function linkValido(int $id, int $expira, string $assinatura, DateTimeInterface $agora): bool
    {
        $usuario = $this->find()->where(['id' => $id])->first();

        return $usuario instanceof Usuario && LinkDeEntrada::confere($usuario, $expira, $assinatura, $agora);
    }

    /**
     * Entrada pelo link de emergência (HU-06). Com o link válido, sobe a versão da sessão: o
     * link não vale de novo, e as sessões abertas nos outros aparelhos se encerram. A linha
     * fica travada até o fim, para dois usos ao mesmo tempo não entrarem os dois.
     */
    public function entrarPorLink(int $id, int $expira, string $assinatura, DateTimeInterface $agora): ?Usuario
    {
        return $this->getConnection()->transactional(function () use ($id, $expira, $assinatura, $agora): ?Usuario {
            $usuario = $this->find()->where(['id' => $id])->epilog('FOR UPDATE')->first();
            if (!$usuario instanceof Usuario || !LinkDeEntrada::confere($usuario, $expira, $assinatura, $agora)) {
                return null;
            }
            $usuario->versao_sessao += 1;
            $this->saveOrFail($usuario);

            return $usuario;
        });
    }

    /**
     * Troca a conta Google autorizada (HU-06): grava o e-mail novo, esvazia o google_id (a conta
     * nova se liga na próxima entrada, como na primeira) e encerra as sessões abertas.
     * Devolve a conta com os erros, se o e-mail for recusado.
     */
    public function trocarGoogle(Usuario $usuario, string $email): Usuario
    {
        $this->patchEntity($usuario, ['email' => mb_strtolower(trim($email))]);
        if ($usuario->hasErrors()) {
            return $usuario;
        }
        $usuario->google_id = null;
        $usuario->versao_sessao += 1;
        $this->saveOrFail($usuario);

        return $usuario;
    }
}
