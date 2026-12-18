<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * bin/cake usuario criar <email> <nome>: cadastra a única conta que pode entrar.
 * O e-mail real nunca vai para o repositório: este comando é rodado à mão.
 */
class UsuarioCriarCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'usuario criar';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Cadastra a conta Google que pode entrar no sistema.')
            ->addArgument('email', ['help' => 'E-mail da conta Google', 'required' => true])
            ->addArgument('nome', ['help' => 'Nome', 'required' => true]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $usuarios = $this->fetchTable('Usuarios');
        if ($usuarios->find()->count() > 0) {
            $io->error('O sistema tem uma conta só, e ela já existe.');

            return static::CODE_ERROR;
        }

        $usuario = $usuarios->newEntity([
            'email' => mb_strtolower(trim((string)$args->getArgument('email'))),
            'name' => trim((string)$args->getArgument('nome')),
        ]);
        if ($usuario->hasErrors() || !$usuarios->save($usuario)) {
            foreach ($usuario->getErrors() as $erros) {
                foreach ($erros as $erro) {
                    $io->error((string)$erro);
                }
            }

            return static::CODE_ERROR;
        }

        $io->success('Conta criada. Ela entra pelo botão "Entrar com o Google".');
        $io->out('Agora crie os perfis: bin/cake seeds run -p Victor e bin/cake seeds run -p VR');

        return static::CODE_SUCCESS;
    }
}
