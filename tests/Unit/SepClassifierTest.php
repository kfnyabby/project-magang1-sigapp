<?php

namespace Tests\Unit;

use App\Support\SepClassifier;
use PHPUnit\Framework\TestCase;

class SepClassifierTest extends TestCase
{
    public function test_classify_valid_sep(): void
    {
        $this->assertSame(SepClassifier::JENIS_VALID, SepClassifier::classify('0205R0121026V000561'));
        $this->assertTrue(SepClassifier::isValid('0205R0121026V000561'));
    }

    public function test_classify_rawat_inap_sep(): void
    {
        $this->assertSame(SepClassifier::JENIS_RAWAT_INAP, SepClassifier::classify('PASIENRAWATINAPRPS'));
        $this->assertSame(SepClassifier::JENIS_RAWAT_INAP, SepClassifier::classify('pasienrawatinappav1'));
        $this->assertFalse(SepClassifier::isValid('PASIENRAWATINAPRPS'));
        $this->assertFalse(SepClassifier::isValid('pasienrawatinappav1'));
    }

    public function test_classify_invalid_sep(): void
    {
        $this->assertSame(SepClassifier::JENIS_TIDAK_VALID, SepClassifier::classify('kemoRBA2'));
        $this->assertSame(SepClassifier::JENIS_TIDAK_VALID, SepClassifier::classify(''));
        $this->assertSame(SepClassifier::JENIS_TIDAK_VALID, SepClassifier::classify(null));
        $this->assertFalse(SepClassifier::isValid('kemoRBA2'));
        $this->assertFalse(SepClassifier::isValid(''));
        $this->assertFalse(SepClassifier::isValid(null));
    }

    public function test_classify_handles_surrounding_whitespace(): void
    {
        $this->assertSame(SepClassifier::JENIS_VALID, SepClassifier::classify("  0205R0121026V000561 \t\n"));
        $this->assertSame(SepClassifier::JENIS_RAWAT_INAP, SepClassifier::classify('  pasienrawatinappav1  '));
        $this->assertSame(SepClassifier::JENIS_TIDAK_VALID, SepClassifier::classify('   '));
    }

    public function test_classify_batal_sep_or_catatan(): void
    {
        $this->assertSame(SepClassifier::JENIS_BATAL, SepClassifier::classify('BATAL'));
        $this->assertSame(SepClassifier::JENIS_BATAL, SepClassifier::classify('batal'));
        $this->assertSame(SepClassifier::JENIS_BATAL, SepClassifier::classify(' Batal '));
        $this->assertFalse(SepClassifier::isValid('BATAL'));

        $this->assertSame(SepClassifier::JENIS_BATAL, SepClassifier::classify(null, 'BATAL'));
        $this->assertSame(SepClassifier::JENIS_BATAL, SepClassifier::classify('0205R0121026V000561', 'batal'));
        $this->assertSame(SepClassifier::JENIS_BATAL, SepClassifier::classify('0205R0121026V000561', '  BATAL  '));
        $this->assertFalse(SepClassifier::isValid('0205R0121026V000561', 'BATAL'));
    }
}
