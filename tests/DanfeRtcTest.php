<?php

namespace NFePHP\DA\Tests;

use NFePHP\DA\NFe\Danfe;
use NFePHP\DA\NFe\DanfeRtc;
use PHPUnit\Framework\TestCase;

class DanfeRtcTest extends TestCase
{
    public function testRenderDanfeRtc()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = $this->danfeRtc($xml)->render();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }

    public function testDanfeAtualContinuaRenderizando()
    {
        $xml = file_get_contents($this->fixture());
        $danfe = new Danfe($xml);
        $danfe->setDefaultFont('arial');
        $danfe->printParameters('P', 'A4', 6, 6);
        $pdf = $danfe->render();

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * Instancia como o emissor-back (FORK.md, seção 1).
     */
    private function danfeRtc($xml)
    {
        $danfe = new DanfeRtc($xml);
        $danfe->setDefaultFont('arial');
        $danfe->printParameters('P', 'A4', 6, 6);
        return $danfe;
    }

    private function fixture()
    {
        return __DIR__ . '/fixtures/xml/nfe_rtc_minimo.xml';
    }
}
