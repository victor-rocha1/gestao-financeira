<?php
declare(strict_types=1);

namespace App\Command;

use App\Copia\CopiaDeSeguranca;
use App\Copia\CopiaInvalida;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Throwable;

/**
 * bin/cake copia diaria (HT-08): a rotina do agendador. Copia o banco para a pasta de cópias e
 * apaga as que passaram da retenção. Se falhar, o Início mostra um aviso até uma dar certo.
 */
class CopiaDiariaCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'copia diaria';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('Faz a cópia de segurança do dia e apaga as antigas (7 diárias, 4 semanais e 12 mensais).');
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $copia = new CopiaDeSeguranca();
        $agora = DateTime::now();
        try {
            $caminho = $copia->gerar($agora, 'diaria');
            // Abre o que acabou de gravar: cópia que não abre não é cópia.
            $copia->ler($caminho);
            $copia->limpar($agora);
            $copia->esquecerFalha();
        } catch (Throwable $erro) {
            Log::error('Cópia diária: ' . $erro->getMessage());
            $copia->registrarFalha($erro instanceof CopiaInvalida ? $erro->getMessage() : 'O motivo está no registro de erros.', $agora);
            $io->error('A cópia falhou: ' . $erro->getMessage());

            return static::CODE_ERROR;
        }
        $io->success('Cópia feita: ' . basename($caminho));

        return static::CODE_SUCCESS;
    }
}
