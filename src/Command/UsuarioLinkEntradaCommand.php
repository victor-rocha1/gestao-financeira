<?php
declare(strict_types=1);

namespace App\Command;

use App\Apoio\LinkDeEntrada;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\I18n\DateTime;

/**
 * bin/cake usuario link_entrada (HU-06): quando o Google não deixa entrar, gera um link de
 * entrada de uso único, válido por 10 minutos. Só existe aqui, rodado por SSH no servidor:
 * nenhuma tela leva a ele.
 */
class UsuarioLinkEntradaCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'usuario link_entrada';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('Gera um link de entrada de uso único, válido por 10 minutos.');
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $base = rtrim((string)Configure::read('App.fullBaseUrl'), '/');
        if ($base === '') {
            $io->error('Preencha APP_FULL_BASE_URL no .env com o endereço do sistema, como https://exemplo.invalido.');

            return static::CODE_ERROR;
        }
        /** @var \App\Model\Entity\Usuario|null $usuario */
        $usuario = $this->fetchTable('Usuarios')->find()->first();
        if ($usuario === null) {
            $io->error('Ainda não há conta. Crie com bin/cake usuario criar <email> <nome>.');

            return static::CODE_ERROR;
        }

        $io->out($base . LinkDeEntrada::endereco($usuario, DateTime::now()));
        $io->out('Vale uma vez, por 10 minutos. Entrar por ele encerra as sessões abertas nos outros aparelhos.');

        return static::CODE_SUCCESS;
    }
}
