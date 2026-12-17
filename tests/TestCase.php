<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->garantirBancoDeTeste();
    }

    /**
     * Trava contra apagar o banco principal: os testes só rodam no gestao_financeira_teste.
     */
    protected function garantirBancoDeTeste(): void
    {
        $banco = config('database.connections.'.config('database.default').'.database');

        if ($banco !== 'gestao_financeira_teste') {
            throw new RuntimeException("Os testes só rodam no banco gestao_financeira_teste, e não em [{$banco}].");
        }
    }
}
