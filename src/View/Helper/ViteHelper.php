<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\Core\Configure;
use Cake\View\Helper;
use RuntimeException;

/**
 * Gera as tags do CSS e do JavaScript a partir do manifesto do Vite.
 *
 * O manifesto é criado por `npm run build` em webroot/build/.vite/manifest.json.
 * Outro caminho pode ser definido na config `Vite.manifesto`.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 */
class ViteHelper extends Helper
{
    /**
     * @var array<string>
     */
    protected array $helpers = ['Html'];

    /**
     * Tags das entradas pedidas, na ordem: <link> para CSS e <script type="module"> para JS.
     *
     * @param array<string> $entradas Caminhos como estão no vite.config.js, ex.: resources/css/app.css.
     * @return string
     * @throws \RuntimeException Sem manifesto ou com entrada que não está nele.
     */
    public function recursos(array $entradas): string
    {
        $manifesto = $this->manifesto();
        $tags = [];
        foreach ($entradas as $entrada) {
            if (!isset($manifesto[$entrada]['file'])) {
                throw new RuntimeException(sprintf(
                    'A entrada %s não está no manifesto do Vite. Confira o vite.config.js e rode npm run build.',
                    $entrada,
                ));
            }
            $arquivo = '/build/' . $manifesto[$entrada]['file'];
            $tags[] = str_ends_with($arquivo, '.css')
                ? $this->Html->css($arquivo)
                : $this->Html->script($arquivo, ['type' => 'module']);
        }

        return implode("\n", $tags);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function manifesto(): array
    {
        $caminho = Configure::read('Vite.manifesto') ?? WWW_ROOT . 'build' . DS . '.vite' . DS . 'manifest.json';
        if (!is_file($caminho)) {
            throw new RuntimeException(sprintf(
                'Manifesto do Vite não encontrado em %s. Rode npm run build.',
                $caminho,
            ));
        }

        return json_decode((string)file_get_contents($caminho), true, flags: JSON_THROW_ON_ERROR);
    }
}
