<?php

namespace Tests\Unit;

use App\Services\NuhaImportService;
use PHPUnit\Framework\TestCase;

class NuhaImportServiceTest extends TestCase
{
    private NuhaImportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new NuhaImportService();
    }

    public function test_valid_sep_format_passes(): void
    {
        $this->assertTrue($this->service->isValidSep('0205R0121026V000561'));
        $this->assertTrue($this->service->isValidSep('0205R0121026V000111'));
        $this->assertTrue($this->service->isValidSep(' 0205R0121026V000111 '));
    }

    public function test_invalid_sep_format_fails(): void
    {
        // 19 characters alphanumeric text that isn't a SEP (e.g. PASIENRAWATINAPRPS)
        $this->assertFalse($this->service->isValidSep('PASIENRAWATINAPRPS'));
        $this->assertFalse($this->service->isValidSep('INVALID_SEP'));
        $this->assertFalse($this->service->isValidSep('123456789012'));
        $this->assertFalse($this->service->isValidSep(''));
        $this->assertFalse($this->service->isValidSep(null));
    }
}
