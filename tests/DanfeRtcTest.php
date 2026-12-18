<?php

namespace NFePHP\DA\Tests;

use NFePHP\DA\NFe\Danfe;
use NFePHP\DA\NFe\DanfeRtc;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class DanfeRtcTest extends TestCase
{
    public function testRenderDanfeRtc()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = $this->renderRtc($xml);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
    }

    public function testDanfeAtualContinuaRenderizando()
    {
        $xml = file_get_contents($this->fixture());
        $pdf = $this->renderDanfe($xml);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    /**
     * Simples Nacional: sem ICMS/IPI/IS no XML, o item mostra só IBS/CBS, com rótulo.
     */
    public function testItemSimplesMostraSoOQueExisteNoXml()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame([
            'bases' => ['IBS / CBS 10,00'],
            'aliquotas' => ['CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00%'],
            'valores' => ['CBS 0,09 / IBS UF 0,01', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
    }

    /**
     * Com gRed a alíquota impressa é a efetiva (NT 2026.010, item 4.3).
     */
    public function testItemComReducaoMostraAliquotaEfetiva()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame(
            ['CBS 0,36% / IBS UF 0,04%', 'IBS MUN 0,00%'],
            $danfe->tributos(4)['aliquotas']
        );
    }

    /**
     * pAliqEfet é 3v2-4: a alíquota efetiva sai com até 4 casas, sem arredondar.
     */
    public function testAliquotaEfetivaComQuatroCasas()
    {
        $danfe = $this->danfe('nfe_rtc_aliquota_quatro_casas.xml');

        $this->assertSame(
            ['CBS 0,3575% / IBS UF 0,0423%', 'IBS MUN 0,00%'],
            $danfe->tributos(4)['aliquotas']
        );
    }

    /**
     * O par divide a coluna ao meio e só entra na linha se cada metade comportar rótulo, pontos e valor em 6 pt.
     */
    public function testParesDeAliquotaCabemNaColuna()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame(
            ['ICMS 12,00% / CBS 0,36%', 'IBS UF 0,04% / IBS MUN 0,00%'],
            $danfe->tributos(1)['aliquotas']
        );
    }

    /**
     * Alíquota ad rem (R$ por unidade) e retenção são largas: o par não cabe na metade e vai um por linha.
     */
    public function testParQueNaoCabeNaColunaVaiUmPorLinha()
    {
        $danfe = $this->danfe('nfe_rtc_mono_adrem.xml');

        $aliquotas = $danfe->tributos(0)['aliquotas'];
        $this->assertContains('CBS RET R$ 1,0530/L', $aliquotas);
        $this->assertContains('IBS RET R$ 0,1170/L', $aliquotas);
    }

    /**
     * O modelo da NT não tem a coluna do código, que o MOC não deixa suprimir: vai no início da descrição.
     */
    public function testCodigoDoProdutoNaDescricao()
    {
        $pdf = $this->renderRtc(file_get_contents($this->fixture('nfe_rtc_itens.xml')));

        $this->assertStringContainsString('1564 - RTC TESTE CST000', (new Parser())->parseContent($pdf)->getText());
    }

    /**
     * Imune (CST 410) não tem gIBSCBS: nada impresso e nenhuma linha reservada.
     */
    public function testItemImuneNaoOcupaLinhasDeTributo()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame(['bases' => [], 'aliquotas' => [], 'valores' => []], $danfe->tributos(2));
    }

    /**
     * Seis itens cabem numa folha: a faixa só cresce com o que o item tem.
     */
    public function testNotaDeSeisItensCabeEmUmaFolha()
    {
        $pdf = $this->renderRtc(file_get_contents($this->fixture('nfe_rtc_itens.xml')));

        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    /**
     * Regime normal: ICMS e IPI entram nos pares do modelo (ICMS/CBS, IBS UF/IPI, IBS MUN/IS).
     */
    public function testItemRegimeNormalSegueOsParesDoModelo()
    {
        $danfe = $this->danfe('nfe_rtc_regime_normal.xml');

        $this->assertSame([
            'bases' => ['ICMS 10,00', 'IBS / CBS 10,00', 'IPI 10,00'],
            'aliquotas' => ['ICMS 20,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 10,00%', 'IBS MUN 0,00%'],
            'valores' => ['ICMS 2,00 / CBS 0,09', 'IBS UF 0,01 / IPI 1,00', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
    }

    /**
     * Monofasia ad valorem (CST 620): base, alíquotas e valores vêm de gIBSCBSMono,
     * e os totais vão para o bloco IBS/CBS/IS (NT 2026.010, item 4.1).
     */
    public function testMonofasiaNoItemENoBlocoIbsCbs()
    {
        $danfe = $this->danfe('nfe_rtc_mono.xml');

        $this->assertSame([
            'bases' => ['MONO 620,00'],
            'aliquotas' => ['CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00%'],
            'valores' => ['CBS 5,58 / IBS UF 0,62', 'IBS MUN 0,00'],
        ], $danfe->tributos(0));
        // a linha sai inteira, com 0,00 nas caixas da retenção, cuja tag existe com zero
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '0,62'],
            ['VALOR DA CBS MONOFÁSICA', '5,58'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '0,00'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '0,00'],
        ], $danfe->mono());
        $this->assertSame([], $danfe->icms());
    }

    /**
     * Retido anteriormente: o XML só traz o valor retido, sem base nem alíquota.
     * gMono zerado nos totais não abre a linha da monofasia.
     */
    public function testMonofasiaRetidaAnteriormente()
    {
        $danfe = $this->danfe('nfe_rtc_mono_ret.xml');

        $this->assertSame([
            'bases' => [],
            'aliquotas' => [],
            'valores' => ['CBS RET ANT 2,15', 'IBS RET ANT 0,24'],
        ], $danfe->tributos(0));
        $this->assertSame([], $danfe->mono());
    }

    /**
     * Monofasia ad rem (combustíveis): base em quantidade e alíquota em R$ por unidade.
     * O par que não cabe na coluna nem em 5 pt vai um por linha.
     */
    public function testMonofasiaAdRem()
    {
        $danfe = $this->danfe('nfe_rtc_mono_adrem.xml');

        $this->assertSame([
            'bases' => ['MONO 1.000 L', 'RET 500 L'],
            'aliquotas' => ['CBS R$ 1,0530/L', 'IBS R$ 0,1170/L', 'CBS RET R$ 1,0530/L', 'IBS RET R$ 0,1170/L'],
            'valores' => [
                'CBS 1.053,00 / IBS 117,00',
                'CBS RET 526,50 / IBS RET 58,50',
                'CBS RET ANT 90,00',
                'IBS RET ANT 10,00',
            ],
        ], $danfe->tributos(0));
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '117,00'],
            ['VALOR DA CBS MONOFÁSICA', '1.053,00'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '58,50'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '526,50'],
        ], $danfe->mono());
    }

    /**
     * Nota com todos os quadros: ICMS ST, FCP, DIFAL, IPI, IS, ISSQN, monofasia de ICMS e
     * de IBS/CBS com retenção, fatura, transporte e volumes, numa folha.
     */
    public function testNotaCompletaPreencheOsCamposCondicionados()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame([
            [
                ['VALOR DO FCP', '2,40'],
                ['VALOR DO FCP RETIDO POR ST', '3,36'],
                ['VALOR DO DIFAL NA UF DE DESTINO', '42,00'],
                ['VALOR DO FCP NA UF DE DESTINO', '10,50'],
            ],
            [
                ['BC DO ICMS MONOFÁSICO', '1.000'],
                ['VALOR DO ICMS MONOFÁSICO', '1.120,00'],
                ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', '500'],
                ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO', '560,00'],
            ],
        ], $danfe->icms());
        $this->assertSame([
            ['VALOR DO IBS MONOFÁSICO', '6,00'],
            ['VALOR DA CBS MONOFÁSICA', '54,00'],
            ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', '3,00'],
            ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', '27,00'],
        ], $danfe->mono());
        $this->assertSame([
            'bases' => ['ICMS 525,00', 'IBS / CBS 500,00', 'IS 500,00', 'IPI 500,00'],
            'aliquotas' => ['ICMS 12,00% / CBS 0,90%', 'IBS UF 0,10% / IPI 10,00%', 'IBS MUN 0,00% / IS 5,00%'],
            'valores' => ['ICMS 63,00 / CBS 4,50', 'IBS UF 0,50 / IPI 50,00', 'IBS MUN 0,00 / IS 25,00'],
        ], $danfe->tributos(0));
        $this->assertSame([
            'bases' => ['MONO 6.000,00', 'RET 3.000,00'],
            'aliquotas' => ['CBS 0,90% / IBS UF 0,10%', 'IBS MUN 0,00% / CBS RET 0,90%', 'IBS RET 0,10%'],
            'valores' => ['CBS 54,00 / IBS UF 6,00', 'IBS MUN 0,00 / CBS RET 27,00', 'IBS RET 3,00'],
        ], $danfe->tributos(2));

        // com os pares de alíquota em uma linha a nota completa fecha em uma folha
        $pdf = $this->renderRtc(file_get_contents($this->fixture('nfe_rtc_completa.xml')));
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    /**
     * Paisagem (tpImp=2, leiaute alternativo da NT): os quadros não cabem com os itens na folha 1;
     * a grade vai inteira para a folha 2, sem nada desenhado por cima, e o ISSQN vem antes do transportador.
     */
    public function testPaisagemComTodosOsQuadrosLevaOsItensParaAFolhaSeguinte()
    {
        // sem a linha dos dados da fatura (`fat`), que ocupa mais uma linha na folha 1
        $pdf = $this->renderRtc($this->semFat($this->paisagem('nfe_rtc_completa.xml')));
        $folhas = (new Parser())->parseContent($pdf)->getPages();

        $this->assertCount(2, $folhas);
        $folha1 = $folhas[0]->getText();
        $this->assertStringNotContainsString('DADOS DOS PRODUTOS', $folha1);
        $this->assertLessThan(strpos($folha1, 'TRANSPORTADOR'), strpos($folha1, 'CÁLCULO DO ISSQN'));
        $this->assertStringContainsString('SERVICO DE INSTALACAO', $folhas[1]->getText());
    }

    /**
     * Paisagem: a grade da folha 1 desce até os dados adicionais e os itens que não cabem seguem
     * para a folha 2, sem perder nem repetir nenhum.
     */
    public function testPaisagemAproveitaAFolhaUm()
    {
        // margem padrão e sem o texto da fatura (padrão do upstream), que é o que o teste mede
        $xml = $this->comItens($this->paisagem('nfe_rtc_itens.xml'), 14);
        $i = 0;
        $xml = preg_replace_callback('#<xProd>[^<]*</xProd>#', function () use (&$i) {
            return sprintf('<xProd>ITEM%04d</xProd>', ++$i);
        }, $xml);
        $folhas = (new Parser())->parseContent($this->renderRtc($xml, 2, false))->getPages();

        $this->assertCount(2, $folhas);
        $this->assertStringContainsString('ITEM0001', $folhas[0]->getText());
        $this->assertStringContainsString('ITEM0014', $folhas[1]->getText());
        $texto = $folhas[0]->getText() . $folhas[1]->getText();
        for ($n = 1; $n <= 14; $n++) {
            $this->assertSame(1, substr_count($texto, sprintf('ITEM%04d', $n)), 'item ' . $n);
        }
    }

    /**
     * Mais de 7 duplicatas viram uma linha de aviso, mas a Danfe reserva 12 mm por grupo de 7:
     * a folha 1 usa a altura que sobra de fato, sem mandar o item sozinho para a folha 2.
     */
    public function testPaisagemComDuplicatasUsaAAlturaQueSobra()
    {
        $dups = '';
        for ($i = 1; $i <= 8; $i++) {
            $dups .= "<dup><nDup>00$i</nDup><dVenc>2026-12-0$i</dVenc><vDup>1.00</vDup></dup>";
        }
        $xml = str_replace(
            '<pag>',
            '<cobr><fat><nFat>1</nFat><vOrig>8.00</vOrig><vDesc>0.00</vDesc><vLiq>8.00</vLiq></fat>'
                . $dups . '</cobr><pag>',
            $this->paisagem('nfe_rtc_mono.xml')
        );
        $folhas = (new Parser())->parseContent($this->renderRtc($xml))->getPages();

        $this->assertCount(1, $folhas);
        $this->assertStringContainsString('RTC TESTE MONO01', $folhas[0]->getText());
    }

    /**
     * infAdProd longo (lista de IMEIs) quebra em linhas mantendo os 5 pt, em vez de encolher
     * a fonte até caber numa linha só.
     */
    public function testInfAdProdLongoQuebraEmLinhas()
    {
        $imeis = [];
        for ($i = 10; $i <= 23; $i++) {
            $imeis[] = '3512345000000' . $i;
        }
        $xml = preg_replace(
            '#<vItem>#',
            '<infAdProd>' . implode('; ', $imeis) . '</infAdProd><vItem>',
            file_get_contents($this->fixture('nfe_rtc_itens.xml')),
            1
        );
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getText();

        $linhas = array_values(array_filter(explode("\n", $texto), function ($linha) {
            return strpos($linha, '35123450000') !== false;
        }));
        $this->assertGreaterThan(1, count($linhas));
        $this->assertStringContainsString('351234500000010', $linhas[0]);
        $this->assertStringNotContainsString('351234500000023', $linhas[0]);
    }

    /**
     * Canhoto do modelo da NT: texto de recebimento (com emissão, valor total e destinatário, como na Danfe),
     * data, assinatura e o bloco NF-e / número / série, no topo em retrato e na lateral em paisagem.
     *
     * @dataProvider orientacoes
     */
    public function testCanhotoSegueOModeloDaNt($tpImp)
    {
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_completa.xml'));
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();

        foreach ([
            'RECEBEMOS DE EMPRESA EXEMPLO LTDA OS PRODUTOS/SERVIÇOS CONSTANTES DA NOTA FISCAL ELETRÔNICA',
            'INDICADA AO',
            'EMISSÃO: 03/11/2026 VALOR TOTAL: R$ 6.917,56',
            'CLIENTE EXEMPLO LTDA - AVENIDA CLIENTE, 200 BOA VIAGEM Recife-PE',
            'DATA DE RECEBIMENTO',
            'IDENTIFICAÇÃO E ASSINATURA DO RECEBEDOR',
            'Nº 000.789.700',
            'SÉRIE 001',
        ] as $trecho) {
            $this->assertStringContainsString($trecho, $texto);
        }
    }

    /**
     * Nota de entrada: quem entrega é o remetente (dest) e o destinatário do canhoto é o emitente,
     * com o endereço dele.
     */
    public function testCanhotoDaNotaDeEntradaTrocaAsPontas()
    {
        $xml = str_replace('<tpNF>1</tpNF>', '<tpNF>0</tpNF>', $this->xml('nfe_rtc_completa.xml'));
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();

        $this->assertStringContainsString('RECEBEMOS DE CLIENTE EXEMPLO LTDA OS PRODUTOS', $texto);
        $this->assertStringContainsString(
            'EMPRESA EXEMPLO LTDA - RUA EXEMPLO, 100 CENTRO Sao Miguel dos Campos-AL',
            $texto
        );
    }

    /**
     * Cabeçalho do modelo: sem o título do emitente, com a IE do substituto e a IM só no ISSQN.
     */
    public function testCabecalhoSegueOModeloDaNt()
    {
        $texto = $this->textoDaFolha1('nfe_rtc_minimo.xml');

        $this->assertStringNotContainsString('IDENTIFICAÇÃO DO EMITENTE', $texto);
        $this->assertStringContainsString('INSCRIÇÃO ESTADUAL DO SUBSTITUTO TRIBUTÁRIO', $texto);
        $this->assertStringContainsString('SÉRIE 001   FOLHA 1/1', $texto);
        $this->assertStringContainsString('0 - ENTRADA    1 - SAÍDA', $texto);
        $this->assertStringNotContainsString('INSCRIÇÃO MUNICIPAL', $texto);
        $this->assertStringNotContainsString('Fone', $texto);
        $this->assertStringContainsString('Fone: (82)0000-0000', $this->textoDaFolha1('nfe_rtc_completa.xml'));
        $this->assertStringContainsString('INSCRIÇÃO MUNICIPAL', $this->textoDaFolha1('nfe_rtc_completa.xml'));
    }

    /**
     * Rótulos e ordem dos blocos do modelo, no retrato e na paisagem ("OUTRAS DESPESAS ACESSÓRIAS").
     */
    public function testRotulosDosBlocosSeguemOModelo()
    {
        $texto = $this->textoDaFolha1('nfe_rtc_completa.xml');

        $anterior = -1;
        foreach ([
            'DESTINATÁRIO / REMETENTE', 'DATA DE ENTRADA / SAÍDA', 'HORA DE SAÍDA', 'FATURA / DUPLICATAS',
            'TOTAL DOS PRODUTOS E TOTAL DA NOTA', 'VALOR TOTAL DOS PRODUTOS', 'TOTAL DO ICMS / IPI',
            'BASE DE CÁLCULO DO ICMS ST', 'VALOR DO IPI', 'TOTAL DO IBS / CBS / IS', 'CÁLCULO DO ISSQN',
            'TRANSPORTADOR / VOLUMES TRANSPORTADOS', 'FRETE POR CONTA', 'DADOS DOS PRODUTOS / SERVIÇOS',
        ] as $rotulo) {
            $pos = strpos($texto, $rotulo);
            $this->assertNotFalse($pos, $rotulo);
            $this->assertGreaterThan($anterior, $pos, $rotulo);
            $anterior = $pos;
        }
        $this->assertStringContainsString('OUTRAS DESPESAS', $texto);
        $this->assertStringNotContainsString('OUTRAS DESPESAS ACESSÓRIAS', $texto);
        $this->assertStringContainsString(
            'OUTRAS DESPESAS ACESSÓRIAS',
            (new Parser())->parseContent($this->renderRtc($this->paisagem('nfe_rtc_completa.xml')))->getText()
        );
    }

    /**
     * Transportador: modFrete pelo texto do modelo e pesos em kg; a NT deixa suprimir o quadro
     * sem dados de transporte (item 4.4), mas frete por conta do destinatário é dado a mostrar.
     */
    public function testTransportadorSoApareceComDadosDeTransporte()
    {
        $completa = $this->textoDaFolha1('nfe_rtc_completa.xml');
        $this->assertStringContainsString('0 - Remetente', $completa);
        $this->assertStringContainsString('1.300,750 kg', $completa);
        $this->assertStringContainsString('1.250,500 kg', $completa);

        $this->assertStringNotContainsString('TRANSPORTADOR', $this->textoDaFolha1('nfe_rtc_minimo.xml'));

        $xml = str_replace('<modFrete>9</modFrete>', '<modFrete>1</modFrete>', $this->xml('nfe_rtc_minimo.xml'));
        $this->assertStringContainsString('<modFrete>1</modFrete>', $xml);
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();
        $this->assertStringContainsString('1 - Destinatário', $texto);
    }

    /**
     * O QR Code só sai com infNFeSupl/qrCode; sem ele os dados adicionais ocupam a largura toda.
     */
    public function testQrCodeSoComOQrCodeNoXml()
    {
        $com = $this->renderRtc($this->xml('nfe_rtc_extras.xml'));
        $sem = $this->renderRtc($this->xml('nfe_rtc_completa.xml'));

        $this->assertStringContainsString('QR CODE', (new Parser())->parseContent($com)->getText());
        $this->assertStringNotContainsString('QR CODE', (new Parser())->parseContent($sem)->getText());
        $this->assertSame(1, preg_match_all('#/Subtype\s*/Image#', $com));
        $this->assertSame(0, preg_match_all('#/Subtype\s*/Image#', $sem));
    }

    /**
     * O que a Danfe imprime e o modelo da NT não mostra continua: locais de retirada e entrega,
     * medicamento e lote, unidade tributável, veículo novo e a contingência.
     */
    public function testCamposForaDoModeloContinuam()
    {
        $danfe = $this->parametros(new DanfeRtc($this->xml('nfe_rtc_extras.xml')));
        $danfe->descProdInfoComplemento = true;
        $texto = (new Parser())->parseContent($danfe->render())->getText();

        foreach ([
            'INFORMAÇÕES DO LOCAL DE RETIRADA', 'INFORMAÇÕES DO LOCAL DE ENTREGA', 'DEPOSITO CENTRAL LTDA',
            'OBRA DO CLIENTE LTDA', 'RUA DO DEPOSITO, 77 - GALPAO 3',
            'ANVISA:', '1234567890123', 'Lote:', 'L-2026-11', 'CX',
            'CHASSI: 9C2HC1420FR000123', 'CONTINGÊNCIA FSDA', 'Justificativa: Falha de comunicacao',
            'DADOS DA NF-E', 'INFORMACAO AO FISCO DE EXEMPLO',
        ] as $trecho) {
            $this->assertStringContainsString($trecho, $texto);
        }
        // contingência: a chave adicional (35 dígitos + DV) no lugar do protocolo
        $this->assertSame(1, preg_match('#\d{4}( \d{4}){8} \d{4}#', $texto));
    }

    /**
     * Sem duplicatas e com exibirTextoFatura (padrão do fork) sai o quadro PAGAMENTO, como na Danfe: formas de
     * pagamento e valores; a forma 90 (sem pagamento) não sai, e só ela não abre o quadro.
     */
    public function testPagamentoSemDuplicatas()
    {
        $xml = $this->comPagamento([['01', '6917.56']]);
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();

        $this->assertStringNotContainsString('FATURA / DUPLICATAS', $texto);
        $this->assertStringContainsString('PAGAMENTO', $texto);
        $this->assertStringContainsString('FORMA DE PAGAMENTO', $texto);
        $this->assertStringContainsString('Dinheiro', $texto);
        $this->assertStringContainsString('6.917,56', $texto);
    }

    public function testPagamentoComVariasFormasSemAForma90()
    {
        $xml = $this->comPagamento([['01', '100.00'], ['17', '200.00'], ['90', '0.00'], ['99', '5.50']]);
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();

        $this->assertSame(3, substr_count($texto, 'FORMA DE PAGAMENTO'));
        foreach (['Dinheiro', 'PIX Dinâmico', 'Outros', '5,50'] as $trecho) {
            $this->assertStringContainsString($trecho, $texto);
        }
        $this->assertStringNotContainsString('Sem pagamento', $texto);
    }

    public function testSoFormaDePagamento90NaoImprimeNada()
    {
        $texto = (new Parser())->parseContent($this->renderRtc($this->comPagamento([['90', '0.00']])))
            ->getPages()[0]->getText();

        $this->assertStringNotContainsString('PAGAMENTO', $texto);
        $this->assertStringNotContainsString('FATURA', $texto);
    }

    public function testComDuplicatasNaoHaQuadroDePagamento()
    {
        $texto = $this->textoDaFolha1('nfe_rtc_completa.xml');

        $this->assertStringContainsString('FATURA / DUPLICATAS', $texto);
        $this->assertStringNotContainsString('PAGAMENTO', $texto);
    }

    public function testComExibirTextoFaturaDesligadoNaoHaQuadroDePagamento()
    {
        $xml = $this->comPagamento([['01', '6917.56']]);
        $texto = (new Parser())->parseContent($this->renderRtc($xml, 6, false))->getPages()[0]->getText();

        $this->assertStringNotContainsString('PAGAMENTO', $texto);
    }

    /**
     * Só `fat`, sem duplicatas: a linha dos dados da fatura e, logo depois, o quadro PAGAMENTO.
     */
    public function testSoFatComPagamento()
    {
        $xml = preg_replace('#<dup>.*</dup>#s', '', $this->xml('nfe_rtc_completa.xml'));
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();

        $this->assertLessThan(strpos($texto, 'FORMA DE PAGAMENTO'), strpos($texto, 'VALOR ORIGINAL'));
        $this->assertStringContainsString('Boleto', $texto);
    }

    /**
     * Número do XML é formatado pela string, sem float: não perde dígito, não vira notação científica e as casas
     * configuradas arredondam meio para cima, como o number_format da Danfe.
     */
    public function testNumerosSaemDaStringDoXml()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame('9.999.999.999.999,9900', $danfe->decimal('9999999999999.99', 4));
        $this->assertSame('99.999.999.999,9999', $danfe->decimal('99999999999.9999', 4));
        $this->assertSame('100.000.000.000,00', $danfe->decimal('99999999999.9999', 2));
        $this->assertSame('1.000,00', $danfe->decimal('999.995', 2));
        $this->assertSame('0,99', $danfe->decimal('0.994', 2));
        $this->assertSame('0,00', $danfe->decimal('0', 2));
        $this->assertSame('1.234,50', $danfe->decimal('1234.5', 2));
        $this->assertSame('10000000000000000', $danfe->soma('5000000000000000', '5000000000000000'));
        $this->assertSame('4.25', $danfe->soma('1.5', '2.75'));
    }

    public function testQuantidadeDeVolumesGrandeNaoViraNotacaoCientifica()
    {
        $xml = str_replace(
            '<vol><qVol>3</qVol>',
            '<vol><qVol>5000000000000000</qVol></vol><vol><qVol>5000000000000000</qVol>',
            $this->xml('nfe_rtc_completa.xml')
        );
        $volumes = $this->danfe('', $xml)->volumes();

        $this->assertSame('10000000000000000', $volumes['quantidade']);
        $this->assertSame('1.250,500 kg', $volumes['pesoLiquido']);
    }

    /**
     * O infAdProd do schema vai até 500 caracteres: sai inteiro, e o corte não parte um caractere UTF-8.
     */
    public function testInfAdProdComAcentoNaPosicao500SaiInteiro()
    {
        $texto = str_repeat('A', 498) . 'ÚÉ';
        $xml = preg_replace(
            '#<infAdProd>[^<]*</infAdProd>#',
            '<infAdProd>' . $texto . '</infAdProd>',
            $this->xml('nfe_rtc_completa.xml')
        );
        $info = $this->danfe('', $xml)->infoDoItem(0);

        $this->assertSame(1, preg_match('//u', $info), 'UTF-8 válido');
        $this->assertStringContainsString('AÚÉ', $info);
        $this->assertSame(500, mb_strlen(trim($info), 'UTF-8'));
    }

    public function testEnderecoSoComAsPartesQueExistem()
    {
        $dom = new \DOMDocument();
        $dom->loadXML('<e><xLgr>RUA A</xLgr><nro></nro><xCpl></xCpl></e>');
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $this->assertSame('RUA A', $danfe->endereco($dom->documentElement));
        $dom->loadXML('<e><xLgr>RUA A</xLgr><nro>10</nro><xCpl>SALA 2</xCpl></e>');
        $this->assertSame('RUA A, 10 - SALA 2', $danfe->endereco($dom->documentElement));
        $dom->loadXML('<e><xLgr>RUA A</xLgr><xCpl>SALA 2</xCpl></e>');
        $this->assertSame('RUA A - SALA 2', $danfe->endereco($dom->documentElement));
        $this->assertStringNotContainsString(' - -', $danfe->enderecoDoEmitente());
        $this->assertStringNotContainsString(', ,', $danfe->enderecoDoEmitente());
    }

    /**
     * A linha do endereço do emitente que não cabe quebra em 7 pt, como as outras, em vez de encolher sozinha.
     */
    public function testEnderecoDoEmitenteTodoNaMesmaFonte()
    {
        $xml = preg_replace(
            '#<enderEmit>.*?</enderEmit>#s',
            '<enderEmit><xLgr>Avenida Santos Dumont</xLgr><nro>770</nro><xCpl>QUADRA35 LOTE 26</xCpl>'
            . '<xBairro>Jundiai</xBairro><cMun>5201108</cMun><xMun>Anapolis</xMun><UF>GO</UF>'
            . '<CEP>75113185</CEP><fone>6294456572</fone></enderEmit>',
            $this->xml('nfe_rtc_completa.xml')
        );
        $danfe = $this->danfe('', $xml);

        $this->assertSame([7], array_values($danfe->tamanhosDoEndereco(40)));
    }

    /**
     * Rótulo, pontos e valor cabem na coluna (os pontos somem se for preciso); se nem assim cabem, o valor desce
     * para a linha de baixo, à direita, e o item cresce.
     */
    public function testLinhaPontilhadaQueNaoCabeDesceOValor()
    {
        $danfe = $this->danfe('nfe_rtc_completa.xml');

        $folgada = $danfe->pontilhada(40, 'DESC', '2.345.678,91');
        $this->assertSame(1, $folgada['rows']);
        $this->assertGreaterThan(0, $folgada['pontos']);
        $justa = $danfe->pontilhada(17.5, 'DESC', '2.345,67');
        $this->assertSame(1, $justa['rows']);
        $estreita = $danfe->pontilhada(15, 'DESC', '2.345.678,91');
        $this->assertSame(2, $estreita['rows']);
        $this->assertSame(0, $estreita['pontos']);
    }

    /**
     * Texto de dado do XML encolhe até 5 pt e daí quebra em linhas: nenhuma fonte menor que 5 pt (fora os textos
     * fixos do cabeçalho), e todo o texto sai.
     *
     * @dataProvider orientacoes
     */
    public function testDadosLongosNaoEncolhemAbaixoDe5pt($tpImp)
    {
        $longo = 'Q0043A WELLINGTON MARMORARIA COMERCIO MONTEIRO INDUSTRIA EQ0043Z';
        $dom = new \DOMDocument();
        $dom->loadXML(
            preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_completa.xml'))
        );
        foreach (['emit' => ['xNome', 'xLgr', 'xBairro', 'xMun'], 'enderDest' => ['xLgr', 'xCpl', 'xBairro'],
            'transporta' => ['xNome', 'xEnder', 'xMun']] as $pai => $tags) {
            $no = $dom->getElementsByTagName($pai)->item(0);
            foreach ($tags as $tag) {
                $campo = $no->getElementsByTagName($tag)->item(0);
                if (!$campo) {
                    $campo = $dom->createElement($tag);
                    $no->appendChild($campo);
                }
                $campo->nodeValue = $longo;
            }
        }
        $danfe = $this->renderizado($dom->saveXML());
        $tamanhos = [];
        foreach ($danfe->paginas() as $pagina) {
            preg_match_all('#/F\d+ ([\d.]+) Tf#', $pagina, $m);
            $tamanhos = array_merge($tamanhos, array_map('floatval', $m[1]));
        }
        // 4 e 4,5 pt: "Consulte a autenticidade..." e o subtítulo do DANFE, textos fixos aprovados
        $abaixo = array_diff(array_filter($tamanhos, function ($t) {
            return $t < 5;
        }), [4.0, 4.5]);

        $this->assertSame([], array_values(array_unique($abaixo)));
        $texto = (new Parser())->parseContent($danfe->render())->getPages()[0]->getText();
        $this->assertGreaterThanOrEqual(3, substr_count(str_replace(["\n", ' '], '', $texto), 'EQ0043Z'));
    }

    /**
     * Mais de 12 formas de pagamento (sem duplicatas): aviso no lugar da grade, com o texto e o estilo do aviso
     * das duplicatas.
     */
    public function testMaisDe12FormasDePagamentoMostraAviso()
    {
        $formas = array_fill(0, 13, ['01', '10.00']);
        $pdf = $this->renderRtc($this->comPagamento($formas));
        $texto = (new Parser())->parseContent($pdf)->getPages()[0]->getText();

        $this->assertStringContainsString('PAGAMENTO', $texto);
        $this->assertStringContainsString('Existem mais de 12 formas de pagamento registradas', $texto);
        $this->assertStringNotContainsString('FORMA DE PAGAMENTO', $texto);
        $doze = (new Parser())->parseContent($this->renderRtc($this->comPagamento(array_slice($formas, 0, 12))))
            ->getPages()[0]->getText();
        $this->assertStringNotContainsString('Existem mais de', $doze);
        $this->assertSame(12, substr_count($doze, 'Dinheiro'));
    }

    private function comPagamento(array $formas)
    {
        $pag = '';
        foreach ($formas as $forma) {
            $pag .= '<detPag><tPag>' . $forma[0] . '</tPag><vPag>' . $forma[1] . '</vPag></detPag>';
        }
        $xml = preg_replace('#<cobr>.*?</cobr>#s', '', $this->xml('nfe_rtc_completa.xml'));

        return preg_replace('#<pag>.*?</pag>#s', '<pag>' . $pag . '</pag>', $xml);
    }

    /**
     * Tipo de regime de apuração do IBS e da CBS (facultativo, sem tag publicada): sem a informação a caixa não
     * é desenhada e o CRT ocupa a linha toda; com ela (ponto único `tipoRegimeApuracao()`), a linha se divide.
     */
    public function testRegimeDeApuracaoSoSaiComAInformacao()
    {
        $sem = (new Parser())->parseContent($this->renderRtc($this->xml('nfe_rtc_minimo.xml')))->getText();
        $this->assertStringContainsString('CÓDIGO DO REGIME TRIBUTÁRIO', $sem);
        $this->assertStringNotContainsString('TIPO DE REGIME', $sem);

        $com = new class ($this->xml('nfe_rtc_minimo.xml')) extends DanfeRtc {
            protected function tipoRegimeApuracao()
            {
                return '1 - REGIME GERAL';
            }
        };
        $texto = (new Parser())->parseContent($this->parametros($com)->render())->getText();
        $this->assertStringContainsString('TIPO DE REGIME DE APURAÇÃO DO IBS E DA CBS', $texto);
        $this->assertStringContainsString('1 - REGIME GERAL', $texto);
    }


    /**
     * Fatura em grade do modelo: fatura/duplicata, vencimento e valor, três duplicatas por linha.
     */
    public function testFaturaEmGradeDeTresPorLinha()
    {
        $texto = $this->textoDaFolha1('nfe_rtc_completa.xml');

        $this->assertStringNotContainsString('Boleto', $texto);
        $this->assertSame(3, substr_count($texto, 'FATURA/DUPLICATA'));
        $this->assertSame(3, substr_count($texto, 'VENCIMENTO'));
        $this->assertStringContainsString('03/12/2026', $texto);
        $this->assertStringContainsString('2.305,85', $texto);
    }

    /**
     * A logo do emitente continua aceita nos quatro alinhamentos, em retrato e paisagem.
     *
     * @dataProvider alinhamentosDaLogo
     */
    public function testLogoDoEmitente($alinhamento, $tpImp)
    {
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_completa.xml'));
        $danfe = $this->parametros(new DanfeRtc($xml));
        $danfe->logoParameters(__DIR__ . '/../examples/images/logo.jpeg', $alinhamento);
        $pdf = $danfe->render();

        $this->assertSame(1, preg_match_all('#/Subtype\s*/Image#', $pdf));
        $this->assertStringContainsString('DANFE', (new Parser())->parseContent($pdf)->getPages()[0]->getText());
    }

    public function alinhamentosDaLogo()
    {
        $casos = [];
        foreach (['L', 'C', 'R', 'F'] as $alinhamento) {
            $casos['logo ' . $alinhamento . ' retrato'] = [$alinhamento, 1];
            $casos['logo ' . $alinhamento . ' paisagem'] = [$alinhamento, 2];
        }

        return $casos;
    }

    /**
     * Item com veículo novo, infAdProd longo e unidade tributável: nenhum item se perde nem se repete e
     * o total de folhas confere, em retrato e paisagem.
     *
     * @dataProvider orientacoes
     */
    public function testPaginacaoComVeiculoNovoEInfAdProdLongo($tpImp)
    {
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_extras.xml'));
        $xml = $this->comItens($xml, 23);
        $i = 0;
        $xml = preg_replace_callback('#<xProd>[^<]*</xProd>#', function () use (&$i) {
            return sprintf('<xProd>ITEM%04d</xProd>', ++$i);
        }, $xml);
        $xml = preg_replace('#<vItem>#', '<infAdProd>' . str_repeat('IMEI 3512345000000 ', 14) . '</infAdProd><vItem>', $xml);

        $pdf = $this->renderRtc($xml);
        $folhas = (new Parser())->parseContent($pdf)->getPages();
        $this->assertGreaterThan(2, count($folhas));
        $texto = '';
        foreach ($folhas as $n => $folha) {
            $texto .= $folha->getText();
            $this->assertSame(1, preg_match('#FOLHA (\d+)/(\d+)#', $folha->getText(), $m));
            $this->assertSame([$n + 1, count($folhas)], [(int) $m[1], (int) $m[2]]);
        }
        for ($n = 1; $n <= 23; $n++) {
            $this->assertSame(1, substr_count($texto, sprintf('ITEM%04d', $n)), 'item ' . $n);
        }
    }

    /**
     * Colunas que o modelo mostra alinhadas saem na mesma posição nas linhas do bloco do destinatário:
     * data de emissão, de entrada/saída e hora de saída; e CNPJ/CPF e inscrição estadual.
     */
    public function testColunasDoDestinatarioAlinhadas()
    {
        $textos = $this->textosDaFolha($this->renderizado($this->xml('nfe_rtc_completa.xml')), 1);
        $x = function ($rotulo, $ocorrencia = 0) use ($textos) {
            $rotulo = mb_convert_encoding($rotulo, 'Windows-1252', 'UTF-8');
            $achados = array_values(array_filter($textos, function ($t) use ($rotulo) {
                return $t[2] === $rotulo;
            }));

            return $achados[$ocorrencia][0];
        };

        $this->assertEqualsWithDelta($x('DATA DE EMISSÃO'), $x('DATA DE ENTRADA / SAÍDA'), 0.001);
        $this->assertEqualsWithDelta($x('DATA DE EMISSÃO'), $x('HORA DE SAÍDA'), 0.001);
        $this->assertEqualsWithDelta($x('CNPJ / CPF', 1), $x('INSCRIÇÃO ESTADUAL', 1), 0.001);
    }

    /**
     * Número da duplicata vazio ou zero fica em branco: nada de numerar a duplicata.
     */
    public function testNumeroDeDuplicataVazioOuZeroFicaEmBranco()
    {
        $xml = preg_replace('#<nDup>\d+</nDup>#', '<nDup>0</nDup>', $this->xml('nfe_rtc_completa.xml'));
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $xml);
        $textos = array_column($this->textosDaFolha($this->renderizado($xml), 1), 2);

        $this->assertNotContains('0', $textos);
        $this->assertNotContains('2', $textos);
        $this->assertContains('03/12/2026', $textos);
    }

    /**
     * A linha entre as colunas da grade segue setUsarLinhaTracejadaSeparacaoItens.
     */
    public function testLinhaTracejadaSeparaAsColunasDaGrade()
    {
        $xml = $this->xml('nfe_rtc_itens.xml');
        $solida = $this->renderizado($xml)->paginas()[1];
        $danfe = $this->renderizado($xml, function ($d) {
            $d->setUsarLinhaTracejadaSeparacaoItens(true);
        });

        $this->assertStringNotContainsString('0.588 0.588 0.588 RG', $solida);
        $this->assertStringContainsString('0.588 0.588 0.588 RG', $danfe->paginas()[1]);
    }

    /**
     * MOC 7.0, Anexo II, 3.5: a folha 1 leva todos os quadros e os dados adicionais; o que não cabe das informações
     * complementares continua depois dos itens, em "DADOS ADICIONAIS (CONTINUAÇÃO)", sem sair da caixa nem da folha.
     */
    public function testInfCplQueNaoCabeContinuaDepoisDosItens()
    {
        $xml = $this->semFat($this->paisagem('nfe_rtc_completa.xml'));
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $xml);
        $xml = preg_replace('#<infCpl>.*?</infCpl>#', '<infCpl>' . str_repeat('TEXTO LONGO DO CONTRIBUINTE. ', 140) . '</infCpl>', $xml);
        $danfe = $this->renderizado($this->comItens($xml, 4));
        $folhas = $danfe->paginas();

        $this->assertGreaterThan(1, count($folhas));
        $this->assertSame([], $this->folhasComAdicionaisSobrepostos($danfe));
        $this->assertSame([], $this->textoForaDaFolha($danfe, 17));
        $this->assertStringContainsString('(DADOS ADICIONAIS)', $folhas[1]);
        $ultima = array_column($this->textosDaFolha($danfe, count($folhas)), 2);
        $continuacao = array_values(array_filter($ultima, function ($texto) {
            return strpos($texto, 'DADOS ADICIONAIS') === 0;
        }));
        $this->assertCount(1, $continuacao);
        $this->assertStringContainsString('CONTINUA', $continuacao[0]);
        $this->assertFolhasPosterioresSoTemItensEContinuacao($danfe);
    }

    /**
     * Fallback, só em paisagem com tudo ligado (retirada, entrega, ISSQN, transportador, linhas condicionadas...):
     * os quadros que nem com o menor quadro de dados adicionais cabem na folha 1 abrem a folha 2. Nada some,
     * nada sai da folha, e os dados adicionais continuam na folha 1.
     */
    public function testFallbackDePaisagemCheiaNaoPerdeNemSobrepoeNada()
    {
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $this->paisagem('nfe_rtc_extras.xml'));
        $danfe = $this->renderizado($xml);
        $folhas = $danfe->paginas();

        $this->assertSame([], $this->textoForaDaFolha($danfe, 17));
        $this->assertSame([], $this->folhasComAdicionaisSobrepostos($danfe));
        $this->assertStringContainsString('(DADOS ADICIONAIS)', $folhas[1]);
        $this->assertStringNotContainsString('(TRANSPORTADOR / VOLUMES TRANSPORTADOS)', $folhas[1]);
        $this->assertStringContainsString('(TRANSPORTADOR / VOLUMES TRANSPORTADOS)', $folhas[2]);
        $texto = (new Parser())->parseContent($danfe->render())->getText();
        foreach (['1001 - PRODUTO TRIBUTADO INTEGRAL', '1004 - SERVICO DE INSTALACAO'] as $item) {
            $this->assertSame(1, substr_count($texto, $item));
        }
    }

    /**
     * A marca d'água (homologação, cancelada) é desenhada no fim de cada folha, depois dos fundos cinza
     * das faixas, com transparência: aparece inteira, e o que há sob as letras continua legível.
     *
     * @dataProvider notasComMarcaDagua
     */
    public function testMarcaDaguaVemDepoisDosFundosCinzaEmTodasAsFolhas($xml, $tpImp, $itens)
    {
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $xml);
        $xml = $itens > 0 ? $this->comItens($xml, $itens) : $xml;
        $folhas = $this->renderizado($xml)->paginas();

        $this->assertGreaterThan($itens > 0 ? 1 : 0, count($folhas));
        foreach ($folhas as $n => $folha) {
            $marca = strpos($folha, '(SEM VALOR FISCAL)');
            $this->assertNotFalse($marca, 'marca na folha ' . $n);
            $this->assertGreaterThan(strrpos($folha, ' re B'), $marca, 'fundo cinza depois da marca na folha ' . $n);
            $this->assertGreaterThan(strrpos($folha, ' re f'), $marca);
            $this->assertMatchesRegularExpression('#/GS1 gs\n.*\(SEM VALOR FISCAL\).*?/GS2 gs#s', $folha);
        }
        $this->assertStringContainsString('/ExtGState', $this->renderRtc($xml));
    }

    public function notasComMarcaDagua()
    {
        $nota = file_get_contents(__DIR__ . '/fixtures/xml/nfe_rtc_itens.xml');
        $cancelada = file_get_contents(__DIR__ . '/../examples/nfe/fixtures/cancelada_55_new.xml');

        return [
            'homologação retrato' => [$nota, 1, 0],
            'homologação paisagem' => [$nota, 2, 0],
            'homologação retrato, várias folhas' => [$nota, 1, 60],
            'homologação paisagem, várias folhas' => [$nota, 2, 60],
            'cancelada retrato' => [$cancelada, 1, 0],
        ];
    }

    /**
     * Retirada, entrega, linhas condicionadas, seis duplicatas e infCpl enorme em paisagem: nenhuma folha cabia
     * item e a paginação não terminava (folhas em branco até estourar a memória). Agora toda folha de itens leva
     * ao menos um item, e o total impresso confere.
     *
     * @dataProvider orientacoes
     */
    public function testPaginacaoTerminaComTudoNaFolhaUm($tpImp)
    {
        $dups = '';
        for ($i = 1; $i <= 6; $i++) {
            $dups .= "<dup><nDup>00$i</nDup><dVenc>2026-12-0$i</dVenc><vDup>1.00</vDup></dup>";
        }
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_extras.xml'));
        $xml = preg_replace('#<dup>.*</dup>#s', $dups, $xml);
        $xml = preg_replace('#<infCpl>.*?</infCpl>#', '<infCpl>' . str_repeat('TEXTO LONGO DO CONTRIBUINTE. ', 120) . '</infCpl>', $xml);
        $folhas = $this->renderizado($this->comItens($xml, 12))->paginas();

        $this->assertLessThan(12, count($folhas));
        $this->assertTotalDeFolhasConfere($this->renderRtc($this->comItens($xml, 12)));
    }

    /**
     * Os dados adicionais ficam sempre na folha 1, mesmo em nota de muitas folhas: não há reserva de espaço
     * nas folhas seguintes, que levam só itens.
     */
    public function testDadosAdicionaisSoNaFolhaUmEFolhasSeguintesSoComItens()
    {
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $this->xml('nfe_rtc_completa.xml'));
        $danfe = $this->renderizado($this->comItens($xml, 40));
        $folhas = $danfe->paginas();

        $this->assertStringContainsString('(DADOS ADICIONAIS)', $folhas[1]);
        for ($n = 2; $n <= count($folhas); $n++) {
            $this->assertStringNotContainsString('(DADOS ADICIONAIS)', $folhas[$n]);
        }
        $this->assertFolhasPosterioresSoTemItensEContinuacao($danfe);
    }

    /**
     * infCpl longo nunca sai da caixa nem da página: até 80 mm em 7 ou 6 pt; passando disso, folhas próprias de
     * dados adicionais, que continuam o texto em 6 pt. Nada se perde.
     *
     * @dataProvider tamanhosDeInfCpl
     */
    public function testInfCplLongoFicaDentroDaCaixaEDaFolha($tamanho, $tpImp)
    {
        $palavras = '';
        for ($i = 1; $palavras === '' || strlen($palavras) < $tamanho; $i++) {
            $palavras .= sprintf('PALAVRA%04d ', $i);
        }
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_completa.xml'));
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $xml);
        $xml = preg_replace('#<infCpl>.*?</infCpl>#', '<infCpl>' . trim($palavras) . '</infCpl>', $xml);
        $danfe = $this->renderizado($xml);
        $folhas = $danfe->paginas();

        $this->assertSame([], $this->textoForaDaFolha($danfe, 17), 'texto abaixo da margem de 6 mm');
        $this->assertSame([], $this->folhasComAdicionaisSobrepostos($danfe));
        $texto = '';
        foreach (array_keys($folhas) as $n) {
            foreach ($this->textosDaFolha($danfe, $n) as $t) {
                $texto .= ' ' . $t[2];
            }
        }
        $this->assertSame(
            substr_count($palavras, 'PALAVRA'),
            substr_count($texto, 'PALAVRA'),
            'todas as palavras do infCpl saem'
        );
        // fonte legível: informações complementares em 7 ou 6 pt
        $this->assertGreaterThanOrEqual(6, $danfe->tamanhoDoTextoAdicional());
    }

    public function tamanhosDeInfCpl()
    {
        $casos = [];
        foreach ([1500, 3000, 5000, 9000] as $tamanho) {
            $casos['infCpl ' . $tamanho . ' retrato'] = [$tamanho, 1];
            $casos['infCpl ' . $tamanho . ' paisagem'] = [$tamanho, 2];
        }

        return $casos;
    }

    /**
     * `<vol/>` vazio e volume só com pesos 0.000 (o que o emissor grava) não são dados de transporte.
     */
    public function testVolumeVazioOuComPesosZeradosNaoMostraOTransportador()
    {
        $base = $this->xml('nfe_rtc_minimo.xml');
        $semVolume = str_replace('<modFrete>9</modFrete>', '<modFrete>9</modFrete><vol/>', $base);
        $zerado = str_replace('<modFrete>9</modFrete>', '<modFrete>9</modFrete><vol><pesoL>0.000</pesoL><pesoB>0.000</pesoB></vol>', $base);
        $comPeso = str_replace('<modFrete>9</modFrete>', '<modFrete>9</modFrete><vol><qVol>2</qVol><pesoB>1.500</pesoB></vol>', $base);

        $this->assertStringContainsString('<modFrete>9</modFrete>', $base);
        $this->assertStringNotContainsString('TRANSPORTADOR', (new Parser())->parseContent($this->renderRtc($semVolume))->getText());
        $this->assertStringNotContainsString('TRANSPORTADOR', (new Parser())->parseContent($this->renderRtc($zerado))->getText());
        $this->assertStringContainsString('TRANSPORTADOR', (new Parser())->parseContent($this->renderRtc($comPeso))->getText());
    }

    /**
     * Simples Nacional (CRT 1 ou 4): o rótulo do ICMS é CSOSN, o valor continua origem/CSOSN.
     */
    public function testRotuloCsosnNoSimples()
    {
        $simples = $this->textoDaFolha1('nfe_rtc_itens.xml');
        $normal = $this->textoDaFolha1('nfe_rtc_regime_normal.xml');

        $this->assertStringContainsString('CSOSN / CFOP', $simples);
        $this->assertStringContainsString('CSOSN', $simples);
        $this->assertStringContainsString('0/102', $simples);
        $this->assertStringNotContainsString('CSOSN', $normal);
        $this->assertStringContainsString('CST / CFOP', $normal);
    }

    /**
     * MOC 7.0, Anexo II, 3.5, em retrato: a folha 1 leva todos os quadros e os dados adicionais, e as folhas
     * adicionais, só itens e a continuação das informações complementares.
     *
     * @dataProvider notasParaOMoc
     */
    public function testFolhasAdicionaisSoTemItensEContinuacao($nota, $itens, $tamanhoInfCpl)
    {
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $this->semFat($this->xml($nota)));
        if ($tamanhoInfCpl > 0) {
            $xml = preg_replace('#<infCpl>.*?</infCpl>#', '<infCpl>' . str_repeat('INFORMACAO COMPLEMENTAR. ', (int) ($tamanhoInfCpl / 25)) . '</infCpl>', $xml);
        }
        $danfe = $this->renderizado($this->comItens($xml, $itens));

        $this->assertGreaterThan(1, count($danfe->paginas()));
        $this->assertFolhasPosterioresSoTemItensEContinuacao($danfe);
        $this->assertSame([], $this->folhasComAdicionaisSobrepostos($danfe));
        $this->assertSame([], $this->textoForaDaFolha($danfe, 17));
    }

    public function notasParaOMoc()
    {
        return [
            'completa, 40 itens' => ['nfe_rtc_completa.xml', 40, 0],
            'completa, infCpl de 5000' => ['nfe_rtc_completa.xml', 6, 5000],
            'extras, infCpl de 3000 e 25 itens' => ['nfe_rtc_extras.xml', 25, 3000],
        ];
    }

    /**
     * Quadro de fatura (MOC 7.0, Anexo II, 3.3.2): com `fat` e `dup`, a linha dos dados da fatura vem antes da grade.
     */
    public function testFaturaComFatEDuplicatas()
    {
        $texto = $this->textoDaFolha1('nfe_rtc_completa.xml');

        $this->assertStringContainsString('FATURA / DUPLICATAS', $texto);
        $this->assertLessThan(strpos($texto, 'FATURA/DUPLICATA'), strpos($texto, 'VALOR ORIGINAL'));
        foreach (['VALOR ORIGINAL', 'VALOR LÍQUIDO', '789700', '03/12/2026'] as $trecho) {
            $this->assertStringContainsString($trecho, $texto);
        }
    }

    public function testFaturaSoComFatSaiSoALinhaDosDados()
    {
        $xml = preg_replace('#<dup>.*</dup>#s', '', $this->xml('nfe_rtc_completa.xml'));
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText();

        $this->assertStringContainsString('FATURA / DUPLICATAS', $texto);
        $this->assertStringContainsString('VALOR ORIGINAL', $texto);
        $this->assertStringNotContainsString('VENCIMENTO', $texto);
    }

    public function testSemFatNemDuplicatasNaoHaQuadroDeFatura()
    {
        $xml = preg_replace('#<cobr>.*?</cobr>#s', '', $this->xml('nfe_rtc_completa.xml'));

        $this->assertStringNotContainsString(
            'FATURA',
            (new Parser())->parseContent($this->renderRtc($xml))->getPages()[0]->getText()
        );
    }

    /**
     * Canhoto suprimido (NT 2026.010, item 4.4; MOC 3.3.1): em retrato o conteúdo sobe, em paisagem a largura útil
     * é a da folha; a paginação continua correta e a nota não ocupa mais folhas.
     *
     * @dataProvider orientacoes
     */
    public function testSemCanhoto($tpImp)
    {
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->xml('nfe_rtc_completa.xml'));
        $xml = preg_replace('#<tpAmb>2</tpAmb>#', '<tpAmb>1</tpAmb>', $this->comItens($xml, 30));
        $com = $this->renderizado($xml);
        $sem = $this->renderizado($xml, function ($danfe) {
            $danfe->setExibirCanhoto(false);
        });
        $posicao = function ($danfe, $rotulo) {
            $rotulo = mb_convert_encoding($rotulo, 'Windows-1252', 'UTF-8');

            return array_values(array_filter($this->textosDaFolha($danfe, 1), function ($t) use ($rotulo) {
                return $t[2] === $rotulo;
            }))[0];
        };

        $textoSem = (new Parser())->parseContent($sem->render())->getText();
        $this->assertStringNotContainsString('RECEBEMOS DE', $textoSem);
        $this->assertStringNotContainsString('DATA DE RECEBIMENTO', $textoSem);
        $this->assertStringContainsString('RECEBEMOS DE', (new Parser())->parseContent($com->render())->getText());
        if ($tpImp === 1) {
            // o cabeçalho sobe: o título DANFE fica mais alto (y maior) na folha
            $this->assertGreaterThan($posicao($com, 'DANFE')[1], $posicao($sem, 'DANFE')[1]);
        } else {
            // a largura útil cresce: a última coluna do destinatário começa mais à direita
            $this->assertGreaterThan($posicao($com, 'DATA DE EMISSÃO')[0], $posicao($sem, 'DATA DE EMISSÃO')[0]);
        }
        $this->assertLessThanOrEqual(count($com->paginas()), count($sem->paginas()));
        $this->assertSame([], $this->folhasComAdicionaisSobrepostos($sem));
        $this->assertSame([], $this->textoForaDaFolha($sem, 17));
        $this->assertTotalDeFolhasConfere($this->parametros($this->danfeSemCanhoto($xml))->render());
    }

    private function danfeSemCanhoto($xml)
    {
        $danfe = new DanfeRtc($xml);
        $danfe->setExibirCanhoto(false);

        return $danfe;
    }

    /**
     * O quadro PAGAMENTO fecha na largura do bloco com 1, 2, 3 ou 4 formas: grade fixa de três pares por linha, e
     * os pares que faltam na última linha saem como caixas vazias, com borda.
     *
     * @dataProvider quantidadesDeFormas
     */
    public function testGradeDePagamentoFechaNaLarguraDoBloco($n)
    {
        $formas = array_slice([['01', '10.00'], ['02', '20.00'], ['03', '30.00'], ['04', '40.00']], 0, $n);
        $linhas = $this->linhasDaGrade($this->comPagamento($formas), 'PAGAMENTO');

        $this->assertCount((int) ceil($n / 3), $linhas);
        foreach ($linhas as $caixas) {
            $this->assertCount(6, $caixas, 'três pares de duas caixas por linha');
            $this->assertEqualsWithDelta(6, $caixas[0][0], 0.001);
            $this->assertEqualsWithDelta(198, array_sum(array_column($caixas, 2)), 0.001);
        }
        $vazias = array_filter(array_merge(...array_values($linhas)), function ($c) {
            return $c[3] === '';
        });
        $this->assertCount(2 * (3 * (int) ceil($n / 3) - $n), $vazias);
    }

    public function quantidadesDeFormas()
    {
        return [[1], [2], [3], [4]];
    }

    /**
     * A grade de duplicatas fecha do mesmo jeito com 1, 2 ou 4 duplicatas.
     *
     * @dataProvider quantidadesDeDuplicatas
     */
    public function testGradeDeDuplicatasFechaNaLarguraDoBloco($n)
    {
        $dups = '';
        for ($i = 1; $i <= $n; $i++) {
            $dups .= "<dup><nDup>00$i</nDup><dVenc>2026-12-0$i</dVenc><vDup>1.00</vDup></dup>";
        }
        $xml = preg_replace('#<dup>.*</dup>#s', $dups, $this->xml('nfe_rtc_completa.xml'));
        $linhas = array_filter($this->linhasDaGrade($xml, 'FATURA / DUPLICATAS'), function ($caixas) {
            return count($caixas) === 9;
        });

        $this->assertCount((int) ceil($n / 3), $linhas);
        foreach ($linhas as $caixas) {
            $this->assertEqualsWithDelta(198, array_sum(array_column($caixas, 2)), 0.001);
        }
    }

    public function quantidadesDeDuplicatas()
    {
        return [[1], [2], [4]];
    }

    /**
     * A caixa DESCONTO da linha da fatura só existe se a tag vDesc existe; sem ela a linha tem três caixas
     * e fecha na largura do bloco.
     */
    public function testFaturaSoTemDescontoSeAtagExiste()
    {
        $com = $this->xml('nfe_rtc_completa.xml');
        $sem = preg_replace('#(<fat>.*?)<vDesc>[^<]*</vDesc>(.*?</fat>)#s', '$1$2', $com);

        $this->assertContains('DESCONTO', array_column($this->textosDaFolha($this->renderizado($com), 1), 2));
        $textos = array_column($this->textosDaFolha($this->renderizado($sem), 1), 2);
        $i = array_search('FATURA', $textos);
        $this->assertSame('VALOR ORIGINAL', $textos[$i + 2]);
        $this->assertSame(mb_convert_encoding('VALOR LÍQUIDO', 'Windows-1252', 'UTF-8'), $textos[$i + 4]);
        $this->assertNotContains('DESCONTO', array_slice($textos, $i, 5));
    }

    /**
     * O modelo da NT não tem desconto no item: o vDesc do item só entra no DESCONTO do total da nota.
     */
    public function testItemNaoImprimeDesconto()
    {
        $xml = $this->xml('nfe_rtc_completa.xml');
        $this->assertStringContainsString('<vDesc>20.00</vDesc>', $xml);

        $textos = array_column($this->textosDaFolha($this->renderizado($xml), 1), 2);
        $this->assertNotContains('DESC', $textos);
        $this->assertContains('DESCONTO', $textos);
    }

    /**
     * Caixas do quadro de título $titulo, agrupadas por linha (y): [x, y, largura, rótulo].
     */
    private function linhasDaGrade($xml, $titulo)
    {
        $danfe = new class ($xml) extends DanfeRtc {
            public $gravadas = [];
            private $faixa = '';

            protected function canhoto($x, $y)
            {
                // cada montagem recomeça na folha 1: fica só a última
                $this->gravadas = [];

                return parent::canhoto($x, $y);
            }

            protected function caixa($x, $y, $w, $h, $titulo, $valor, $estilo = '')
            {
                $this->gravadas[] = [round($x, 3), (string) round($y, 3), $w, $titulo, $this->faixa];
                parent::caixa($x, $y, $w, $h, $titulo, $valor, $estilo);
            }

            protected function tituloBloco($x, $y, $w, $texto)
            {
                $this->faixa = $texto;

                return parent::tituloBloco($x, $y, $w, $texto);
            }
        };
        $this->parametros($danfe)->render();
        $linhas = [];
        foreach ($danfe->gravadas as $caixa) {
            if ($caixa[4] === $titulo) {
                $linhas[$caixa[1]][] = $caixa;
            }
        }

        return $linhas;
    }

    /**
     * Rodapé do item e unidade sem colchetes: "NCM x / cClassTrib y", só o que existe, e "UN".
     */
    public function testRodapeEUnidadeSemColchetes()
    {
        $texto = $this->textoDaFolha1('nfe_rtc_completa.xml');

        $this->assertStringContainsString('NCM 22030000 / cClassTrib 000001', $texto);
        $this->assertStringNotContainsString('[', $texto);
        $this->assertStringNotContainsString(']', $texto);
        $semClasse = $this->danfe('', preg_replace('#<cClassTrib>[^<]*</cClassTrib>#', '', $this->xml('nfe_rtc_minimo.xml')));
        $this->assertSame('NCM 12345678', $semClasse->rodape(0));
    }

    /**
     * Os pontos entre rótulo e valor do item saem em cinza mais claro (185) que o do rótulo (125).
     */
    public function testPontosDoItemEmCinzaMaisClaro()
    {
        $folha = $this->renderizado($this->xml('nfe_rtc_completa.xml'))->paginas()[1];

        $this->assertMatchesRegularExpression('#q 0\\.725 0\\.725 0\\.725 rg BT [\\d. ]+ Td \\(\\.{3,}\\) Tj#', $folha);
        // o rótulo continua no cinza de 125 (0,490)
        $this->assertMatchesRegularExpression('#q 0\\.490 0\\.490 0\\.490 rg BT [\\d. ]+ Td \\(ICMS\\) Tj#', $folha);
    }

    /**
     * Colunas da grade nas proporções do modelo (retrato: pág. 8; paisagem: pág. 9); a CST / CFOP cresce o
     * necessário para caber "CFOP..5102" e "CSOSN....0/101" sem encolher a fonte, e o resto sai de VALOR DOS TRIBUTOS.
     */
    public function testColunasDaGradeSeguemOModelo()
    {
        $retrato = $this->danfe('nfe_rtc_regime_normal.xml')->colunas(198);
        $simples = $this->danfe('nfe_rtc_itens.xml')->colunas(198);
        $paisagem = $this->danfe('', preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>2</tpImp>', $this->xml('nfe_rtc_regime_normal.xml')))
            ->colunas(263);

        // descrição, CST / CFOP, QTD, UNIT e TOTAL seguem o modelo; ALÍQUOTAS e VALOR pedem o que os pares de 6 pt pedem
        $esperado = [0.21, 0.0705, 0.075, 0.087, 0.087];
        foreach ($esperado as $i => $fracao) {
            $this->assertEqualsWithDelta($fracao, $retrato[$i] / 198, 0.003, 'coluna ' . $i);
        }
        $this->assertEqualsWithDelta(198, array_sum($retrato), 0.001);
        $this->assertEqualsWithDelta(0.18, $retrato[6] / 198, 0.01, 'alíquotas');
        $this->assertGreaterThan($retrato[7] - 0.5, $retrato[6], 'alíquotas pedem mais que os valores');
        $this->assertGreaterThan(0.12, $retrato[5] / 198, 'bases cabem "IBS / CBS" + 9.999.999,99');
        $this->assertGreaterThan($retrato[1] + 1.5, $simples[1], 'CSOSN pede mais que CST');
        $this->assertEqualsWithDelta(198, array_sum($simples), 0.001);
        $this->assertEqualsWithDelta(0.323, $paisagem[0] / 263, 0.003);
        $this->assertEqualsWithDelta(263, array_sum($paisagem), 0.001);
        $this->assertGreaterThan(0.13, $paisagem[6] / 263, 'alíquotas da paisagem comportam os pares');
    }

    private function paisagem($nome)
    {
        return preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>2</tpImp>', file_get_contents($this->fixture($nome)));
    }

    /**
     * A coluna "CST / CFOP" leva origem/CST do ICMS, como na Danfe; o CST do IBS/CBS não entra.
     * Regime normal: CST. Simples Nacional: CSOSN.
     */
    public function testColunaCstImprimeOrigemECstDoIcmsNoRegimeNormal()
    {
        $danfe = $this->danfe('nfe_rtc_regime_normal.xml');

        $this->assertSame('0/00', $danfe->cst(0));
        $this->assertStringContainsString('0/00', $this->textoDaFolha1('nfe_rtc_regime_normal.xml'));
    }

    public function testColunaCstImprimeOrigemECsosnNoSimples()
    {
        $danfe = $this->danfe('nfe_rtc_itens.xml');

        $this->assertSame('0/102', $danfe->cst(0));
        $this->assertStringContainsString('0/102', $this->textoDaFolha1('nfe_rtc_itens.xml'));
    }

    /**
     * Sem o grupo IBSCBS no item o CST do ICMS continua impresso; sem ICMS a célula fica vazia.
     */
    public function testColunaCstSemGrupoIbsCbs()
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_regime_normal.xml'));
        $semIbsCbs = preg_replace('#<IBSCBS>.*?</IBSCBS>#s', '', $xml);
        $this->assertNotSame($xml, $semIbsCbs);
        $this->assertStringNotContainsString('<IBSCBS>', $semIbsCbs);

        $this->assertSame('0/00', $this->danfe('', $semIbsCbs)->cst(0));
        $this->assertSame('0/102', $this->danfe('', $semIbsCbs)->cst(1));

        $semIcms = preg_replace('#<ICMS>.*?</ICMS>#s', '', $semIbsCbs, 1);
        $this->assertSame('', $this->danfe('', $semIcms)->cst(0));
    }

    public function testRotuloDoCrtEmMaiusculasComoNoModeloDaNt()
    {
        $danfe = $this->danfe('nfe_rtc_minimo.xml');

        $this->assertSame('3 - REGIME NORMAL', $danfe->crt('3'));
        $this->assertSame('1 - SIMPLES NACIONAL', $danfe->crt('1'));
        $this->assertSame('2 - SIMPLES NACIONAL - EXCESSO', $danfe->crt('2'));
        $this->assertSame('4 - SIMPLES NACIONAL - MEI', $danfe->crt('4'));
        $this->assertStringContainsString('3 - REGIME NORMAL', $this->textoDaFolha1('nfe_rtc_minimo.xml'));
    }

    private function textoDaFolha1($nome)
    {
        $pdf = $this->renderRtc(file_get_contents($this->fixture($nome)));

        return (new Parser())->parseContent($pdf)->getPages()[0]->getText();
    }

    /**
     * Linha condicionada por inteiro e em posição fixa: nota só com FCP abre a linha FCP/DIFAL com as quatro
     * caixas do modelo (a do FCP na primeira, sem esticar); tag ausente fica em branco e a presente com zero
     * imprime 0,00.
     */
    public function testNotaSoComFcpAbreALinhaComQuatroCaixasFixas()
    {
        $xml = str_replace('<vFCP>0.00</vFCP>', '<vFCP>1.50</vFCP>', $this->xml('nfe_rtc_minimo.xml'));
        $danfe = $this->danfe('', $xml);

        $this->assertSame([[
            ['VALOR DO FCP', '1,50'],
            ['VALOR DO FCP RETIDO POR ST', '0,00'],
            ['VALOR DO DIFAL NA UF DE DESTINO', ''],
            ['VALOR DO FCP NA UF DE DESTINO', ''],
        ]], $danfe->icms());
        $this->assertSame([0.25, 0.224, 0.25, null], $danfe->fracoes($danfe->linhasIcms()[0]));
        $textos = $this->textosDaFolha($this->renderizado($xml), 1);
        $x = function ($rotulo) use ($textos) {
            $rotulo = mb_convert_encoding($rotulo, 'Windows-1252', 'UTF-8');

            return array_values(array_filter($textos, function ($t) use ($rotulo) {
                return $t[2] === $rotulo;
            }))[0][0];
        };
        // o FCP fica na primeira coluna do bloco, sob a base de cálculo do ICMS
        $this->assertEqualsWithDelta($x('BASE DE CÁLCULO DO ICMS'), $x('VALOR DO FCP'), 0.001);
        $this->assertGreaterThan($x('VALOR DO FCP'), $x('VALOR DO FCP RETIDO POR ST'));
    }

    public function testNotaSoComIcmsMonofasicoAbreSoAQuelaLinha()
    {
        $xml = str_replace(
            '<vProd>20.00</vProd>',
            '<qBCMono>10.0000</qBCMono><vICMSMono>5.00</vICMSMono><vProd>20.00</vProd>',
            $this->xml('nfe_rtc_minimo.xml')
        );
        $icms = $this->danfe('', $xml)->icms();
        $texto = (new Parser())->parseContent($this->renderRtc($xml))->getText();

        $this->assertCount(1, $icms);
        $this->assertSame(['BC DO ICMS MONOFÁSICO', '10'], $icms[0][0]);
        $this->assertSame(['VALOR DO ICMS MONOFÁSICO', '5,00'], $icms[0][1]);
        $this->assertSame(['BC DO ICMS MONOFÁSICO POR RETENÇÃO', ''], $icms[0][2]);
        $this->assertStringContainsString('BC DO ICMS MONOFÁSICO', $texto);
        $this->assertStringNotContainsString('VALOR DO FCP', $texto);
    }

    public function testNotaSemNadaCondicionadoNaoAbreNenhumaLinha()
    {
        $danfe = $this->danfe('nfe_rtc_minimo.xml');
        $texto = $this->textoDaFolha1('nfe_rtc_minimo.xml');

        $this->assertSame([], $danfe->icms());
        $this->assertSame([], $danfe->mono());
        foreach (['FCP', 'DIFAL', 'MONOF', 'IMPOSTO DE IMPORTA', 'PIS', 'COFINS'] as $trecho) {
            $this->assertStringNotContainsString($trecho, $texto);
        }
    }

    /**
     * Totais que a Danfe imprime e o modelo não tem: linha própria, só com valor e com a flag.
     */
    public function testPisECofinsEmLinhaPropriaComExibirPis()
    {
        $xml = str_replace('<vPIS>0.00</vPIS>', '<vPIS>3.00</vPIS>', $this->xml('nfe_rtc_minimo.xml'));
        $xml = str_replace('<vCOFINS>0.00</vCOFINS>', '<vCOFINS>9.00</vCOFINS>', $xml);
        $sem = $this->danfe('', $xml);
        $com = $this->danfe('', $xml, true);

        $this->assertSame([], $sem->icms());
        $this->assertSame([[
            ['VALOR DO IMPOSTO DE IMPORTAÇÃO', '0,00'],
            ['VALOR DO ICMS UF DO REMETENTE', ''],
            ['VALOR DO PIS', '3,00'],
            ['VALOR DA COFINS', '9,00'],
        ]], $com->icms());
    }

    /**
     * Instancia como o emissor-back (FORK.md, seção 1). A orientação vazia segue o tpImp do XML.
     */
    private function parametros($danfe, $margem = 6, $textoFatura = true)
    {
        $danfe->setDefaultFont('arial');
        $danfe->exibirTextoFatura = $textoFatura;
        $danfe->printParameters('', 'A4', $margem, $margem);
        return $danfe;
    }

    private function renderRtc($xml, $margem = 6, $textoFatura = true)
    {
        return $this->parametros(new DanfeRtc($xml), $margem, $textoFatura)->render();
    }

    private function renderDanfe($xml)
    {
        return $this->parametros(new Danfe($xml))->render();
    }

    /**
     * DanfeRtc renderizado como o emissor-back o monta, com as páginas do Pdf à mostra.
     */
    private function renderizado($xml, $ajuste = null)
    {
        $danfe = new class ($xml) extends DanfeRtc {
            public function paginas()
            {
                return $this->pdf->pages;
            }

            public function tamanhoDoTextoAdicional()
            {
                return min($this->fonteAdicional);
            }
        };
        if ($ajuste !== null) {
            $ajuste($danfe);
        }
        $this->parametros($danfe)->render();

        return $danfe;
    }

    /**
     * Textos desenhados na folha, com x e y em pontos; o texto girado do canhoto da paisagem fica de fora.
     *
     * @return array<int, array{0: float, 1: float, 2: string}>
     */
    private function textosDaFolha($danfe, $folha)
    {
        $paginas = $danfe->paginas();
        $pagina = preg_replace('#q 0\.00000 1\.00000 -1\.00000 0\.00000.*?\nQ\n#s', '', $paginas[$folha]);
        preg_match_all('#BT ([\d.\-]+) ([\d.\-]+) Td \((.*?)\) Tj ET#', $pagina, $m, PREG_SET_ORDER);

        $textos = array_map(function ($t) {
            return [(float) $t[1], (float) $t[2], $t[3]];
        }, $m);

        return array_values(array_filter($textos, function ($t) {
            return $t[2] !== '';
        }));
    }

    /**
     * Folhas com texto abaixo de 8 pt do pé (fora da margem útil).
     */
    private function textoForaDaFolha($danfe, $limite = 8)
    {
        $fora = [];
        foreach (array_keys($danfe->paginas()) as $folha) {
            foreach ($this->textosDaFolha($danfe, $folha) as $texto) {
                if ($texto[1] < $limite) {
                    $fora[$folha] = $texto[2];
                }
            }
        }

        return $fora;
    }

    /**
     * Folhas em que algo desenhado antes dos dados adicionais (quadros, grade) fica na faixa deles: o título
     * dos dados adicionais é o primeiro texto deles, e o que vem antes tem de estar acima da faixa.
     */
    private function folhasComAdicionaisSobrepostos($danfe)
    {
        $sobrepostas = [];
        foreach (array_keys($danfe->paginas()) as $folha) {
            $textos = $this->textosDaFolha($danfe, $folha);
            foreach ($textos as $i => $titulo) {
                if ($titulo[2] !== 'DADOS ADICIONAIS') {
                    continue;
                }
                foreach (array_slice($textos, 0, $i) as $antes) {
                    if ($antes[1] < $titulo[1] + 6) {
                        $sobrepostas[$folha] = $antes[2];
                    }
                }
            }
        }

        return $sobrepostas;
    }

    /**
     * MOC 7.0, Anexo II, 3.5: da folha 2 em diante, fora o cabeçalho de identificação, só a grade de itens e
     * "DADOS ADICIONAIS (CONTINUAÇÃO)"; a folha 1 traz o quadro DADOS ADICIONAIS.
     */
    private function assertFolhasPosterioresSoTemItensEContinuacao($danfe)
    {
        $quadros = ['DESTINATÁRIO / REMETENTE', 'FATURA / DUPLICATAS', 'TOTAL DOS PRODUTOS E TOTAL DA NOTA',
            'TOTAL DO ICMS / IPI', 'TOTAL DO IBS / CBS / IS', 'CÁLCULO DO ISSQN', 'TRANSPORTADOR / VOLUMES TRANSPORTADOS',
            'INFORMAÇÕES DO LOCAL DE RETIRADA', 'INFORMAÇÕES DO LOCAL DE ENTREGA', 'QR CODE'];
        $paginas = $danfe->paginas();
        foreach (array_keys($paginas) as $n) {
            $textos = array_column($this->textosDaFolha($danfe, $n), 2);
            if ($n === 1) {
                $this->assertContains('DADOS ADICIONAIS', $textos);
            }
            if ($n === 1) {
                continue;
            }
            foreach ($quadros as $quadro) {
                $this->assertNotContains(mb_convert_encoding($quadro, 'Windows-1252', 'UTF-8'), $textos, 'quadro na folha ' . $n);
            }
        }
    }

    /**
     * Sem os dados da fatura: a linha extra deles tira 6,6 mm da folha 1.
     */
    private function semFat($xml)
    {
        return preg_replace('#<fat>.*?</fat>#s', '', $xml);
    }

    private function xml($nome)
    {
        return file_get_contents($this->fixture($nome));
    }

    private function fixture($nome = 'nfe_rtc_minimo.xml')
    {
        return __DIR__ . '/fixtures/xml/' . $nome;
    }

    private function danfe($nome, $xml = null, $exibirPis = false)
    {
        $danfe = new class ($xml ?? file_get_contents($this->fixture($nome))) extends DanfeRtc {
            public function crt($crt)
            {
                return $this->rotuloCrt($crt);
            }

            public function cst($i)
            {
                return $this->cstItem($this->det->item($i));
            }

            public function tributos($i)
            {
                // os pares de tributo são medidos na fonte e na largura do PDF, como o emissor-back o monta
                $this->setDefaultFont('arial');
                $this->printParameters('', 'A4', 6, 6);
                $this->render();
                $linhas = $this->tributosItem($this->det->item($i));
                // cada linha vira "ROTULO valor" ou "ROTULO valor / ROTULO valor"
                return array_map(function ($coluna) {
                    return array_map(function ($linha) {
                        return implode(' / ', array_map(function ($item) {
                            return $item[0] . ' ' . $item[1];
                        }, $linha));
                    }, $coluna);
                }, $linhas);
            }

            public function mono()
            {
                return $this->pares($this->camposMonoCondicionais());
            }

            /**
             * @return array linhas de [rótulo, valor]; a fração da largura fica de fora
             */
            public function icms()
            {
                return array_map([$this, 'pares'], $this->camposIcmsCondicionais());
            }

            public function pares($linha)
            {
                return array_map(function ($campo) {
                    return [$campo[0], $campo[1]];
                }, $linha);
            }

            public function linhasIcms()
            {
                return $this->camposIcmsCondicionais();
            }

            public function rodape($i)
            {
                return $this->rodapeItem($this->det->item($i));
            }

            public function colunas($w)
            {
                $this->setDefaultFont('arial');
                $this->printParameters('', 'A4', 6, 6);
                $this->render();

                return $this->colunasItem($w);
            }

            public function fracoes($linha)
            {
                return array_column($linha, 2);
            }

            public function decimal($valor, $casas)
            {
                return $this->formataDecimal($valor, $casas);
            }

            public function soma($a, $b)
            {
                return $this->somaDecimal($a, $b);
            }

            public function volumes()
            {
                return $this->volumesTransportados();
            }

            public function infoDoItem($i)
            {
                $this->setDefaultFont('arial');
                $this->printParameters('', 'A4', 6, 6);
                $this->render();

                return $this->medidaFaixa($this->det->item($i))['info'];
            }

            public function endereco($no)
            {
                return $this->logradouro($no);
            }

            public function enderecoDoEmitente()
            {
                return $this->enderecoEmitente();
            }

            public function tamanhosDoEndereco($w)
            {
                $this->setDefaultFont('arial');
                $this->printParameters('P', 'A4', 6, 6);
                $this->render();
                $medida = $this->pdf->medirTexto($this->enderecoEmitente(), $w, $this->fonteEndereco());

                return array_unique(array_column($medida['linhas'], 1));
            }

            public function pontilhada($w, $rotulo, $valor)
            {
                $this->setDefaultFont('arial');
                $this->printParameters('', 'A4', 6, 6);
                $this->render();

                return $this->medidaPontilhada($w, $rotulo, $valor);
            }
        };
        $danfe->exibirPIS = $exibirPis;

        return $danfe;
    }

    /**
     * @dataProvider orientacoes
     */
    public function testTotalDeFolhasImpressoConfereEmNotaLonga($tpImp)
    {
        $xml = file_get_contents($this->fixture('nfe_rtc_itens.xml'));
        $xml = preg_replace('#<tpImp>\d</tpImp>#', '<tpImp>' . $tpImp . '</tpImp>', $this->comItens($xml, 400));

        $this->assertTotalDeFolhasConfere($this->renderRtc($xml));
    }

    /**
     * Retrato com descrição curta (ITEM0001...): a altura do item muda e o total subestimado só
     * aparece em faixas de itens (com margem de 6 mm: 388 e 414, por exemplo, davam "n/16" nas folhas
     * 1 a 16 e "17/17" na última; 100, 200 e 300 não reproduziam).
     *
     * @dataProvider quantidadesDeItens
     */
    public function testTotalDeFolhasImpressoConfereEmRetratoComDescricaoCurta($n)
    {
        $xml = $this->comItens(file_get_contents($this->fixture('nfe_rtc_itens.xml')), $n);
        $i = 0;
        $xml = preg_replace_callback('#<xProd>[^<]*</xProd>#', function () use (&$i) {
            return sprintf('<xProd>ITEM%04d</xProd>', ++$i);
        }, $xml);

        $this->assertTotalDeFolhasConfere($this->renderRtc($xml));
    }

    public function quantidadesDeItens()
    {
        return ['388 itens' => [388], '414 itens' => [414]];
    }

    public function orientacoes()
    {
        return ['retrato' => [1], 'paisagem' => [2]];
    }

    /**
     * Replica o primeiro item até a nota ter $n itens.
     */
    private function comItens($xml, $n)
    {
        preg_match('#<det nItem="1".*?</det>#s', $xml, $item);
        $extras = '';
        for ($i = 2; $i <= $n; $i++) {
            $extras .= preg_replace('#nItem="1"#', 'nItem="' . $i . '"', $item[0], 1);
        }
        $pos = strrpos($xml, '</det>') + strlen('</det>');

        return substr($xml, 0, $pos) . $extras . substr($xml, $pos);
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
            $this->assertSame(1, preg_match('#FOLHA (\d+)/(\d+)#', $folha->getText(), $m));
            $this->assertSame($i + 1, (int) $m[1]);
            $this->assertSame(count($folhas), (int) $m[2], 'total impresso na folha ' . ($i + 1));
        }
    }
}
