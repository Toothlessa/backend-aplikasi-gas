<?php

namespace Tests\Unit;

use RuntimeException;
use Tests\TestCase;

class TestDatabaseGuardTest extends TestCase
{
    public function test_database_berakhiran_test_tidak_melempar_exception(): void
    {
        $this->assertSafeTestDatabase('gas_app_test');
        $this->assertTrue(true);
    }

    public function test_database_tanpa_akhiran_test_melempar_runtime_exception(): void
    {
        $this->expectException(RuntimeException::class);
        $this->assertSafeTestDatabase('gas_app');
    }

    public function test_database_awalan_test_tanpa_akhiran_test_melempar_runtime_exception(): void
    {
        $this->expectException(RuntimeException::class);
        $this->assertSafeTestDatabase('test_gas');
    }
}
