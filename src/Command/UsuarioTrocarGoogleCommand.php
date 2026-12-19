<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * bin/cake usuario trocar_google <email> (HU-06): troca a conta Google que pode entrar.
 * Rodado à mão, por SSH: o e-mail real nunca vai para o repositório.
 */
class UsuarioTrocarGoogleCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'usuario trocar_google';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Troca a conta Google autorizada e encerra as sessões abertas.')
            ->addArgument('email', ['help' => 'E-mail da nova conta Google', 'required' => true]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        /** @var \App\Model\Table\UsuariosTable $usuarios */
        $usuarios = $this->fetchTable('Usuarios');
        /** @var \App\Model\Entity\Usuario|null $usuario */
        $usuario = $usuarios->find()->first();
        if ($usuario === null) {
            $io->error('Ainda não há conta. Crie com bin/cake usuario criar <email> <nome>.');

            return static::CODE_ERROR;
        }

        $usuario = $usuarios->trocarGoogle($usuario, (string)$args->getArgument('email'));
        if ($usuario->hasErrors()) {
            foreach ($usuario->getErrors() as $erros) {
                foreach ($erros as $erro) {
                    $io->error((string)$erro);
                }
            }

            return static::CODE_ERROR;
        }

        $io->success('Conta trocada e sessões encerradas. A nova conta entra pelo botão "Entrar com o Google".');

        return static::CODE_SUCCESS;
    }
}
