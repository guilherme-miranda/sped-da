<?php

namespace NFePHP\DA\Tests\CTe;

use NFePHP\DA\CTe\Dacte;
use NFePHP\DA\Tests\Utils;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class DacteTest extends TestCase
{
    /**
     * No CT-e Substituto (tpCTe = 3) o quadro de detalhamento deve se referir ao
     * CT-e substituido, e nao ao CT-e anulado, que e o caso do tpCTe = 2
     */
    public function test_detalhamento_do_cte_substituido(): void
    {
        $dacte = new Dacte(file_get_contents(TEST_FIXTURES . 'xml/cte_substituto.xml'));
        /* no fork o DACTE sai em branco sem printParameters() (ver FORK.md) */
        $dacte->setDefaultFont('arial');
        $dacte->printParameters('P', 'A4', 5, 6);
        $pdf = $dacte->render();

        $this->assertTrue(
            Utils::pdfContemTexto($pdf, 'DETALHAMENTO DO CT-E SUBSTITUÍDO'),
            'O quadro do CT-e substituido nao foi impresso'
        );
        $this->assertTrue(Utils::pdfContemTexto($pdf, 'CHAVE DO CT-E SUBSTITUÍDO'));
        $this->assertTrue(
            Utils::pdfContemTexto($pdf, '41260111111111000191570010000000001000000019'),
            'A chave do CT-e substituido nao foi impressa'
        );
        $this->assertFalse(
            Utils::pdfContemTexto($pdf, 'ANULADO'),
            'O CT-e Substituto foi impresso como CT-e de Anulacao'
        );
    }

    public function test_primeira_folha_do_cte_normal_traz_o_total_de_folhas(): void
    {
        $xml = str_replace(
            '<tpCTe>3<',
            '<tpCTe>0<',
            file_get_contents(TEST_FIXTURES . 'xml/cte_substituto.xml')
        );
        $nfe = '<infNFe><chave>41260111111111000191550010000000011000000011</chave></infNFe>';
        $comNFe = function (int $qtd) use ($xml, $nfe): string {
            return $this->textoDacte(preg_replace(
                '~<infDoc>.*</infDoc>~s',
                '<infDoc>' . str_repeat($nfe, $qtd) . '</infDoc>',
                $xml
            ));
        };

        /* cabem 24 documentos na primeira folha e 116 em cada uma das outras */
        $this->assertStringContainsString('1/1', $comNFe(24));
        $this->assertStringContainsString('1/2', $comNFe(25));
        $this->assertStringContainsString('1/3', $comNFe(141));
    }

    public function test_nfe_e_cte_anterior_dividem_as_mesmas_folhas(): void
    {
        $nfe = '4126011111111100019155001%09d1000000011';
        $cte = '4126012222222200019157001%09d1000000011';
        $infDoc = $docAnt = '';
        for ($i = 1; $i <= 36; $i++) {
            $infDoc .= '<infNFe><chave>' . sprintf($nfe, $i) . '</chave></infNFe>';
            $docAnt .= '<idDocAntEle><chCTe>' . sprintf($cte, $i) . '</chCTe></idDocAntEle>';
        }
        $xml = preg_replace(
            ['~<tpCTe>3<~', '~<infDoc>.*</infDoc>~s'],
            [
                '<tpCTe>0<',
                "<infDoc>{$infDoc}</infDoc><docAnt><emiDocAnt><idDocAnt>{$docAnt}</idDocAnt></emiDocAnt></docAnt>",
            ],
            file_get_contents(TEST_FIXTURES . 'xml/cte_substituto.xml')
        );
        $dacte = new Dacte($xml);
        $dacte->setDefaultFont('arial');
        $dacte->printParameters('P', 'A4', 5, 6);
        $folhas = (new Parser())->parseContent($dacte->render())->getPages();

        /* 24 documentos na primeira folha, somando os dois tipos, e o resto na segunda */
        $this->assertCount(2, $folhas);
        $primeira = $folhas[0]->getText();
        $segunda = $folhas[1]->getText();
        for ($i = 1; $i <= 36; $i++) {
            $this->assertSame($i <= 24 ? 1 : 0, substr_count($primeira, sprintf($nfe, $i)));
            $this->assertSame($i <= 24 ? 0 : 1, substr_count($segunda, sprintf($nfe, $i)));
            $this->assertSame(0, substr_count($primeira, sprintf($cte, $i)));
            $this->assertSame(1, substr_count($segunda, sprintf($cte, $i)));
        }
    }

    public function test_simplificado(): void
    {
        $texto = $this->textoDacte($this->xmlSimplificado());

        $this->assertStringContainsString('CTe Simplificado', $texto);
        $this->assertStringNotContainsString('ERRO5', $texto);
        $this->assertStringNotContainsString('ANULADO', $texto);
        $this->assertStringNotContainsString('PROTOCOLADO', $texto, 'O cteSimpProc nao foi reconhecido');
        $this->assertStringContainsString('TOMADOR UNICO LTDA', $texto);
        /* so o quadro do tomador existe no simplificado */
        foreach (['REMETENTE:', 'DESTINATÁRIO:', 'EXPEDIDOR:', 'RECEBEDOR:'] as $titulo) {
            $this->assertStringNotContainsString($titulo, $texto);
        }
        $this->assertStringContainsString('AVENIDA DO TOMADOR,20', $texto);
        /* total/vTPrest e total/vTRec, e nao o valor da primeira prestacao */
        $this->assertSame(3, substr_count($texto, '1.234,56'), 'Total do servico, valor a receber e BC do ICMS');
        /* componentes de mesmo nome somados: 690,00 + 290,00 + 224,56 */
        $this->assertStringContainsString('1.204,56', $texto);
        /* tpMed 02 e 05 */
        $this->assertStringContainsString('1.500,000', $texto);
        $this->assertStringContainsString('1.800,000', $texto);
        $this->assertStringContainsString('PRESTAÇÃO 1: BELO HORIZONTE - MG > SAO PAULO - SP', $texto);
        $this->assertStringContainsString('PRESTAÇÃO 2: CONTAGEM - MG > SAO PAULO - SP', $texto);
        $this->assertStringContainsString('PRESTAÇÃO 3: BELO HORIZONTE - MG > CAMPINAS - SP', $texto);
        $this->assertStringContainsString('VALOR DA PRESTAÇÃO: 234,56', $texto);
        $this->assertChavesImpressas($this->xmlSimplificado(), $texto);
    }

    public function test_simplificado_traz_o_papel_do_tomador_no_titulo(): void
    {
        $papeis = ['REMETENTE', 'EXPEDIDOR', 'RECEBEDOR', 'DESTINATÁRIO', 'TERCEIRO'];
        foreach ($papeis as $codigo => $papel) {
            $texto = $this->textoDacte(
                str_replace('<toma>4</toma>', "<toma>{$codigo}</toma>", $this->xmlSimplificado())
            );
            $this->assertStringContainsString("TOMADOR DO SERVIÇO ({$papel}):", $texto);
        }
    }

    public function test_simplificado_de_substituicao(): void
    {
        $chave = '31261299999999000191570010000011001000011002';
        $texto = $this->textoDacte(str_replace(
            ['<tpCTe>5<', '<imp>'],
            ['<tpCTe>6<', "<infCteSub><chCte>{$chave}</chCte></infCteSub><imp>"],
            $this->xmlSimplificado()
        ));

        $this->assertStringContainsString('Substituição CTe Simplificado', $texto);
        $this->assertStringContainsString(
            'CHAVE DO CT-E SUBSTITUÍDO: ' . trim(chunk_split($chave, 4, ' ')),
            $texto
        );
    }

    public function test_simplificado_imprime_todas_as_prestacoes_nas_folhas_adicionais(): void
    {
        $dets = '';
        for ($i = 1; $i <= 40; $i++) {
            /* da 1 a 3 documentos por prestacao, para a quebra de folha cair em pontos diferentes */
            $dets .= $this->det($i, 1 + $i % 3);
        }
        $xml = $this->trocaPrestacoes($dets);
        $texto = $this->textoDacte($xml);

        for ($i = 1; $i <= 40; $i++) {
            $this->assertStringContainsString("PRESTAÇÃO {$i}: ", $texto);
        }
        $this->assertChavesImpressas($xml, $texto);
        $this->assertStringContainsString('1/3', $texto);
        $this->assertStringContainsString('3/3', $texto);
    }

    public function test_simplificado_prestacao_que_passa_de_folha_repete_os_dados(): void
    {
        /* na primeira folha cabem 23 linhas: a da prestacao e 22 de documentos, com 2 em cada */
        $texto = $this->textoDacte($this->trocaPrestacoes($this->det(1, 44)));
        $this->assertStringNotContainsString('CONTINUAÇÃO', $texto);

        $xml = $this->trocaPrestacoes($this->det(1, 45));
        $texto = $this->textoDacte($xml);
        $this->assertStringContainsString('PRESTAÇÃO 1 (CONTINUAÇÃO): ', $texto);
        $this->assertChavesImpressas($xml, $texto);
    }

    public function test_simplificado_com_documentos_anteriores(): void
    {
        $cte = '31261299999999000191570010000000511000000510';
        $nfe = '31261211222333000181550010000000771000000772';
        $texto = $this->textoDacte($this->trocaPrestacoes(str_replace(
            '</det>',
            "<infDocAnt><chCTe>{$cte}</chCTe><tpPrest>2</tpPrest>"
                . "<infNFeTranspParcial><chNFe>{$nfe}</chNFe></infNFeTranspParcial></infDocAnt></det>",
            $this->det(1, 0)
        )));

        $this->assertStringContainsString($cte, $texto);
        $this->assertStringContainsString($nfe, $texto);
    }

    private function xmlSimplificado(): string
    {
        return file_get_contents(TEST_FIXTURES . 'xml/cte_simplificado.xml');
    }

    private function trocaPrestacoes(string $dets): string
    {
        return preg_replace('~<det .*</det>~s', $dets, $this->xmlSimplificado());
    }

    private function det(int $nItem, int $qtdNFe): string
    {
        $det = "<det nItem=\"{$nItem}\"><cMunIni>3106200</cMunIni><xMunIni>BELO HORIZONTE</xMunIni>"
            . '<cMunFim>3550308</cMunFim><xMunFim>SAO PAULO</xMunFim><vPrest>10.00</vPrest><vRec>10.00</vRec>';
        for ($i = 1; $i <= $qtdNFe; $i++) {
            $det .= sprintf('<infNFe><chNFe>3126121122233300018155%03d%09d1000000019</chNFe></infNFe>', $nItem, $i);
        }
        return $det . '</det>';
    }

    private function textoDacte(string $xml): string
    {
        $dacte = new Dacte($xml);
        $dacte->setDefaultFont('arial');
        $dacte->printParameters('P', 'A4', 5, 6);

        return (new Parser())->parseContent($dacte->render())->getText();
    }

    private function assertChavesImpressas(string $xml, string $texto): void
    {
        preg_match_all('~<chNFe>(\d{44})</chNFe>~', $xml, $chaves);
        $this->assertNotEmpty($chaves[1]);
        foreach ($chaves[1] as $chave) {
            $this->assertSame(1, substr_count($texto, $chave), "Chave {$chave}");
        }
    }
}
