<?php
declare(strict_types=1);

namespace Financeiro\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Log\Log;
use Financeiro\Model\PerfilAberto;
use Financeiro\Service\ConferenciaDeSomaZero;

/**
 * bin/cake financeiro conferir_soma_zero (HT-07): a rotina diária. Confere todos os perfis e,
 * achando lançamento que não soma zero ou com menos de duas linhas, registra no log de erro e
 * sai com erro (o cron manda a saída por e-mail).
 */
class ConferirSomaZeroCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'financeiro conferir_soma_zero';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('Confere que as linhas de cada lançamento somam zero, em todos os perfis.');
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $conferencia = new ConferenciaDeSomaZero();
        $erros = 0;
        try {
            foreach ($this->fetchTable('Financeiro.Perfis')->find()->orderBy(['id' => 'ASC'])->all() as $perfil) {
                PerfilAberto::definir((int)$perfil->get('id'));
                foreach ($conferencia->lancamentosQueNaoSomamZero() as $lancamento => $problema) {
                    $io->error(sprintf(
                        'Perfil %s (%d): lançamento %d tem %d linha(s), que somam %d centavos.',
                        $perfil->get('codigo'),
                        $perfil->get('id'),
                        $lancamento,
                        $problema['linhas'],
                        $problema['soma'],
                    ));
                    $erros++;
                }
            }
        } finally {
            PerfilAberto::limpar();
        }

        if ($erros > 0) {
            $mensagem = sprintf('%d lançamento(s) com linhas que não somam zero ou com menos de duas linhas.', $erros);
            Log::error($mensagem);
            $io->error($mensagem);

            return static::CODE_ERROR;
        }
        $io->success('Todos os lançamentos somam zero.');

        return static::CODE_SUCCESS;
    }
}
