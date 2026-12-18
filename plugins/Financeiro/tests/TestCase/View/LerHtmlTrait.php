<?php
declare(strict_types=1);

namespace Financeiro\Test\TestCase\View;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Lê partes do HTML de uma tela pelo XPath, para os testes do menu.
 */
trait LerHtmlTrait
{
    /**
     * Textos (sem espaços nas pontas) dos nós que o XPath encontra, na ordem da página.
     *
     * @param string $html Página ou pedaço dela.
     * @param string $xpath Consulta.
     * @return array<string>
     */
    protected function textos(string $html, string $xpath): array
    {
        return array_map(fn(DOMElement $no): string => trim($no->textContent), $this->nos($html, $xpath));
    }

    /**
     * @param string $html Página ou pedaço dela.
     * @param string $xpath Consulta.
     * @return array<\DOMElement>
     */
    protected function nos(string $html, string $xpath): array
    {
        $documento = new DOMDocument();
        libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
        libxml_clear_errors();
        $nos = [];
        foreach ((new DOMXPath($documento))->query($xpath) ?: [] as $no) {
            if ($no instanceof DOMElement) {
                $nos[] = $no;
            }
        }

        return $nos;
    }
}
