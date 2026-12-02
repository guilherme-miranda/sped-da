<?php

namespace NFePHP\DA\Tests;

use NFePHP\DA\Legacy\Pdf;
use NFePHP\DA\NFe\Danfe;
use NFePHP\DA\NFe\DanfeRtc;
use NFePHP\DA\NFe\DanfeRtcPdf;
use PHPUnit\Framework\TestCase;

class DanfeRtcPdfTest extends TestCase
{
    /**
     * O texto entra 0,5 mm e sobe 0,6 mm em relação ao Pdf; a borda fica no lugar.
     */
    public function testAfastaOTextoDaBorda()
    {
        $fonte = ['font' => 'Arial', 'size' => 10, 'style' => 'B'];
        $original = $this->posicaoDoTexto(new Pdf(), $fonte);
        $rtc = $this->posicaoDoTexto(new DanfeRtcPdf(), $fonte);
        $k = 72 / 25.4;

        $this->assertEqualsWithDelta($original[0] - 0.5 * $k, $rtc[0], 0.02);
        $this->assertEqualsWithDelta($original[1] + 0.6 * $k, $rtc[1], 0.02);
    }

    /**
     * O quadro sai de cantos retos (retângulo), como no modelo da NT, e não arredondado como no Pdf.
     */
    public function testBordaDeCantosRetos()
    {
        $fonte = ['font' => 'Arial', 'size' => 10, 'style' => 'B'];
        $rtc = new DanfeRtcPdf();
        $rtc->addPage();
        $rtc->textBox(10, 10, 40, 7, '6.917,56', $fonte, 'B', 'R', 1, '');
        $rtc->textBox(10, 20, 40, 7, '', $fonte, 'B', 'R', 1, '');
        $original = new Pdf();
        $original->addPage();
        $original->textBox(10, 10, 40, 7, '6.917,56', $fonte, 'B', 'R', 1, '');

        $this->assertSame(2, preg_match_all('# re S\n#', $rtc->pages[1]));
        $this->assertSame(0, preg_match_all('# c\s#', $rtc->pages[1]));
        $this->assertGreaterThan(0, preg_match_all('# c\s#', $original->pages[1]));
    }

    /**
     * A cor do $aFont pinta só o texto daquela chamada: depois dela o texto volta a ser preto.
     */
    public function testCorDoTextoValeSoParaAChamada()
    {
        $pdf = new DanfeRtcPdf();
        $pdf->addPage();
        $cinza = ['font' => 'Arial', 'size' => 6, 'style' => '', 'color' => [96, 96, 96]];
        $pdf->textBox(10, 10, 40, 7, 'RÓTULO', $cinza, 'T', 'L', 0, '');
        $pdf->textBox(10, 10, 40, 7, 'VALOR', ['font' => 'Arial', 'size' => 6, 'style' => ''], 'T', 'L', 0, '');

        $this->assertStringContainsString('0.376 0.376 0.376 rg', $pdf->pages[1]);
        $this->assertSame(1, preg_match('#0\.376 0\.376 0\.376 rg.*?\(R.TULO\) Tj ET Q\n.*?0 g BT.*?\(VALOR\)#s', $pdf->pages[1]));
    }

    /**
     * O textBox90 gira o quadro dentro de q/Q, que desfaz a fonte escolhida lá dentro: duas chamadas
     * seguidas com a mesma fonte precisam escolhê-la as duas vezes, senão a segunda sai na fonte anterior.
     */
    public function testTextoGiradoRepeteAFonteEmChamadasSeguidas()
    {
        $pdf = new DanfeRtcPdf();
        $pdf->addPage();
        $fonte = ['font' => 'Arial', 'size' => 8, 'style' => 'B'];
        $pdf->textBox90(10, 100, 40, 5, 'UM', $fonte, 'T', 'L', 0, '');
        $pdf->textBox90(20, 100, 40, 5, 'DOIS', $fonte, 'T', 'L', 0, '');

        $this->assertSame(2, preg_match_all('#/F\d+ 8\.00 Tf#', $pdf->pages[1]));
    }

    public function testSoADanfeRtcUsaODanfeRtcPdf()
    {
        $xml = file_get_contents(__DIR__ . '/fixtures/xml/nfe_rtc_minimo.xml');
        $rtc = new class ($xml) extends DanfeRtc {
            public function pdf()
            {
                return $this->pdf;
            }
        };
        $danfe = new class ($xml) extends Danfe {
            public function pdf()
            {
                return $this->pdf;
            }
        };
        // como o emissor-back (FORK.md, seção 1)
        foreach ([$rtc, $danfe] as $obj) {
            $obj->setDefaultFont('arial');
            $obj->printParameters('', 'A4', 6, 6);
            $obj->render();
        }

        $this->assertInstanceOf(DanfeRtcPdf::class, $rtc->pdf());
        $this->assertSame(Pdf::class, get_class($danfe->pdf()));
    }

    /**
     * @param Pdf $pdf
     * @param array $fonte
     * @return float[] x e y do texto, em pontos
     */
    private function posicaoDoTexto(Pdf $pdf, array $fonte)
    {
        $pdf->addPage();
        $pdf->textBox(10, 10, 40, 7, '6.917,56', $fonte, 'B', 'R', 1, '');
        preg_match('/BT ([\d.]+) ([\d.]+) Td/', $pdf->pages[1], $m);

        return [(float) $m[1], (float) $m[2]];
    }
}
