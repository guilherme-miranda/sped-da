<?php

namespace NFePHP\DA\Tests\NFe;

use NFePHP\DA\NFe\Danfe;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class DanfeTest extends TestCase
{
    public function test_gerar_nfe_linha_continua(): void
    {
        $obj = new Danfe(file_get_contents(TEST_FIXTURES . 'xml/nfe.xml'));
        $obj->setUsarLinhaTracejadaSeparacaoItens(false);
        $pdf = $obj->render();
        file_put_contents(TEST_FIXTURES . 'pdf/nfe_linhas.pdf', $pdf);
        $this->assertIsString($pdf);
    }

    /**
     * Com descProdInfoLoteTxt desligado, $med não era lido: aviso de variável indefinida e o código ANVISA
     * do medicamento sumia, embora a opção só esconda lote e validade.
     */
    public function test_sem_lote_o_codigo_anvisa_continua(): void
    {
        $danfe = new Danfe(file_get_contents(TEST_FIXTURES . 'xml/nfe_rtc_extras.xml'));
        $danfe->descProdInfoLoteTxt = false;
        $danfe->setDefaultFont('arial');
        $danfe->printParameters('P', 'A4', 6, 6);
        $texto = (new Parser())->parseContent($danfe->render())->getText();

        // o número quebra para a linha de baixo na coluna da descrição
        $this->assertMatchesRegularExpression('/ANVISA:\s+1234567890123/', $texto);
        $this->assertStringNotContainsString('Lote:', $texto);
    }

    /**
     * Mais de 7 duplicatas imprimem uma linha de aviso, mas a estimativa reservava 12 mm por
     * grupo de 7: em paisagem o 15º item ia sozinho para a folha 2. A folha 1 usa a altura real.
     */
    public function test_paisagem_com_duplicatas_usa_a_altura_real_da_folha_1(): void
    {
        $xml = preg_replace(
            '#<tpImp>\d</tpImp>#',
            '<tpImp>2</tpImp>',
            file_get_contents(TEST_FIXTURES . 'xml/nfe_rtc_itens.xml')
        );
        preg_match('#<det nItem="1">.*?</det>#s', $xml, $item);
        $extras = '';
        for ($i = 7; $i <= 15; $i++) {
            $extras .= str_replace('nItem="1"', 'nItem="' . $i . '"', $item[0]);
        }
        $dups = '';
        for ($i = 1; $i <= 8; $i++) {
            $dups .= "<dup><nDup>00$i</nDup><dVenc>2026-12-0$i</dVenc><vDup>1.00</vDup></dup>";
        }
        $xml = preg_replace('#(<det nItem="6">.*?</det>)#s', '$1' . $extras, $xml);
        $xml = str_replace(
            '<pag>',
            '<cobr><fat><nFat>1</nFat><vOrig>8.00</vOrig><vDesc>0.00</vDesc><vLiq>8.00</vLiq></fat>'
                . $dups . '</cobr><pag>',
            $xml
        );

        // como o emissor-back (FORK.md, seção 1); orientação vazia segue o tpImp do XML
        $danfe = new Danfe($xml);
        $danfe->setDefaultFont('arial');
        $danfe->printParameters('', 'A4', 6, 6);
        $folhas = (new Parser())->parseContent($danfe->render())->getPages();

        $this->assertCount(1, $folhas);
        $this->assertSame(15, preg_match_all('/RTC TESTE CST/', $folhas[0]->getText()));
    }

    /**
     * O quadro do ISSQN é impresso depois da grade: a folha 1 reserva os 11 mm dele ao ajustar a
     * grade à altura real, e o quadro não invade os dados adicionais.
     */
    public function test_issqn_nao_invade_os_dados_adicionais_na_folha_1(): void
    {
        $xml = str_replace(
            '<ICMSTot>',
            '<ISSQNtot><vServ>100.00</vServ><vBC>100.00</vBC><vISS>5.00</vISS></ISSQNtot><ICMSTot>',
            file_get_contents(TEST_FIXTURES . 'xml/nfe.xml')
        );
        $danfe = new Danfe($xml);
        $danfe->setDefaultFont('arial');
        $danfe->printParameters('P', 'A4', 6, 6);
        $pdf = $danfe->render();

        // posição vertical (pontos, de baixo para cima) dos títulos, nos streams da folha 1
        $y = [];
        preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $streams);
        foreach ($streams[1] as $stream) {
            $conteudo = @gzuncompress($stream);
            if ($conteudo !== false && strpos($conteudo, 'DADOS ADICIONAIS') !== false) {
                preg_match('/BT [\d.]+ ([\d.]+) Td \(C.LCULO DO ISSQN\)/', $conteudo, $issqn);
                preg_match('/BT [\d.]+ ([\d.]+) Td \(DADOS ADICIONAIS\)/', $conteudo, $dados);
                $y = ['CÁLCULO DO ISSQN' => (float) $issqn[1], 'DADOS ADICIONAIS' => (float) $dados[1]];
                break;
            }
        }
        $this->assertCount(2, $y);
        // acima, no PDF, é y maior; o quadro (10 mm) termina antes do título dos dados adicionais
        $this->assertGreaterThan($y['DADOS ADICIONAIS'] + 10 * 72 / 25.4, $y['CÁLCULO DO ISSQN']);
    }

    /**
     * @dataProvider orientacoes
     */
    public function test_total_de_folhas_impresso_confere_em_nota_longa(string $orientacao): void
    {
        $xml = $this->comItens(file_get_contents(dirname(__DIR__, 2) . '/examples/nfe/fixtures/mod55-nfe.xml'), 150);
        $danfe = new Danfe($xml);
        $danfe->setDefaultFont('arial');
        $danfe->printParameters($orientacao, 'A4', 6, 6);
        $danfe->descProdInfoComplemento = true;

        $this->assertTotalDeFolhasConfere($danfe->render());
    }

    /**
     * Retrato com descrição curta: a altura do item muda e o total subestimado aparece em
     * 170 e 205 itens ("n/5" nas folhas 1 a 5 e "6/6" na última).
     *
     * @dataProvider quantidadesDeItens
     */
    public function test_total_de_folhas_confere_em_retrato_com_descricao_curta(int $n): void
    {
        $xml = $this->comItens(file_get_contents(TEST_FIXTURES . 'xml/nfe.xml'), $n);
        $i = 0;
        $xml = preg_replace_callback('#<xProd>[^<]*</xProd>#', function () use (&$i) {
            return sprintf('<xProd>ITEM%04d</xProd>', ++$i);
        }, $xml);
        $danfe = new Danfe($xml);
        $danfe->setDefaultFont('arial');
        $danfe->printParameters('P', 'A4', 6, 6);
        $danfe->descProdInfoComplemento = true;

        $this->assertTotalDeFolhasConfere($danfe->render());
    }

    public function quantidadesDeItens(): array
    {
        return ['170 itens' => [170], '205 itens' => [205]];
    }

    public function orientacoes(): array
    {
        return ['retrato' => ['P'], 'paisagem' => ['L']];
    }

    /**
     * Replica o primeiro item até a nota ter $n itens.
     */
    private function comItens($xml, $n)
    {
        $dom = new \DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->loadXML($xml);
        $dets = $dom->getElementsByTagName('det');
        $primeiro = $dets->item(0);
        $ultimo = $dets->item($dets->length - 1);
        while ($dom->getElementsByTagName('det')->length < $n) {
            $copia = $primeiro->cloneNode(true);
            $primeiro->parentNode->insertBefore($copia, $ultimo->nextSibling);
            $ultimo = $copia;
        }
        $i = 1;
        foreach ($dom->getElementsByTagName('det') as $det) {
            $det->setAttribute('nItem', (string) $i++);
        }

        return $dom->saveXML();
    }

    /**
     * Todas as folhas dizem "Folha n/total" com o mesmo total, igual ao número de folhas. A estimativa
     * do total não somava a altura do item que estourava a folha e subestimava notas longas.
     */
    private function assertTotalDeFolhasConfere($pdf)
    {
        $folhas = (new Parser())->parseContent($pdf)->getPages();
        $this->assertGreaterThan(2, count($folhas));
        foreach ($folhas as $i => $folha) {
            $this->assertSame(1, preg_match('#Folha (\d+)/(\d+)#', $folha->getText(), $m));
            $this->assertSame($i + 1, (int) $m[1]);
            $this->assertSame(count($folhas), (int) $m[2], 'total impresso na folha ' . ($i + 1));
        }
    }
}
