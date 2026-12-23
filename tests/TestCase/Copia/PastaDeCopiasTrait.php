<?php
declare(strict_types=1);

namespace App\Test\TestCase\Copia;

use Cake\Core\Configure;

/**
 * Uma pasta de cópias e uma chave só do teste, apagadas no fim. A chave nasce na hora.
 */
trait PastaDeCopiasTrait
{
    protected string $pastaDeCopias = '';

    protected function abrirPastaDeCopias(): void
    {
        $this->pastaDeCopias = TMP . 'copias-teste-' . bin2hex(random_bytes(6));
        Configure::write('Copia', ['chave' => bin2hex(random_bytes(32)), 'pasta' => $this->pastaDeCopias]);
    }

    protected function fecharPastaDeCopias(): void
    {
        foreach (glob($this->pastaDeCopias . DS . '*') ?: [] as $arquivo) {
            unlink($arquivo);
        }
        if (is_dir($this->pastaDeCopias)) {
            rmdir($this->pastaDeCopias);
        }
        Configure::write('Copia', ['chave' => '', 'pasta' => TMP . 'copias-sem-uso']);
    }

    /**
     * @return list<string> Os nomes dos arquivos na pasta, em ordem.
     */
    protected function arquivosDeCopia(): array
    {
        return array_map(basename(...), glob($this->pastaDeCopias . DS . '*.copia') ?: []);
    }
}
