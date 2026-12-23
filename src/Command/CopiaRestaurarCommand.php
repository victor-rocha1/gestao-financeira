<?php
declare(strict_types=1);

namespace App\Command;

use App\Apoio\Formatador;
use App\Copia\CopiaDeSeguranca;
use App\Copia\CopiaInvalida;
use App\Copia\RestaurarCopia;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\DateTime;

/**
 * bin/cake copia restaurar <arquivo> (HT-08): para quando o sistema não abre ou o banco é novo.
 * Mostra o que muda e pergunta antes de trocar.
 */
class CopiaRestaurarCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'copia restaurar';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Troca tudo o que está no banco pelo que está numa cópia de segurança.')
            ->addArgument('arquivo', ['help' => 'O caminho do arquivo .copia.', 'required' => true]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $restaurar = new RestaurarCopia();
        try {
            $dados = (new CopiaDeSeguranca())->ler((string)$args->getArgument('arquivo'));
            $muda = $restaurar->comparar($dados);
            $io->out('Cópia de ' . $muda['criada_em']->format('d/m/Y H:i') . '. Agora -> na cópia:');
            foreach ($muda['registros'] as $item) {
                $io->out(sprintf('  %s: %d -> %d', $item['nome'], $item['agora'], $item['copia']));
            }
            foreach ($muda['saldos'] as $item) {
                $moeda = fn(?int $valor): string => $valor === null ? 'não existe' : Formatador::formatarMoeda($valor);
                $io->out(sprintf('  %s (%s): %s -> %s', $item['nome'], $item['perfil'], $moeda($item['agora']), $moeda($item['copia'])));
            }
            if ($io->askChoice('Trocar tudo, nos dois perfis, pelo que está na cópia?', ['s', 'n'], 'n') !== 's') {
                $io->out('Nada mudou.');

                return static::CODE_SUCCESS;
            }
            $restaurar->aplicar($dados, DateTime::now());
        } catch (CopiaInvalida $erro) {
            $io->error($erro->getMessage());

            return static::CODE_ERROR;
        }
        $io->success('Cópia restaurada.');

        return static::CODE_SUCCESS;
    }
}
