<?php

namespace NFePHP\DA\NFe;

use Com\Tecnick\Barcode\Barcode;
use NFePHP\Common\Keys;

/**
 * DANFE do leiaute da Reforma Tributária do Consumo (NT 2026.010), retrato e paisagem.
 *
 * Segue o modelo da NT na disposição, nos rótulos e nas proporções, com a fonte da Danfe em tamanho menor.
 * Reaproveita da Danfe o que o modelo não muda: locais de retirada e entrega, descrição do item (lote, ANVISA,
 * FCI), unidade tributável, veículo novo, contingência e marcas d'água. Redesenha o canhoto, o cabeçalho,
 * os totais e a grade de itens para IBS, CBS e IS. Tag ausente fica em branco: nenhum valor é inventado.
 */
class DanfeRtc extends Danfe
{
    /** Altura da faixa de título de bloco, em mm. */
    const H_BANDA = 3.5;
    /** Altura de uma linha de campos, em mm. */
    const H_CAMPO = 6.6;
    /** Altura do cabeçalho da grade de itens, em mm. */
    const H_CABECALHO_GRADE = 6.5;
    /** Altura do cabeçalho de todas as folhas: bloco do emitente (24 mm) e três linhas de 7 mm. */
    const H_CABECALHO = 45;
    /** Mais duplicatas que isto viram uma linha de aviso, como na Danfe. */
    const MAX_DUPLICATAS = 12;
    /** Cor dos rótulos dos campos. */
    const COR_ROTULO = [125, 125, 125];
    /** Fundo da faixa de título de bloco. */
    const COR_BANDA = [235, 235, 235];
    /** Cor dos pontos de preenchimento entre o rótulo e o valor do item, mais clara que a do rótulo. */
    const COR_PONTOS = [185, 185, 185];
    /** Largura do espaço com a barra entre os dois tributos de um par, em mm. */
    const SEPARADOR_PAR = 1.0;
    /** Folga, em mm, que o rótulo e o valor de uma linha pontilhada deixam entre si além dos respiros. */
    const FOLGA_PONTILHADA = 2.1;

    /** Altura máxima da caixa dos dados adicionais na folha 1, em mm; o que passa disso continua nas folhas seguintes. */
    const H_MAX_ADICIONAIS = 80;

    /**
     * Altura do quadro dos dados adicionais na folha 1, medida depois dos quadros de cima (ver itens).
     *
     * @var float
     */
    protected $hAdicional1 = 0;

    /**
     * Informações complementares e reservado ao fisco em linhas já quebradas, e o tamanho da fonte de cada um.
     *
     * @var array
     */
    protected $linhasAdicionais = ['info' => [], 'fisco' => []];

    /**
     * @var float[]
     */
    protected $fonteAdicional = ['info' => 7, 'fisco' => 7];

    /**
     * O que não coube nos dados adicionais da folha 1 e segue nas folhas de continuação, depois dos itens.
     *
     * @var array
     */
    protected $restoAdicionais = ['info' => [], 'fisco' => [], 'qr' => false];

    /**
     * Total de folhas medido na montagem anterior; o "FOLHA x/y" imprime este, não a estimativa da Danfe.
     *
     * @var int
     */
    protected $totalFolhas = 0;

    /**
     * Quadros da folha 1 que não couberam: [método, altura].
     *
     * @var array
     */
    protected $blocosAdiados = [];

    /**
     * @var bool
     */
    protected $desenhandoAdiados = false;

    /**
     * Quadros adiados que não couberam na folha 2 e seguem na folha seguinte.
     *
     * @var array
     */
    protected $blocosPendentes = [];

    /**
     * Quantos quadros adiados a folha em desenho leva no alto.
     *
     * @var int
     */
    protected $blocosNaFolha = 0;

    /**
     * Imprime o canhoto (a NT 2026.010, item 4.4, e o MOC, 3.3.1, deixam suprimi-lo).
     *
     * @var bool
     */
    protected $exibirCanhoto = true;

    /**
     * Altura necessária dos dados adicionais sem o QR Code.
     *
     * @var float
     */
    protected $hAdicionalSemQr = 10;

    /**
     * @param string $xml
     */
    public function __construct($xml)
    {
        parent::__construct($xml);
        // paisagem: 20 mm de faixa para o canhoto e 2 mm de vão até os quadros
        $this->wCanhoto = 22;
        $this->hCabecalho = self::H_CABECALHO;
        $this->hCabecalhoItens = self::H_CABECALHO_GRADE;
        $this->hImposto = empty($this->dom) ? 18 : $this->alturaImpostoRtc();
    }

    /**
     * Imprime ou suprime o canhoto. Sem ele, em retrato o conteúdo sobe e ganha a altura para os itens; em
     * paisagem a largura útil passa a ser a da folha.
     *
     * @param bool $exibir
     * @return void
     */
    public function setExibirCanhoto($exibir = true)
    {
        $this->exibirCanhoto = (bool) $exibir;
        $this->qCanhoto = $this->exibirCanhoto ? 1 : 0;
    }

    /**
     * @return DanfeRtcPdf
     */
    protected function novoPdf()
    {
        return new DanfeRtcPdf($this->orientacao, 'mm', $this->papel);
    }

    /**
     * O total de folhas impresso vem da montagem anterior (a estimativa da Danfe erra quando os dados
     * adicionais ou os quadros adiados criam folhas). A folha 1 leva todos os quadros e os dados adicionais no
     * pé (MOC 7.0, Anexo II, 3.5); o que não couber deles continua em folhas depois dos itens.
     *
     * @param string $logo
     * @return void
     */
    protected function monta($logo = '')
    {
        $this->totalFolhas = 0;
        $this->montaComDadosAdicionais($logo);
        if ($this->totalFolhas !== $this->pdf->page) {
            $this->totalFolhas = $this->pdf->page;
            $this->montaComDadosAdicionais($logo);
        }
    }
    protected function montaComDadosAdicionais($logo)
    {
        $this->restoAdicionais = ['info' => [], 'fisco' => [], 'qr' => false];
        $this->hCabecalho = self::H_CABECALHO;
        $this->hImposto = empty($this->dom) ? 18 : $this->alturaImpostoRtc();
        parent::monta($logo);
        if (!empty($this->blocosAdiados)) {
            // há quadros para o alto da folha 2: a estimativa de folhas tem de passar de uma
            $this->hImposto += 1000;
            parent::monta($logo);
        }
        $resto = $this->restoAdicionais;
        if (!empty($resto['info']) || !empty($resto['fisco']) || $resto['qr']) {
            $this->folhasDeDadosAdicionais();
        }
    }    /**
     * O canhoto da paisagem fica à direita: o conteúdo começa na margem.
     *
     * @return float
     */
    protected function xPrimeiraFolhaPaisagem()
    {
        return $this->margesq;
    }

    /**
     * O bloco de veículo novo é medido junto com o item (medidaFaixa).
     *
     * @return float
     */
    protected function alturaVeiculoNovo()
    {
        return 0;
    }

    /**
     * Cada quadro tem de deixar na folha 1 o lugar do menor quadro de dados adicionais (faixa e um campo). Só
     * quando não deixa, e só em paisagem com quase tudo ligado, ele e os seguintes abrem a folha 2 (ver header),
     * mesmo o MOC (3.5) querendo só itens e informações complementares ali. Fora da folha 1 sempre cabe.
     *
     * @param string $metodo método que desenha o quadro
     * @param float $y início do quadro
     * @param float $altura
     * @return bool
     */
    protected function cabeNaFolha1($metodo, $y, $altura)
    {
        if ($this->desenhandoAdiados) {
            return true;
        }
        $limite = $this->maxH - $this->marginf - (self::H_BANDA + self::H_CAMPO + 2);
        if (empty($this->blocosAdiados) && $y + $altura <= $limite) {
            return true;
        }
        $this->blocosAdiados[] = [$metodo, $altura];

        return false;
    }
    /**
     * Largura dos quadros: a da folha 1, ou a cheia quando um quadro adiado abre a folha 2.
     *
     * @return float
     */
    protected function larguraBloco()
    {
        return $this->larguraUtil($this->desenhandoAdiados ? 2 : 1);
    }

    /**
     * A grade da folha 1 termina 2 mm acima da faixa dos dados adicionais, presa ao pé da folha. Com quadros
     * adiados a folha 1 não leva item e não há o que medir.
     *
     * @param float $y
     * @param float $hmax
     * @param int|string $pag
     * @return void
     */
    protected function medirFolha1($y, $hmax, $pag)
    {
        if ((int) $pag === 1 && empty($this->blocosAdiados)) {
            $this->folgaFolha1 = ($this->yDadosAdicionais($this->hAdicional1) - 2 - self::H_BANDA - 1 - $y) - $hmax;
        }
    }
    /**
     * Topo da faixa dos dados adicionais preso ao pé da folha 1, na margem inferior.
     *
     * @param float $h altura da caixa
     * @return float
     */
    protected function yDadosAdicionais($h)
    {
        return $this->maxH - $this->marginf - self::H_BANDA - $h;
    }
    /**
     * Forma de pagamento (detPag), no lugar da fatura quando não há duplicatas e exibirTextoFatura está ligado
     * (padrão do fork), como na Danfe: um quadro de caixas FORMA DE PAGAMENTO e VALOR, três por linha. Forma 90
     * (sem pagamento) não sai, e só ela não abre o quadro. Devolve $y - 1 se nada sai.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function pagamento($x, $y)
    {
        $formas = $this->formasPagamento();
        $grupos = [];
        if ($this->exibirTextoFatura && isset($this->detPag)) {
            foreach ($this->detPag as $detPag) {
                $tPag = $this->getTagValue($detPag, 'tPag');
                $tPag = $tPag === '' ? '0' : $tPag;
                if ($tPag == '90') {
                    continue;
                }
                $vPag = $this->getTagValue($detPag, 'vPag');
                $grupos[] = [
                    isset($formas[$tPag]) ? $formas[$tPag] : 'Forma ' . $tPag . ' não encontrado',
                    $vPag === '' ? '' : $this->formataDecimal($vPag, 2),
                ];
            }
        }
        $w = $this->larguraBloco();
        $excede = count($grupos) > self::MAX_DUPLICATAS;
        $rotulos = ['FORMA DE PAGAMENTO', 'VALOR'];
        if (empty($grupos) || !$this->cabeNaFolha1(
            __FUNCTION__,
            $y + 1,
            self::H_BANDA + ($excede ? self::H_CAMPO : $this->alturaGradeEmTres($w, $grupos, $rotulos, [0.62]))
        )) {
            return $y - 1;
        }
        $y = $this->tituloBloco($x, $y + 1, $w, 'PAGAMENTO');
        if ($excede) {
            return $this->avisoDeExcesso($x, $y, $w, 'formas de pagamento');
        }

        return $this->gradeEmTres($x, $y, $w, $grupos, $rotulos, [0.62]);
    }

    /**
     * Aviso no lugar da grade quando há registros demais (duplicatas ou formas de pagamento): os dados estão no XML.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param string $quais
     * @return float
     */
    protected function avisoDeExcesso($x, $y, $w, $quais)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 9, 'style' => '', 'piso' => DanfeRtcPdf::PISO_FONTE];
        $aviso = 'Existem mais de ' . self::MAX_DUPLICATAS . ' ' . $quais
            . ' registradas, portanto não serão exibidas, confira diretamente pelo XML.';
        $this->pdf->textBox($x, $y, $w, self::H_CAMPO, $aviso, $aFont, 'C', 'C', 1, '');

        return $y + self::H_CAMPO;
    }

    /**
     * Grade de três grupos de campos por linha, que sempre fecha na largura do bloco: os grupos que faltam na
     * última linha saem como caixas vazias, com borda.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param array<int, string[]> $grupos valores de cada grupo, na ordem dos rótulos
     * @param string[] $rotulos
     * @param float[] $fracoes largura relativa dos campos de cada grupo, exceto o último
     * @return float
     */
    protected function gradeEmTres($x, $y, $w, array $grupos, array $rotulos, array $fracoes)
    {
        foreach ($this->linhasDaGrade($w, $grupos, $rotulos, $fracoes) as $linha) {
            foreach ($linha['grupos'] as $g => $campos) {
                $this->linhaCampos($x + $g * $w / 3, $y, $w / 3, $campos, $linha['h']);
            }
            $y += $linha['h'];
        }

        return $y;
    }

    /**
     * Altura da grade de três grupos por linha, com a que os valores pedem em cada linha.
     *
     * @param float $w
     * @param array<int, string[]> $grupos
     * @param string[] $rotulos
     * @param float[] $fracoes
     * @return float
     */
    protected function alturaGradeEmTres($w, array $grupos, array $rotulos, array $fracoes)
    {
        return array_sum(array_column($this->linhasDaGrade($w, $grupos, $rotulos, $fracoes), 'h'));
    }

    /**
     * Campos de cada grupo, por linha da grade, e a altura da linha: a do maior valor dos três grupos.
     *
     * @param float $w
     * @param array<int, string[]> $grupos
     * @param string[] $rotulos
     * @param float[] $fracoes
     * @return array<int, array{h: float, grupos: array}>
     */
    protected function linhasDaGrade($w, array $grupos, array $rotulos, array $fracoes)
    {
        $linhas = [];
        foreach (array_chunk($grupos, 3) as $linha) {
            $h = self::H_CAMPO;
            $campos = [];
            for ($g = 0; $g < 3; $g++) {
                $campos[$g] = [];
                foreach ($rotulos as $c => $rotulo) {
                    $campos[$g][] = [
                        isset($linha[$g]) ? $rotulo : '',
                        isset($linha[$g]) ? $linha[$g][$c] : '',
                        isset($fracoes[$c]) ? $fracoes[$c] : null,
                    ];
                }
                $h = max($h, $this->alturaCampos($this->largurasCampos($w / 3, $campos[$g]), $campos[$g]));
            }
            $linhas[] = ['h' => $h, 'grupos' => $campos];
        }

        return $linhas;
    }

    /**
     * Descrição dos meios de pagamento (tPag), as mesmas da Danfe.
     *
     * @return array
     */
    protected function formasPagamento()
    {
        return [
            '01' => 'Dinheiro',
            '02' => 'Cheque',
            '03' => 'Cartão de Crédito',
            '04' => 'Cartão de Débito',
            '05' => 'Cartão da Loja/Outros Crediários',
            '10' => 'Vale Alimentação',
            '11' => 'Vale Refeição',
            '12' => 'Vale Presente',
            '13' => 'Vale Combustível',
            '14' => 'Duplicata Mercantil',
            '15' => 'Boleto',
            '16' => 'Depósito Bancário',
            '17' => 'PIX Dinâmico',
            '18' => 'Transferência bancária, Carteira Digital',
            '19' => 'Programa fidelidade, Cashback, Créd Virt',
            '20' => 'PIX Estático',
            '21' => 'Crédito em Loja',
            '22' => 'Pagamento Eletrônico não Informado - Falha de hardware',
            '90' => 'Sem pagamento',
            '99' => 'Outros',
        ];
    }
    /**
     * O texto da fatura não é impresso.
     *
     * @return int
     */
    protected function sizeExtraTextoFatura()
    {
        return 0;
    }

    /**
     * Número da nota (000.000.001) e série (001), como no canhoto e no bloco DANFE.
     *
     * @return string[] número e série
     */
    protected function numeroESerie()
    {
        $numero = str_pad($this->getTagValue($this->ide, 'nNF'), 9, '0', STR_PAD_LEFT);
        $serie = str_pad($this->getTagValue($this->ide, 'serie'), 3, '0', STR_PAD_LEFT);

        return [$this->formatField($numero, '###.###.###'), $serie];
    }

    /**
     * Canhoto: retrato no topo da folha 1, paisagem na lateral direita.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function canhoto($x, $y)
    {
        $this->blocosAdiados = [];
        $this->blocosPendentes = [];
        $this->blocosNaFolha = 0;
        if (!$this->exibirCanhoto) {
            return $y;
        }
        // nota de entrada: quem entrega é o remetente (tag dest) e quem recebe é o emitente
        list($remetente, $destinatario, $ender) = $this->getTagValue($this->ide, 'tpNF') === '0'
            ? [$this->dest, $this->emit, $this->enderEmit]
            : [$this->emit, $this->dest, $this->enderDest];
        $endereco = implode(' ', array_filter([
            $this->logradouro($ender),
            $this->getTagValue($ender, 'xBairro'),
            implode('-', array_filter([
                $this->getTagValue($ender, 'xMun'),
                $this->getTagValue($ender, 'UF'),
            ], 'strlen')),
        ], 'strlen'));
        // além do modelo da NT, como na Danfe: emissão, valor total e destinatário com o endereço
        $texto = 'RECEBEMOS DE ' . $this->getTagValue($remetente, 'xNome')
            . ' OS PRODUTOS/SERVIÇOS CONSTANTES DA NOTA FISCAL ELETRÔNICA INDICADA AO LADO.'
            . ' EMISSÃO: ' . $this->dataDoIde('dEmi', 'dhEmi')
            . ' VALOR TOTAL: R$ ' . $this->textoNumero($this->ICMSTot, 'vNF')
            . ' DESTINATÁRIO: '
            . implode(' - ', array_filter([$this->getTagValue($destinatario, 'xNome'), $endereco], 'strlen'));
        list($numero, $serie) = $this->numeroESerie();
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B', 'piso' => DanfeRtcPdf::PISO_FONTE];
        $nf = [
            ['NF-e', ['font' => $this->fontePadrao, 'size' => 12, 'style' => 'B']],
            ['Nº ' . $numero, ['font' => $this->fontePadrao, 'size' => 8, 'style' => '']],
            ['SÉRIE ' . $serie, ['font' => $this->fontePadrao, 'size' => 8, 'style' => '']],
        ];
        if ($this->orientacao === 'P') {
            return $this->canhotoRetrato($x, $y, $texto, $aFont, $nf);
        }
        $this->canhotoPaisagem($texto, $aFont, $nf);

        return $y;
    }

    /**
     * @param float $x
     * @param float $y
     * @param string $texto
     * @param array $aFont
     * @param array $nf NF-e, número e série com a fonte de cada um
     * @return float
     */
    protected function canhotoRetrato($x, $y, $texto, $aFont, $nf)
    {
        $wTexto = round($this->wPrint * 0.828, 0);
        // o nome do emitente (até 60 caracteres) pode pedir mais de uma linha em 5 pt
        $h1 = max(8, $this->pdf->medirTexto($texto, $wTexto, $aFont)['altura'] + 2);
        $h2 = 7.5;
        $wData = round($wTexto * 0.30, 0);
        $wNf = $this->wPrint - $wTexto;
        $this->pdf->textBox($x, $y, $wTexto, $h1, $texto, $aFont, 'C', 'L', 1, '');
        $this->caixa($x, $y + $h1, $wData, $h2, 'DATA DE RECEBIMENTO', '');
        $this->caixa($x + $wData, $y + $h1, $wTexto - $wData, $h2, 'IDENTIFICAÇÃO E ASSINATURA DO RECEBEDOR', '');
        $this->pdf->textBox($x + $wTexto, $y, $wNf, $h1 + $h2);
        foreach ([1.8, 7, 10.2] as $i => $dy) {
            $this->pdf->textBox($x + $wTexto, $y + $dy, $wNf, 5, $nf[$i][0], $nf[$i][1], 'T', 'C', 0, '');
        }
        $yLinha = $y + $h1 + $h2 + 1.5;
        $this->pdf->dashedHLine($x, $yLinha, $this->wPrint, 0.1, 80);

        return $yLinha + 2;
    }

    /**
     * Faixa vertical à direita, de baixo para cima: bloco NF-e, texto de recebimento, data e assinatura.
     * O textBox90 nasce em (x, y), sobe $w e avança $h para a direita.
     *
     * @param string $texto
     * @param array $aFont
     * @param array $nf NF-e, número e série com a fonte de cada um
     * @return void
     */
    protected function canhotoPaisagem($texto, $aFont, $nf)
    {
        $wFaixa = $this->wCanhoto - 2;
        $xC = $this->margesq + $this->wPrint - $wFaixa;
        $yTopo = $this->margsup;
        // a base acompanha o pé dos quadros da nota (dados adicionais), na margem inferior
        $yBase = $this->maxH - $this->marginf;
        $hNf = 27;
        $wCol = $wFaixa / 2;
        $hTexto = $yBase - $yTopo - $hNf;
        $hAssinatura = round($hTexto * 0.41, 0);
        $pdf = $this->pdf;
        $rotulo = $this->fonteRotulo();

        $pdf->rect($xC, $yTopo, $wCol, $hTexto, 'D');
        $pdf->rect($xC + $wCol, $yTopo, $wCol, $hAssinatura, 'D');
        $pdf->rect($xC + $wCol, $yTopo + $hAssinatura, $wCol, $hTexto - $hAssinatura, 'D');
        $pdf->rect($xC, $yBase - $hNf, $wFaixa, $hNf, 'D');
        // o texto gira: a largura dele é a altura da faixa; em 5 pt, quando não cabe numa linha, vai em duas
        $medida = $this->pdf->medirTexto($texto, $hTexto, $aFont);
        $aTexto = ['size' => $medida['linhas'][0][1]] + $aFont;
        $linhas = array_map(function ($linha) {
            return $linha[0];
        }, $medida['linhas']);
        $pdf->textBox90(
            $xC,
            $yTopo + $hTexto,
            $hTexto,
            $wCol,
            mb_convert_encoding(implode("\n", $linhas), 'UTF-8', 'Windows-1252'),
            $aTexto,
            'C',
            'L',
            0,
            '',
            false
        );
        $xCol = $xC + $wCol;
        $assinatura = 'IDENTIFICAÇÃO E ASSINATURA DO RECEBEDOR';
        $pdf->textBox90($xCol, $yTopo + $hAssinatura, $hAssinatura, $wCol, $assinatura, $rotulo, 'T', 'L', 0, '');
        $hData = $hTexto - $hAssinatura;
        $pdf->textBox90($xCol, $yTopo + $hTexto, $hData, $wCol, 'DATA DE RECEBIMENTO', $rotulo, 'T', 'L', 0, '');
        foreach ([2, 8.5, 12.5] as $i => $dx) {
            $pdf->textBox90($xC + $dx, $yBase, $hNf, 4, $nf[$i][0], $nf[$i][1], 'T', 'C', 0, '');
        }
    }

    /**
     * Cabeçalho do modelo da NT: emitente, DANFE, chave de acesso, natureza e protocolo,
     * inscrições, CRT e regime de apuração do IBS/CBS. Repetido em todas as folhas.
     *
     * @param float $x
     * @param float $y
     * @param string $pag
     * @param string $totPag
     * @return float
     */
    protected function header($x = 0, $y = 0, $pag = '1', $totPag = '1')
    {
        $maxW = $this->larguraUtil($pag);
        $wEmitente = round($maxW * 0.312, 0);
        $h = max(24, $this->alturaEmitente($wEmitente));
        $wDanfe = round($maxW * 0.228, 0);
        $paisagem = $this->orientacao === 'L';

        $this->pdf->textBox($x, $y, $wEmitente, $h);
        $this->identificacaoEmitente($x, $y, $wEmitente, $h);
        $this->blocoDanfe($x + $wEmitente, $y, $wDanfe, $h, $pag, $this->totalFolhas ?: $totPag);
        $chaveContingencia = $this->blocoChaveAcesso($x + $wEmitente + $wDanfe, $y, $maxW - $wEmitente - $wDanfe, $h);
        $y += $h;

        if ($this->tpEmis == 2 || $this->tpEmis == 5) {
            $tituloProtocolo = 'DADOS DA NF-E';
        } elseif (!empty($this->epec) && $this->tpEmis == '4') {
            $tituloProtocolo = 'NÚMERO DE REGISTRO EPEC';
        } else {
            $tituloProtocolo = 'PROTOCOLO DE AUTORIZAÇÃO DE USO';
        }
        $y = $this->linhaCampos($x, $y, $maxW, [
            ['NATUREZA DA OPERAÇÃO', $this->getTagValue($this->ide, 'natOp'), ($wEmitente + $wDanfe) / $maxW],
            [$tituloProtocolo, $this->textoProtocolo($chaveContingencia)],
        ], 7);
        $y = $this->linhaCampos($x, $y, $maxW, [
            ['INSCRIÇÃO ESTADUAL', $this->getTagValue($this->emit, 'IE'), $wEmitente / $maxW],
            [
                $paisagem ? 'INSC. ESTADUAL DO SUBST. TRIBUTÁRIO' : 'INSCRIÇÃO ESTADUAL DO SUBSTITUTO TRIBUTÁRIO',
                $this->getTagValue($this->emit, 'IEST'),
                0.357,
            ],
            [$paisagem ? 'CNPJ/CPF' : 'CNPJ / CPF', $this->documento($this->emit)],
        ], 7);
        $regime = $this->tipoRegimeApuracao();
        $campos = [['CÓDIGO DO REGIME TRIBUTÁRIO', $this->rotuloCrt($this->getTagValue($this->emit, 'CRT')), 0.487]];
        if ($regime !== '') {
            $campos[] = ['TIPO DE REGIME DE APURAÇÃO DO IBS E DA CBS', $regime];
        }
        $y = $this->linhaCampos($x, $y, $maxW, $campos, 7);
        // a marca d'água vai por cima de tudo, no fim da folha, senão as faixas cinzas a cobrem
        $this->pdf->aoFimDaFolha(function () use ($maxW) {
            $this->marcaStatus($maxW);
        });
        $this->blocosNaFolha = 0;
        if ((int) $pag >= 2) {
            // Quadros que não couberam na folha 1 abrem a folha 2; o que não cabe nela segue na seguinte.
            $fila = (int) $pag === 2 ? $this->blocosAdiados : $this->blocosPendentes;
            $seguem = [];
            $this->desenhandoAdiados = true;
            foreach ($fila as $bloco) {
                $semLugar = $this->blocosNaFolha > 0 && $y + 1 + $bloco[1] > $this->maxH - $this->marginf - 1;
                if (!empty($seguem) || $semLugar) {
                    $seguem[] = $bloco;
                    continue;
                }
                $y = $this->{$bloco[0]}($x, $y + 1);
                $this->blocosNaFolha++;
            }
            $this->desenhandoAdiados = false;
            $this->blocosPendentes = $seguem;
        }

        return $y;
    }

    /**
     * Tipo de regime de apuração do IBS e da CBS (NT 2026.010, itens 4.2 e 4.4): campo facultativo e sem tag
     * publicada, então não há o que imprimir e o quadro nem é desenhado; o CRT ocupa a linha toda. Quando a
     * tag existir, é aqui que se lê o valor, e a linha volta a ser dividida.
     *
     * @return string
     */
    protected function tipoRegimeApuracao()
    {
        return '';
    }

    /**
     * Bloco DANFE: título, tipo da nota (0 entrada, 1 saída), número, série e folha.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $pag
     * @param string $totPag
     * @return void
     */
    protected function blocoDanfe($x, $y, $w, $h, $pag, $totPag)
    {
        $fonte = ['font' => $this->fontePadrao, 'size' => 7, 'style' => ''];
        $subtitulo = $this->fonteRotulo() + [];
        $subtitulo['size'] = 5.5;
        list($numero, $serie) = $this->numeroESerie();
        $this->pdf->textBox($x, $y, $w, $h);
        $this->pdf->textBox($x, $y + 0.8, $w, 5, 'DANFE', $this->fonteValor(11, 'B'), 'T', 'C', 0, '');
        $texto = 'DOCUMENTO AUXILIAR DA NOTA FISCAL ELETRÔNICA';
        $this->pdf->textBox($x, $y + 5.2, $w, 3, $texto, $subtitulo, 'T', 'C', 0, '');
        $tpNF = $this->getTagValue($this->ide, 'tpNF');
        $xTipo = $x + ($w - 6) / 2;
        $this->pdf->textBox($xTipo, $y + 8.2, 6, 6);
        // o algarismo centrado pela caixa da fonte fica baixo: sobe 0,4 mm para centrar no quadro
        $this->pdf->textBox($xTipo, $y + 7.8, 6, 6, $tpNF, $this->fonteValor(10, 'B'), 'C', 'C', 0, '');
        $this->pdf->textBox($x, $y + 14.8, $w, 3, '0 - ENTRADA    1 - SAÍDA', $fonte, 'T', 'C', 0, '');
        $this->pdf->textBox($x, $y + 17.6, $w, 3, 'Nº ' . $numero, ['style' => 'B'] + $fonte, 'T', 'C', 0, '');
        $texto = 'SÉRIE ' . $serie . '   FOLHA ' . $pag . '/' . $totPag;
        $this->pdf->textBox($x, $y + 20.4, $w, 3, $texto, $fonte, 'T', 'C', 0, '');
    }

    /**
     * Código de barras da chave, chave de acesso e orientação de consulta; em contingência
     * (FS e FS-DA) a chave adicional no lugar da consulta.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @return string chave adicional de contingência, vazia fora da contingência
     */
    protected function blocoChaveAcesso($x, $y, $w, $h)
    {
        $chave = Keys::extractAccessKey($this->infNFe->getAttribute('Id'));
        $yConsulta = $y + $h - 7.4;
        $this->pdf->textBox($x, $y, $w, $h);
        $this->pdf->line($x, $y + 8.6, $x + $w, $y + 8.6);
        $this->pdf->line($x, $yConsulta, $x + $w, $yConsulta);
        $this->pdf->setFillColor(0, 0, 0);
        $this->pdf->code128($x + ($w - 75) / 2, $y + 1, $chave, 75, 7);
        $this->pdf->setFillColor(255, 255, 255);
        $this->pdf->textBox($x, $y + 8.6, $w, 8, 'CHAVE DE ACESSO', $this->fonteRotulo(), 'T', 'L', 0, '');
        $texto = $this->formatField($chave, $this->formatoChave);
        $this->pdf->textBox($x, $y + 8.6, $w, 8, $texto, $this->fonteValor(8, 'B'), 'B', 'C', 0, '');

        if ($this->tpEmis == 2 || $this->tpEmis == 5) {
            $chaveContingencia = $this->geraChaveAdicionalDeContingencia();
            $this->pdf->setFillColor(0, 0, 0);
            $this->pdf->code128($x + ($w - 68) / 2, $yConsulta + 1, $chaveContingencia, 68, 5.4);
            $this->pdf->setFillColor(255, 255, 255);

            return $chaveContingencia;
        }
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $texto = 'Consulte a autenticidade no portal nacional da NF-e www.nfe.fazenda.gov.br/portal '
            . 'ou no site da Sefaz Autorizadora';
        $link = 'http://www.nfe.fazenda.gov.br/portal ou no site da Sefaz Autorizadora';
        $this->pdf->textBox($x, $yConsulta, $w, 7.4, $texto, $aFont, 'C', 'C', 0, $link);

        return '';
    }

    /**
     * Protocolo de autorização (ou registro do EPEC, ou chave adicional da contingência).
     *
     * @param string $chaveContingencia
     * @return string
     */
    protected function textoProtocolo($chaveContingencia)
    {
        if (($this->tpEmis == 2 || $this->tpEmis == 5) && empty($this->epec)) {
            return $this->formatField($chaveContingencia, '#### #### #### #### #### #### #### #### ####');
        }
        if (!empty($this->epec)) {
            return $this->epec['protocolo'] . ' - ' . $this->epec['data'];
        }
        if (!isset($this->nfeProc)) {
            return '';
        }
        $texto = $this->getTagValue($this->nfeProc, 'nProt');
        $dtHora = $this->toDateTime($this->getTagValue($this->nfeProc, 'dhRecbto'));
        if ($texto != '' && $dtHora) {
            $texto .= ' – ' . $dtHora->format('d/m/Y H:i:s');
        }

        return $texto;
    }

    /**
     * Logradouro, número e complemento só com o que existe no XML: "RUA X, 10 - SALA 2", sem vírgula solta.
     *
     * @param \DOMElement|null $ender
     * @return string
     */
    protected function logradouro($ender)
    {
        $texto = implode(', ', array_filter([
            $this->getTagValue($ender, 'xLgr'),
            $this->getTagValue($ender, 'nro'),
        ], 'strlen'));
        $complemento = $this->getTagValue($ender, 'xCpl');

        return $complemento === '' ? $texto : ($texto === '' ? '' : $texto . ' - ') . $complemento;
    }

    /**
     * Linhas do endereço do emitente, só com as partes que existem: logradouro, bairro e CEP, município e UF, fone.
     *
     * @return string
     */
    protected function enderecoEmitente()
    {
        $ender = $this->enderEmit;
        $fone = $this->getTagValue($ender, 'fone');
        $fone = $this->formatField($fone, strlen($fone) >= 11 ? '(##)#####-####' : '(##)####-####');
        $linhas = [
            $this->logradouro($ender),
            implode(' - ', array_filter([
                $this->getTagValue($ender, 'xBairro'),
                $this->formatField($this->getTagValue($ender, 'CEP'), '#####-###'),
            ], 'strlen')),
            implode(' - ', array_filter([
                $this->getTagValue($ender, 'xMun'),
                $this->getTagValue($ender, 'UF'),
            ], 'strlen')),
            $fone === '' ? '' : 'Fone: ' . $fone,
        ];

        return implode("\n", array_filter($linhas, 'strlen'));
    }

    /**
     * Área do texto do emitente dentro do quadro: o quadro todo, ou o que sobra da logo (L, R ou C).
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @return float[] x, y, largura e altura do texto
     */
    protected function areaTextoEmitente($x, $y, $w, $h)
    {
        if (empty($this->logomarca)) {
            return [$x, $y, $w, $h];
        }
        $alinha = $this->logoAlign;
        if ($alinha === 'L' || $alinha === 'R') {
            return [$alinha === 'L' ? $x + $w / 3 : $x, $y, 2 * $w / 3, $h];
        }
        $hBox = $alinha === 'C' ? $h / 3 : $h - 2;

        return [$x, $y + $hBox + 1, $w, $h - $hBox - 1];
    }

    /**
     * Altura que o nome e o endereço do emitente pedem, em 5 pt no mínimo e quebrados quando não cabem em uma
     * linha, e que o quadro precisa ter para os conter (com a logo ao centro ela ocupa um terço do quadro).
     *
     * @param float $w
     * @return float
     */
    protected function alturaEmitente($w)
    {
        if (!empty($this->logomarca) && $this->logoAlign === 'F') {
            return 0;
        }
        $larguraTexto = !empty($this->logomarca) && in_array($this->logoAlign, ['L', 'R']) ? 2 * $w / 3 : $w;
        $xNome = $this->getTagValue($this->emit, 'xNome');
        $nome = $this->pdf->medirTexto($xNome, $larguraTexto, $this->fonteValor(10, 'B'));
        $endereco = $this->pdf->medirTexto($this->enderecoEmitente(), $larguraTexto, $this->fonteEndereco());
        $texto = max(4.4, $nome['altura']) + $endereco['altura'] + 1.4;
        if (!empty($this->logomarca) && $this->logoAlign === 'C') {
            return 1.5 * ($texto + 1);
        }

        return $texto;
    }

    /**
     * Nome, endereço e telefone do emitente, centralizados no quadro; a logo ($logoAlign L, C, R ou F)
     * divide o quadro com o texto e encolhe, sem mudar a proporção, para caber.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @return void
     */
    protected function identificacaoEmitente($x, $y, $w, $h)
    {
        if (!empty($this->logomarca)) {
            $alinha = $this->logoAlign;
            $lado = $alinha === 'L' || $alinha === 'R';
            $wBox = $lado ? $w / 3 - 1 : $w - 2;
            $hBox = $alinha === 'C' ? $h / 3 : $h - 2;
            $xBox = $alinha === 'R' ? $x + $w - $wBox - 1 : $x + 1;
            list($larg, $alt) = getimagesize($this->logomarca);
            $escala = min($wBox / $larg, $hBox / $alt);
            $wImg = $larg * $escala;
            $hImg = $alt * $escala;
            $this->pdf->image(
                $this->logomarca,
                $xBox + ($wBox - $wImg) / 2,
                $y + 1 + ($hBox - $hImg) / 2,
                $wImg,
                $hImg,
                'jpeg'
            );
            if ($alinha === 'F') {
                return;
            }
        }
        list($xt, $yt, $wt, $ht) = $this->areaTextoEmitente($x, $y, $w, $h);
        $endereco = $this->enderecoEmitente();
        $nome = $this->getTagValue($this->emit, 'xNome');
        $aNome = $this->fonteValor(10, 'B');
        $hNome = max(4.4, $this->pdf->medirTexto($nome, $wt, $aNome)['altura']);
        $hEndereco = $this->pdf->medirTexto($endereco, $wt, $this->fonteEndereco())['altura'];
        $yt += max(0, ($ht - $hNome - $hEndereco) / 2);
        $this->pdf->textBox($xt, $yt, $wt, $hNome, $nome, $aNome, 'T', 'C', 0, '');
        $this->pdf->textBox($xt, $yt + $hNome, $wt, $hEndereco, $endereco, $this->fonteEndereco(), 'T', 'C', 0, '');
    }

    /**
     * Endereço do emitente em 7 pt em todas as linhas: a linha que não cabe quebra em vez de encolher, senão
     * ela sairia menor que as outras.
     *
     * @return array
     */
    protected function fonteEndereco()
    {
        return ['piso' => 7] + $this->fonteValor();
    }

    /**
     * Marca d'água de homologação, cancelamento, denegação, falta de protocolo e EPEC, no centro da folha.
     *
     * @param float $maxW
     * @return void
     */
    protected function marcaStatus($maxW)
    {
        $x = 10;
        $w = $maxW - 2 * $x;
        $resp = $this->statusNFe();
        $aFont = ['font' => $this->fontePadrao, 'size' => 48, 'style' => 'B'];
        if (!$resp['status']) {
            $h = 15;
            $y = $this->hPrint / 2 - count($resp['message']) * $h / 2;
            // 113 a 60% sobre o branco dá o cinza 170 da Danfe; o que está sob as letras continua legível
            $this->pdf->opacidade(0.6);
            $this->pdf->setTextColor(113, 113, 113);
            foreach ($resp['message'] as $msg) {
                $this->pdf->textBox($x, $y, $w, $h, $msg, $aFont, 'C', 'C', 0, '');
                $y += $h;
            }
            if (!empty($resp['submessage'])) {
                $aSub = ['font' => $this->fontePadrao, 'size' => 20, 'style' => 'B'];
                $this->pdf->textBox($x, $y + 3, $w, 5, $resp['submessage'], $aSub, 'C', 'C', 0, '');
                $y += 8;
            }
            $this->pdf->textBox($x, $y + 5, $w, $h, 'SEM VALOR FISCAL', $aFont, 'C', 'C', 0, '');
            $this->pdf->setTextColor(0, 0, 0);
            $this->pdf->opacidade(1);
        }
        if (!empty($this->epec) && $this->tpEmis == 4) {
            $texto = "DANFE impresso em contingência -\nEPEC regularmente recebido pela Receita\nFederal do Brasil";
            $this->pdf->opacidade(0.6);
            $this->pdf->setTextColor(163, 163, 163);
            $this->pdf->textBox($x, $this->hPrint - 130, $w, 25, $texto, $aFont, 'C', 'C', 0, '');
            $this->pdf->setTextColor(0, 0, 0);
            $this->pdf->opacidade(1);
        }
    }

    /**
     * CNPJ ou CPF com máscara.
     *
     * @param \DOMElement|null $node
     * @return string
     */
    protected function documento($node)
    {
        $cnpj = $this->getTagValue($node, 'CNPJ');
        if ($cnpj !== '') {
            return $this->formatField($cnpj, '##.###.###/####-##');
        }

        return $this->formatField($this->getTagValue($node, 'CPF'), '###.###.###-##');
    }

    /**
     * Data da tag do ide (dEmi, dSaiEnt) ou, na falta dela, a parte da data de dhEmi/dhSaiEnt.
     *
     * @param string $tagData
     * @param string $tagDataHora
     * @return string
     */
    protected function dataDoIde($tagData, $tagDataHora)
    {
        $data = $this->getTagValue($this->ide, $tagData);
        if ($data === '') {
            $partes = explode('T', $this->getTagValue($this->ide, $tagDataHora));
            $data = $partes[0];
        }

        return $this->ymdTodmy($data);
    }

    /**
     * @return string
     */
    protected function horaDeSaida()
    {
        $hora = $this->getTagValue($this->ide, 'hSaiEnt');
        if ($hora === '') {
            $dh = $this->toDateTime($this->getTagValue($this->ide, 'dhSaiEnt'));
            $hora = $dh ? $dh->format('H:i:s') : '';
        }

        return $hora;
    }

    /**
     * Destinatário / remetente, nas três linhas do modelo da NT.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function destinatarioDANFE($x = 0, $y = 0)
    {
        $w = $this->larguraBloco();
        $dest = $this->dest;
        $municipio = $this->getTagValue($dest, 'xMun');
        if (strtoupper($municipio) === 'EXTERIOR' && $this->getTagValue($dest, 'xPais') !== '') {
            $municipio .= ' - ' . $this->getTagValue($dest, 'xPais');
        }
        $linhas = [
            [
                ['NOME / RAZÃO SOCIAL', $this->getTagValue($dest, 'xNome'), 0.56],
                ['CNPJ / CPF', $this->documento($dest), 0.256],
                ['DATA DE EMISSÃO', $this->dataDoIde('dEmi', 'dhEmi')],
            ],
            [
                ['ENDEREÇO', $this->logradouro($dest), 0.46],
                ['BAIRRO / DISTRITO', $this->getTagValue($dest, 'xBairro'), 0.24],
                ['CEP', $this->formatField($this->getTagValue($dest, 'CEP'), '#####-###'), 0.116],
                ['DATA DE ENTRADA / SAÍDA', $this->dataDoIde('dSaiEnt', 'dhSaiEnt')],
            ],
            [
                ['MUNICÍPIO', $municipio, 0.30],
                ['FONE / FAX', $this->getTagValue($dest, 'fone'), 0.18],
                ['UF', $this->getTagValue($dest, 'UF'), 0.08],
                ['INSCRIÇÃO ESTADUAL', $this->getTagValue($dest, 'IE'), 0.256],
                ['HORA DE SAÍDA', $this->horaDeSaida()],
            ],
        ];
        if (!$this->cabeNaFolha1(__FUNCTION__, $y + 1, self::H_BANDA + $this->alturaLinhasCampos($w, $linhas))) {
            return $y - 1;
        }
        $y = $this->tituloBloco($x, $y + 1, $w, 'DESTINATÁRIO / REMETENTE');

        return $this->linhasDeCampos($x, $y, $w, $linhas);
    }

    /**
     * Altura de várias linhas de campos, cada uma com a altura que os valores pedem.
     *
     * @param float $w
     * @param array<int, array<int, array>> $linhas
     * @return float
     */
    protected function alturaLinhasCampos($w, array $linhas)
    {
        $total = 0;
        foreach ($linhas as $campos) {
            $total += $this->alturaCampos($this->largurasCampos($w, $campos), $campos);
        }

        return $total;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param array<int, array<int, array>> $linhas
     * @return float
     */
    protected function linhasDeCampos($x, $y, $w, array $linhas)
    {
        foreach ($linhas as $campos) {
            $y = $this->linhaCampos($x, $y, $w, $campos);
        }

        return $y;
    }

    /**
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function localEntregaDANFE($x = 0, $y = 0)
    {
        return $this->quadroLocal($x, $y, 'INFORMAÇÕES DO LOCAL DE ENTREGA', $this->entrega, __FUNCTION__);
    }

    /**
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function localRetiradaDANFE($x = 0, $y = 0)
    {
        return $this->quadroLocal($x, $y, 'INFORMAÇÕES DO LOCAL DE RETIRADA', $this->retirada, __FUNCTION__);
    }

    /**
     * Local de retirada ou de entrega, na mesma grade do destinatário.
     *
     * @param float $x
     * @param float $y
     * @param string $titulo
     * @param \DOMElement $local
     * @param string $metodo
     * @return float
     */
    protected function quadroLocal($x, $y, $titulo, $local, $metodo)
    {
        $w = $this->larguraBloco();
        $municipio = $this->getTagValue($local, 'xMun');
        if (strtoupper($municipio) === 'EXTERIOR' && $this->getTagValue($local, 'xPais') !== '') {
            $municipio .= ' - ' . $this->getTagValue($local, 'xPais');
        }
        $linhas = [
            [
                ['NOME / RAZÃO SOCIAL', $this->getTagValue($local, 'xNome'), 0.56],
                ['CNPJ / CPF', $this->documento($local), 0.256],
                ['INSCRIÇÃO ESTADUAL', $this->getTagValue($local, 'IE')],
            ],
            [
                ['ENDEREÇO', $this->logradouro($local), 0.46],
                ['BAIRRO / DISTRITO', $this->getTagValue($local, 'xBairro'), 0.24],
                ['CEP', $this->formatField($this->getTagValue($local, 'CEP'), '#####-###')],
            ],
            [
                ['MUNICÍPIO', $municipio, 0.46],
                ['UF', $this->getTagValue($local, 'UF'), 0.08],
                ['FONE / FAX', $this->getTagValue($local, 'fone')],
            ],
        ];
        if (!$this->cabeNaFolha1($metodo, $y + 1, self::H_BANDA + $this->alturaLinhasCampos($w, $linhas))) {
            return $y - 1;
        }
        $y = $this->tituloBloco($x, $y + 1, $w, $titulo);

        return $this->linhasDeCampos($x, $y, $w, $linhas);
    }

    /**
     * Fatura / duplicatas do modelo: a grade fatura/duplicata, vencimento e valor, três por linha. Com
     * `<fat>`, uma linha antes dela leva todos os dados da fatura (MOC 7.0, Anexo II, 3.3.2): número, valor
     * original, desconto e valor líquido.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function fatura($x, $y)
    {
        $fat = isset($this->cobr) ? $this->cobr->getElementsByTagName('fat')->item(0) : null;
        $w = $this->larguraBloco();
        $campos = [];
        if ($fat) {
            // o desconto só tem caixa se a tag vDesc existe (como o "Desconto:" do texto da Danfe)
            $campos = [
                ['FATURA', $this->getTagValue($fat, 'nFat')],
                ['VALOR ORIGINAL', $this->textoNumero($fat, 'vOrig')],
                ['DESCONTO', $this->textoNumero($fat, 'vDesc')],
                ['VALOR LÍQUIDO', $this->textoNumero($fat, 'vLiq')],
            ];
            if ($fat->getElementsByTagName('vDesc')->length === 0) {
                unset($campos[2]);
            }
            $campos = array_values($campos);
        }
        $excede = $this->dup->length > self::MAX_DUPLICATAS;
        $grupos = [];
        $rotulos = ['FATURA/DUPLICATA', 'VENCIMENTO', 'VALOR'];
        if (!$excede) {
            foreach ($this->dup as $dup) {
                $numero = $this->getTagValue($dup, 'nDup');
                $vDup = $this->getTagValue($dup, 'vDup');
                $grupos[] = [
                    $numero === '0' ? '' : $numero,
                    $this->ymdTodmy($this->getTagValue($dup, 'dVenc')),
                    $vDup === '' ? '' : $this->formataDecimal($vDup, 2),
                ];
            }
        }
        $fracoes = $this->fracoesDuplicata($w / 3, $grupos);
        $altura = ($fat ? $this->alturaCampos($this->largurasCampos($w, $campos), $campos) : 0)
            + ($excede ? self::H_CAMPO : $this->alturaGradeEmTres($w, $grupos, $rotulos, $fracoes));
        if (!$this->cabeNaFolha1(__FUNCTION__, $y + 1, self::H_BANDA + $altura)) {
            return $y - 1;
        }
        $y = $this->tituloBloco($x, $y + 1, $w, 'FATURA / DUPLICATAS');
        if ($fat) {
            $y = $this->linhaCampos($x, $y, $w, $campos);
        }
        if ($excede) {
            return $this->avisoDeExcesso($x, $y, $w, 'duplicatas');
        }
        if ($this->dup->length === 0) {
            // só `fat`: a forma de pagamento vem logo depois, como no lugar da fatura na Danfe
            return $this->pagamento($x, $y + 1);
        }

        return $this->gradeEmTres($x, $y, $w, $grupos, $rotulos, $fracoes);
    }

    /**
     * Frações da fatura/duplicata e do vencimento num grupo de três colunas: as do modelo (40% e 30%), e mais
     * largura para o número quando ele não cabe em uma linha em 5 pt, tirada do que sobra ao vencimento e ao
     * valor depois do que eles pedem.
     *
     * @param float $w largura de um grupo
     * @param array<int, string[]> $grupos
     * @return float[]
     */
    protected function fracoesDuplicata($w, array $grupos)
    {
        $maior = ['numero' => 0, 'valor' => 0];
        $this->pdf->setFont($this->fontePadrao, '', DanfeRtcPdf::PISO_FONTE);
        foreach ($grupos as $grupo) {
            $maior['numero'] = max($maior['numero'], $this->pdf->getStringWidth($grupo[0]));
            $maior['valor'] = max($maior['valor'], $this->pdf->getStringWidth($grupo[2]));
        }
        $this->pdf->setFont($this->fontePadrao, '', 7);
        $vencimento = $this->pdf->getStringWidth('00/00/0000') + 2.5;
        $valor = min($maior['valor'] + 2.5, 0.30 * $w);
        $numero = $maior['numero'] + 2.5;
        if ($numero <= 0.40 * $w) {
            return [0.40, 0.30];
        }
        $numero = min($numero, $w - $vencimento - $valor);

        return [$numero / $w, $vencimento / $w];
    }

    /**
     * O quadro sai com duplicatas ou com os dados da fatura (`<fat>`).
     *
     * @return bool
     */
    protected function imprimeFatura()
    {
        return $this->dup->length > 0
            || (isset($this->cobr) && $this->cobr->getElementsByTagName('fat')->length > 0);
    }
    /**
     * Totais em três blocos: produtos e nota, ICMS/IPI e IBS/CBS/IS. Os campos que a Danfe imprime
     * e o modelo não mostra entram no bloco ICMS/IPI só com valor no XML.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function imposto($x, $y)
    {
        if (!$this->cabeNaFolha1(__FUNCTION__, $y + 1, $this->alturaImpostoRtc())) {
            return $y - 1;
        }
        $w = $this->larguraBloco();
        $y = $this->tituloBloco($x, $y + 1, $w, 'TOTAL DOS PRODUTOS E TOTAL DA NOTA');
        $outras = $this->orientacao === 'L' ? 'OUTRAS DESPESAS ACESSÓRIAS' : 'OUTRAS DESPESAS';
        $y = $this->linhaCampos($x, $y, $w, [
            ['VALOR TOTAL DOS PRODUTOS', $this->textoNumero($this->ICMSTot, 'vProd'), 0.22],
            ['VALOR DO FRETE', $this->textoNumero($this->ICMSTot, 'vFrete'), 0.20],
            ['VALOR DO SEGURO', $this->textoNumero($this->ICMSTot, 'vSeg'), 0.20],
            ['DESCONTO', $this->textoNumero($this->ICMSTot, 'vDesc'), 0.18],
            [$outras, $this->textoNumero($this->ICMSTot, 'vOutro')],
        ]);
        $total = [['VALOR TOTAL DA NOTA', $this->textoNumero($this->ICMSTot, 'vNF'), 'estilo' => 'B']];
        if ($this->exibirIcmsInterestadual && $this->valorPositivo($this->ICMSTot, 'vTotTrib')) {
            array_unshift($total, ['TRIBUTOS APROXIMADOS', $this->textoNumero($this->ICMSTot, 'vTotTrib'), 0.22]);
        }
        $y = $this->linhaCampos($x, $y, $w, $total);

        $y = $this->tituloBloco($x, $y + 2, $w, 'TOTAL DO ICMS / IPI');
        $y = $this->linhaCampos($x, $y, $w, [
            ['BASE DE CÁLCULO DO ICMS', $this->textoNumero($this->ICMSTot, 'vBC'), 0.22],
            ['VALOR DO ICMS', $this->textoNumero($this->ICMSTot, 'vICMS'), 0.20],
            ['BASE DE CÁLCULO DO ICMS ST', $this->textoNumero($this->ICMSTot, 'vBCST'), 0.20],
            ['VALOR DO ICMS ST', $this->textoNumero($this->ICMSTot, 'vST'), 0.18],
            ['VALOR DO IPI', $this->textoNumero($this->ICMSTot, 'vIPI')],
        ]);
        foreach ($this->camposIcmsCondicionais() as $linha) {
            $y = $this->linhaCampos($x, $y, $w, $linha);
        }

        $ibs = $this->dom->getElementsByTagName('IBSCBSTot')->item(0);
        $isTot = $this->dom->getElementsByTagName('ISTot')->item(0);
        $y = $this->tituloBloco($x, $y + 2, $w, 'TOTAL DO IBS / CBS / IS');
        $y = $this->linhaCampos($x, $y, $w, [
            ['VALOR DA CBS', $this->textoNumero($ibs, 'vCBS')],
            ['VALOR DO IBS UF', $this->textoNumero($ibs, 'vIBSUF')],
            ['VALOR DO IBS MUNICÍPIO', $this->textoNumero($ibs, 'vIBSMun')],
            ['VALOR DO IMPOSTO SELETIVO', $this->textoNumero($isTot, 'vIS')],
        ]);
        $mono = $this->camposMonoCondicionais();
        if (!empty($mono)) {
            $y = $this->linhaCampos($x, $y, $w, $mono);
        }

        return $y;
    }

    /**
     * Cálculo do ISSQN (antes do transportador, como no modelo) e o transportador, que a NT deixa de
     * imprimir quando a nota não traz dados de transporte (item 4.4). Sem nenhum dos dois devolve
     * $y - 1, o fim do bloco anterior.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function transporte($x, $y)
    {
        $altura = ($this->temIssqn() ? self::H_BANDA + self::H_CAMPO + 1 : 0)
            + ($this->temTransporte() ? self::H_BANDA + 3 * self::H_CAMPO + 1 : 0);
        if ($altura > 0 && !$this->cabeNaFolha1(__FUNCTION__, $y + 1, $altura)) {
            return $y - 1;
        }
        $desenhou = $this->temIssqn();
        if ($desenhou) {
            $w = $this->larguraBloco();
            $y = $this->tituloBloco($x, $y + 1, $w, 'CÁLCULO DO ISSQN');
            $y = $this->linhaCampos($x, $y, $w, [
                ['INSCRIÇÃO MUNICIPAL', $this->getTagValue($this->emit, 'IM'), 0.28],
                ['VALOR TOTAL DOS SERVIÇOS', $this->textoNumero($this->ISSQNtot, 'vServ'), 0.24],
                ['BASE DE CÁLCULO DO ISSQN', $this->textoNumero($this->ISSQNtot, 'vBC'), 0.24],
                ['VALOR DO ISSQN', $this->textoNumero($this->ISSQNtot, 'vISS')],
            ]);
        }
        if ($this->temTransporte()) {
            $y = $this->quadroTransporte($x, $desenhou ? $y + 1 : $y);
            $desenhou = true;
        }

        return $desenhou ? $y : $y - 1;
    }

    /**
     * Com transporta, volume, veículo, reboque ou frete por conta de alguém (modFrete diferente de
     * 9 - sem transporte) há o que mostrar.
     *
     * @return bool
     */
    protected function temTransporte()
    {
        if (!isset($this->transp)) {
            return false;
        }

        return isset($this->transporta)
            || isset($this->veicTransp)
            || isset($this->reboque)
            || $this->temVolume()
            || !in_array($this->getTagValue($this->transp, 'modFrete'), ['', '9']);
    }

    /**
     * Volume com dado a mostrar: algum filho com texto e, nos números (quantidade e pesos), maior que zero.
     * O emissor grava `<vol/>` vazio e volume só com pesos 0.000.
     *
     * @return bool
     */
    protected function temVolume()
    {
        foreach ($this->transp->getElementsByTagName('vol') as $volume) {
            foreach ($volume->childNodes as $filho) {
                $valor = trim($filho->textContent);
                if ($filho->nodeType === XML_ELEMENT_NODE && $valor !== ''
                    && (!in_array($filho->localName, ['qVol', 'pesoL', 'pesoB']) || (float) $valor > 0)
                ) {
                    return true;
                }
            }
        }

        return false;
    }
    /**
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function quadroTransporte($x, $y)
    {
        $w = $this->larguraBloco();
        $veiculo = isset($this->veicTransp) ? $this->veicTransp : $this->reboque;
        $transporta = $this->transporta;
        $volumes = $this->volumesTransportados();
        $y = $this->tituloBloco($x, $y + 1, $w, 'TRANSPORTADOR / VOLUMES TRANSPORTADOS');
        $y = $this->linhaCampos($x, $y, $w, [
            ['RAZÃO SOCIAL', $this->getTagValue($transporta, 'xNome'), 0.30],
            ['FRETE POR CONTA', $this->textoFrete($this->getTagValue($this->transp, 'modFrete')), 0.14],
            ['CÓDIGO ANTT', $this->getTagValue($this->veicTransp, 'RNTC'), 0.14],
            ['PLACA DO VEÍCULO', $this->getTagValue($veiculo, 'placa'), 0.14],
            ['UF', $this->getTagValue($veiculo, 'UF'), 0.08],
            ['CNPJ / CPF', $this->documento($transporta)],
        ]);
        $y = $this->linhaCampos($x, $y, $w, [
            ['ENDEREÇO', $this->getTagValue($transporta, 'xEnder'), 0.40],
            ['MUNICÍPIO', $this->getTagValue($transporta, 'xMun'), 0.24],
            ['UF', $this->getTagValue($transporta, 'UF'), 0.08],
            ['INSCRIÇÃO ESTADUAL', $this->getTagValue($transporta, 'IE')],
        ]);

        return $this->linhaCampos($x, $y, $w, [
            ['QUANTIDADE', $volumes['quantidade'], 0.16],
            ['ESPÉCIE', $volumes['especie'], 0.20],
            ['MARCA', $volumes['marca'], 0.16],
            ['NUMERAÇÃO', $volumes['numeracao'], 0.18],
            ['PESO BRUTO', $volumes['pesoBruto'], 0.15],
            ['PESO LÍQUIDO', $volumes['pesoLiquido']],
        ]);
    }

    /**
     * "0003.500" vira "3.5" e "3.000", "3": sem zeros que sobram nas pontas.
     *
     * @param string $numero
     * @return string
     */
    protected function semZerosSobrando($numero)
    {
        $numero = ltrim($numero, '0');
        if (strpos($numero, '.') !== false) {
            $numero = rtrim(rtrim($numero, '0'), '.');
        }

        return $numero === '' || $numero[0] === '.' ? '0' . $numero : $numero;
    }

    /**
     * Quantidade e pesos somados; espécie, marca e numeração viram VARIAS/VARIOS quando diferem.
     *
     * @return array<string, string>
     */
    protected function volumesTransportados()
    {
        $quantidade = '0';
        $pesoBruto = '0';
        $pesoLiquido = '0';
        $textos = ['esp' => null, 'marca' => null, 'nVol' => null];
        foreach ($this->transp->getElementsByTagName('vol') as $volume) {
            // soma em string: float perderia dígitos e imprimiria em notação científica
            $quantidade = $this->somaDecimal($quantidade, $this->getTagValue($volume, 'qVol'));
            $pesoBruto = $this->somaDecimal($pesoBruto, $this->getTagValue($volume, 'pesoB'));
            $pesoLiquido = $this->somaDecimal($pesoLiquido, $this->getTagValue($volume, 'pesoL'));
            foreach (array_keys($textos) as $tag) {
                $valor = $this->getTagValue($volume, $tag);
                if ($textos[$tag] === null) {
                    $textos[$tag] = $valor;
                } elseif ($textos[$tag] !== $valor) {
                    $textos[$tag] = $tag === 'nVol' ? 'VARIOS' : 'VARIAS';
                }
            }
        }

        return [
            'quantidade' => preg_match('/[1-9]/', $quantidade) ? $this->semZerosSobrando($quantidade) : '',
            'especie' => (string) $textos['esp'],
            'marca' => (string) $textos['marca'],
            'numeracao' => (string) $textos['nVol'],
            'pesoBruto' => preg_match('/[1-9]/', $pesoBruto) ? $this->formataDecimal($pesoBruto, 3) . ' kg' : '',
            'pesoLiquido' => preg_match('/[1-9]/', $pesoLiquido) ? $this->formataDecimal($pesoLiquido, 3) . ' kg' : '',
        ];
    }

    /**
     * @param string $modFrete
     * @return string
     */
    protected function textoFrete($modFrete)
    {
        $textos = [
            '0' => '0 - Remetente',
            '1' => '1 - Destinatário',
            '2' => '2 - Terceiros',
            '3' => '3 - Próprio Remetente',
            '4' => '4 - Próprio Destinatário',
            '9' => '9 - Sem transporte',
        ];

        return isset($textos[$modFrete]) ? $textos[$modFrete] : '';
    }

    /**
     * Já impresso antes do transportador (transporte).
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function issqn($x, $y)
    {
        return $y;
    }

    /**
     * O ISSQN da DanfeRtc vem antes do transportador, já dentro da altura medida.
     *
     * @return bool
     */
    protected function issqnAposAGrade()
    {
        return false;
    }

    /**
     * @return bool
     */
    protected function temIssqn()
    {
        return isset($this->ISSQNtot) && $this->getTagValue($this->ISSQNtot, 'vServ') > 0;
    }

    /**
     * Dados adicionais no pé da folha 1, sempre. O que não couber continua em folhas depois dos itens.
     *
     * @param float $x
     * @param float $y
     * @param float $h
     * @return float
     */
    protected function dadosAdicionais($x, $y, $h)
    {
        $h = $this->hAdicional1;
        $this->quadroDadosAdicionais($x, $this->yDadosAdicionais($h), $h, 1, $this->restoAdicionais['pagina1'], true);

        return $y;
    }

    /**
     * Mede o quadro dos dados adicionais da folha 1 com o que sobra depois dos quadros de cima ($y): a altura
     * que o texto pede (até H_MAX_ADICIONAIS), sem passar do espaço, e no mínimo a faixa com um campo. O que
     * não cabe, informações complementares, reservado ao fisco e QR Code (que pede 22 mm), vai para as folhas
     * de continuação.
     *
     * @param float $y fim dos quadros, onde começa a grade
     * @return void
     */
    protected function planejaDadosAdicionais($y)
    {
        $disponivel = max(self::H_CAMPO, $this->maxH - $this->marginf - self::H_BANDA - ($y + 2));
        $qr = $this->larguraQrCode() > 0;
        $h = min($this->hdadosadic, $disponivel);
        $qrNaContinuacao = $qr && $h < 22;
        if ($qrNaContinuacao) {
            $h = min($this->hAdicionalSemQr, $disponivel);
        }
        $this->hAdicional1 = max(self::H_CAMPO, $h);
        $resto = ['info' => [], 'fisco' => [], 'qr' => $qrNaContinuacao, 'pagina1' => []];
        foreach (['info', 'fisco'] as $campo) {
            $cabem = max(0, (int) floor(($this->hAdicional1 - 5) / ($this->fonteAdicional[$campo] / $this->pdf->k)));
            $resto['pagina1'][$campo] = array_slice($this->linhasAdicionais[$campo], 0, $cabem);
            $resto[$campo] = array_slice($this->linhasAdicionais[$campo], $cabem);
        }
        $this->restoAdicionais = $resto;
    }

    /**
     * Folhas de continuação dos dados adicionais, depois da última folha de itens (MOC 7.0, Anexo II, 3.5): o
     * restante das informações complementares e do reservado ao fisco e, se não coube na folha 1, o QR Code.
     *
     * @return void
     */
    protected function folhasDeDadosAdicionais()
    {
        $pdf = $this->pdf;
        $resto = $this->restoAdicionais;
        do {
            $pdf->addPage($this->orientacao, $this->papel);
            $pdf->setLineWidth(0.1);
            $pdf->setTextColor(0, 0, 0);
            $y = $this->header($this->margesq, $this->margsup, $pdf->page, $this->totalFolhas ?: $pdf->page) + 2;
            $disponivel = $this->maxH - $this->marginf - $y - self::H_BANDA;
            $parte = [];
            $altura = $resto['qr'] ? 22 : self::H_CAMPO;
            foreach (['info', 'fisco'] as $campo) {
                $cabem = max(1, (int) floor(($disponivel - 5) / ($this->fonteAdicional[$campo] / $pdf->k)));
                $parte[$campo] = array_slice($resto[$campo], 0, $cabem);
                $resto[$campo] = array_slice($resto[$campo], $cabem);
                $altura = max($altura, ceil(count($parte[$campo]) * $this->fonteAdicional[$campo] / $pdf->k) + 5);
            }
            $this->quadroDadosAdicionais(
                $this->margesq,
                $y,
                min($disponivel, $altura),
                $pdf->page,
                $parte,
                false,
                $resto['qr']
            );
            $resto['qr'] = false;
        } while (!empty($resto['info']) || !empty($resto['fisco']));
    }

    /**
     * Informações complementares, reservado ao fisco e, se o XML traz o qrCode (infNFeSupl), o quadro do QR Code
     * à direita. Nas folhas de continuação o QR Code só sai se não coube na folha 1.
     *
     * @param float $x
     * @param float $y topo da faixa de título
     * @param float $h altura da caixa
     * @param int $pag
     * @param array $linhas linhas de 'info' e 'fisco' a imprimir
     * @param bool $primeira folha 1
     * @param bool $comQr
     * @return void
     */
    protected function quadroDadosAdicionais($x, $y, $h, $pag, array $linhas, $primeira, $comQr = false)
    {
        $w = $this->larguraUtil($pag);
        $wQr = ($primeira || $comQr) && $this->larguraQrCode() > 0 && $h >= 22 ? $this->larguraQrCode() : 0;
        $wTexto = $wQr > 0 ? $w - $wQr - 2 : $w;
        $this->tituloBloco($x, $y, $wTexto, 'DADOS ADICIONAIS' . ($primeira ? '' : ' (CONTINUAÇÃO)'));
        $y += self::H_BANDA;

        $wInfo = $this->wAdic;
        $wFisco = $wTexto - $wInfo;
        $rotulo = 'RESERVADO AO FISCO';
        $caixas = [
            'info' => [$x, $wInfo, 'INFORMAÇÕES COMPLEMENTARES'],
            'fisco' => [$x + $wInfo, $wFisco, $rotulo . ($primeira ? '' : ' (CONTINUAÇÃO)')],
        ];
        foreach ($caixas as $campo => $caixa) {
            $this->pdf->textBox($caixa[0], $y, $caixa[1], $h, $caixa[2], $this->fonteRotulo(), 'T', 'L', 1, '');
            $aFont = ['font' => $this->fontePadrao, 'size' => $this->fonteAdicional[$campo], 'style' => ''];
            $texto = implode("\n", $linhas[$campo]);
            $this->pdf->textBox($caixa[0], $y + 3, $caixa[1] - 2, $h, $texto, $aFont, 'T', 'L', 0, '', false);
        }
        if ($wQr > 0) {
            $xQr = $x + $wTexto + 2;
            $this->tituloBloco($xQr, $y - self::H_BANDA, $wQr, 'QR CODE');
            $this->pdf->textBox($xQr, $y, $wQr, $h);
            $this->imprimeQrCode($xQr, $y, $wQr, $h);
        }
    }
    /**
     * Texto do quadro "RESERVADO AO FISCO": situação de contingência e infAdFisco.
     *
     * @return string
     */
    protected function textoFisco()
    {
        $xJust = $this->getTagValue($this->ide, 'xJust', 'Justificativa: ');
        $dhCont = $this->getTagValue($this->ide, 'dhCont', ' Entrada em contingência : ');
        $contingencias = [
            4 => 'CONTINGÊNCIA EPEC',
            5 => 'CONTINGÊNCIA FSDA',
            6 => 'CONTINGÊNCIA SVC-AN',
            7 => 'CONTINGÊNCIA SVC-RS',
        ];
        $texto = isset($contingencias[(int) $this->tpEmis])
            ? $contingencias[(int) $this->tpEmis] . "\n" . $dhCont . "\n" . $xJust
            : '';
        $inf = $this->getTagValue($this->infNFe, 'infAdFisco', '');
        if ($texto !== '') {
            $inf = $texto . "\n" . $inf;
        }
        // a mensagem da Sefaz (xMsg, até 255 caracteres) abre o texto do fisco; no rótulo ela encolheria até sumir
        $mensagem = isset($this->nfeProc) ? $this->getTagValue($this->nfeProc, 'xMsg') : '';

        return $mensagem === '' ? $inf : $mensagem . "\n" . $inf;
    }

    /**
     * Largura do quadro do QR Code; zero quando o XML não traz o qrCode (NT 2026.010, itens 4.4 e 4.5).
     *
     * @return float
     */
    protected function larguraQrCode()
    {
        if ($this->textoQrCode() === '') {
            return 0;
        }

        return round($this->larguraUtil(1) * ($this->orientacao === 'P' ? 0.20 : 0.14), 0);
    }

    /**
     * @return string
     */
    protected function textoQrCode()
    {
        return $this->getTagValue($this->dom, 'qrCode');
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @return void
     */
    protected function imprimeQrCode($x, $y, $w, $h)
    {
        $lado = min($h - 2, $w - 2, 19);
        try {
            $barcode = new Barcode();
            $bobj = $barcode->getBarcodeObj('QRCODE,M', $this->textoQrCode(), -4, -4, 'black', [-2, -2, -2, -2])
                ->setBackgroundColor('white');
            $imagem = 'data://text/plain;base64,' . base64_encode($bobj->getPngData());
        } catch (\Exception $e) {
            // qrCode que não cabe no símbolo: o quadro fica vazio, o resto do DANFE sai normal
            return;
        }
        $this->pdf->image($imagem, $x + ($w - $lado) / 2, $y + ($h - $lado) / 2, $lado, $lado, 'PNG');
    }

    /**
     * Quebra as informações complementares e o reservado ao fisco em linhas, em 7 pt, ou em 6 pt se passam de
     * H_MAX_ADICIONAIS. A altura pedida é a maior entre elas, com 22 mm no mínimo se há QR Code; quanto cabe de
     * fato na folha 1 se decide depois dos quadros de cima (planejaDadosAdicionais).
     *
     * @return float
     */
    protected function calculoEspacoVericalDadosAdicionais()
    {
        $wQr = $this->larguraQrCode();
        $wTexto = $this->larguraUtil(1) - ($wQr > 0 ? $wQr + 2 : 0);
        $this->wAdic = round($wTexto * 0.57, 0);
        parent::calculoEspacoVericalDadosAdicionais();
        $textos = ['info' => $this->textoAdic, 'fisco' => $this->textoFisco()];
        $larguras = ['info' => $this->wAdic - 3, 'fisco' => $wTexto - $this->wAdic - 3];
        $pedida = 10;
        foreach ($textos as $campo => $texto) {
            foreach ([7, 6] as $tamanho) {
                $aFont = ['font' => $this->fontePadrao, 'size' => $tamanho, 'style' => ''];
                $this->pdf->getNumLines($texto, $larguras[$campo], $aFont);
                $quebrado = trim($texto);
                $linhas = $this->pdf->wordWrap($quebrado, $larguras[$campo]);
                $necessaria = ceil($linhas * $this->pdf->fontSize) + 5;
                if ($necessaria <= self::H_MAX_ADICIONAIS) {
                    break;
                }
            }
            $this->fonteAdicional[$campo] = $tamanho;
            $this->linhasAdicionais[$campo] = $quebrado === '' ? [] : explode("\n", $quebrado);
            $pedida = max($pedida, min($necessaria, self::H_MAX_ADICIONAIS));
        }
        $this->hAdicionalSemQr = $pedida;

        return max($pedida, $wQr > 0 ? 22 : 0);
    }    /**
     * @return float
     */
    protected function larguraFisco()
    {
        $wQr = $this->larguraQrCode();

        return $this->larguraUtil(1) - ($wQr > 0 ? $wQr + 2 : 0) - $this->wAdic - 2;
    }

    /**
     * Grade em faixa: identificação do item e, ao lado, base, alíquota e valor de cada tributo.
     * Da folha 2 em diante a folha leva sempre ao menos um item, para a paginação terminar.
     *
     * @param float $x
     * @param float $y
     * @param int $nInicio
     * @param float $hmax
     * @param int $pag
     * @param int $totpag
     * @param float $hCabecItens
     * @return float
     */
    protected function itens($x, $y, &$nInicio, $hmax, $pag = 0, $totpag = 0, $hCabecItens = 7)
    {
        $y += 1;
        if ((int) $pag === 1) {
            $this->planejaDadosAdicionais($y);
            $this->medirFolha1($y, $hmax, $pag);
            $proximo = $this->det->item($nInicio);
            if (!empty($this->blocosAdiados)
                || ($proximo !== null && $hmax < $hCabecItens + $this->calculeHeight($proximo))
            ) {
                // Sem lugar para a grade na folha 1: ela começa na seguinte.
                return $y;
            }
        } else {
            // a folha 2 pode ter quadros adiados no alto: a grade usa o que sobra até o pé da folha
            $hmax = min($hmax, $this->maxH - $this->marginf - 5 - ($y + self::H_BANDA + 1));
            $primeiro = $this->det->item($nInicio);
            if ($this->blocosNaFolha > 0 && $primeiro !== null
                && $hmax < $hCabecItens + $this->calculeHeight($primeiro)
            ) {
                // o primeiro item não cabe sob os quadros adiados: a folha 2 fica só com eles
                return $y;
            }
        }
        $oldX = $x;
        $oldY = $y;
        $w = $this->larguraUtil($pag);
        $y = $this->tituloBloco($x, $y, $w, 'DADOS DOS PRODUTOS / SERVIÇOS');
        $hmax += 1;
        $this->pdf->textBox($x, $y, $w, $hmax);
        $this->cabecalhoItens($x, $y, $w);
        $y += self::H_CABECALHO_GRADE;
        $cursor = $x;
        foreach ($this->colunasItem($w) as $i => $largura) {
            if ($i > 0) {
                $this->linhaColuna($cursor, $y, $oldY + self::H_BANDA + $hmax);
            }
            $cursor += $largura;
        }

        $totItens = $this->det->length;
        $i = 0;
        $feitos = 0;
        $hUsado = $hCabecItens;
        foreach ($this->det as $det) {
            if ($i >= $nInicio) {
                $h = $this->calculeHeight($det, false);
                $hUsado += $h;
                if ($feitos > 0 && ($hmax - $hUsado) < 1) {
                    if ($pag == $totpag) {
                        $totpag++;
                    }
                    $nInicio = $i;
                    break;
                }
                if ($feitos > 0) {
                    $this->pdf->line($oldX, $y, $oldX + $w, $y);
                }
                $this->faixaItem($oldX, $y, $w, $h, $det);
                $y += $h;
                $feitos++;
                $this->qtdeItensProc++;
            }
            $i++;
        }

        return $oldY + $hmax;
    }    /**
     * Linha entre as colunas da grade, sólida ou tracejada conforme setUsarLinhaTracejadaSeparacaoItens.
     *
     * @param float $x
     * @param float $y
     * @param float $yFinal
     * @return void
     */
    protected function linhaColuna($x, $y, $yFinal)
    {
        if ($this->usarLinhaTracejadaSeparacaoItens) {
            $this->pdf->dashedVLine($x, $y, 0.1, $yFinal, 100);
            $this->pdf->setDrawColor(0, 0, 0);

            return;
        }
        $this->pdf->line($x, $y, $x, $yFinal);
    }

    /**
     * @param \DOMElement $item
     * @param bool $mostrarUnidadeTributavel
     * @return float
     */
    protected function calculeHeight($item, $mostrarUnidadeTributavel = false)
    {
        return $this->medidaFaixa($item)['h'];
    }

    /**
     * Altura que imposto() desenha, para a estimativa da folha 1 (monta() mede a real e corrige).
     *
     * @return float
     */
    protected function alturaImpostoRtc()
    {
        $linhas = 2 + 1 + count($this->camposIcmsCondicionais()) + 1 + (empty($this->camposMonoCondicionais()) ? 0 : 1);

        return 3 * self::H_BANDA + $linhas * self::H_CAMPO + 5;
    }

    /**
     * Linhas condicionadas do bloco ICMS/IPI (NT 2026.010, item 4.4), com as 4 caixas em posição fixa:
     * FCP e DIFAL, ICMS monofásico e, no fim, os totais que a Danfe imprime e o modelo não tem. A linha
     * só sai com algum valor maior que zero (a lib grava esses totais zerados mesmo sem a operação).
     *
     * @return array<int, array> linhas de [rótulo, valor, fração da largura]
     */
    protected function camposIcmsCondicionais()
    {
        $linhas = [
            $this->linhaCondicional($this->ICMSTot, [
                'vFCP' => ['VALOR DO FCP'],
                'vFCPST' => ['VALOR DO FCP RETIDO POR ST'],
                'vICMSUFDest' => ['VALOR DO DIFAL NA UF DE DESTINO'],
                'vFCPUFDest' => ['VALOR DO FCP NA UF DE DESTINO'],
            ]),
            $this->linhaCondicional($this->ICMSTot, [
                'qBCMono' => ['BC DO ICMS MONOFÁSICO', true],
                'vICMSMono' => ['VALOR DO ICMS MONOFÁSICO'],
                'qBCMonoReten' => ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', true],
                'vICMSMonoReten' => ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO'],
            ]),
            $this->linhaCondicional($this->ICMSTot, [
                'vII' => ['VALOR DO IMPOSTO DE IMPORTAÇÃO'],
                'vICMSUFRemet' => ['VALOR DO ICMS UF DO REMETENTE', false, $this->exibirIcmsInterestadual],
                'vPIS' => ['VALOR DO PIS', false, $this->exibirPIS],
                'vCOFINS' => ['VALOR DA COFINS', false, $this->exibirPIS],
            ]),
        ];

        return array_values(array_filter($linhas));
    }

    /**
     * Linha da monofasia do bloco IBS/CBS/IS (itens 4.1 e 4.4): o par normal e o par por retenção, que o
     * modelo mostra em colunas de larguras diferentes. Sai com algum valor de gMono maior que zero.
     *
     * @return array linha de [rótulo, valor, fração da largura], vazia se não há monofasia
     */
    protected function camposMonoCondicionais()
    {
        if (empty($this->dom)) {
            return [];
        }
        $gMono = $this->primeiroFilho($this->dom->getElementsByTagName('IBSCBSTot')->item(0), 'gMono');

        return $this->linhaCondicional($gMono, [
            'vIBSMono' => ['VALOR DO IBS MONOFÁSICO'],
            'vCBSMono' => ['VALOR DA CBS MONOFÁSICA'],
            'vIBSMonoReten' => ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO'],
            'vCBSMonoReten' => ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO'],
        ], [0.251, 0.173, 0.327]);
    }

    /**
     * Uma linha condicionada: sai inteira se algum campo tem valor maior que zero. Cada caixa leva o valor
     * do XML como está, e fica em branco se a tag não existe (ou se a flag do campo está desligada).
     *
     * @param \DOMNode|null $no
     * @param array<string, array> $campos tag => [rótulo, quantidade?, ativo?]
     * @param float[] $fracoes largura relativa das três primeiras caixas
     * @return array linha de [rótulo, valor, fração da largura], vazia se nenhum campo tem valor
     */
    protected function linhaCondicional($no, array $campos, array $fracoes = [0.25, 0.224, 0.25])
    {
        $linha = [];
        $algum = false;
        foreach ($campos as $tag => $def) {
            $ativo = !isset($def[2]) || $def[2];
            $algum = $algum || ($ativo && $this->valorPositivo($no, $tag));
            $valor = !$ativo ? '' : (!empty($def[1])
                ? $this->textoQuantidade($no, $tag)
                : $this->textoNumero($no, $tag));
            $linha[] = [$def[0], $valor, isset($fracoes[count($linha)]) ? $fracoes[count($linha)] : null];
        }

        return $algum ? $linha : [];
    }




    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return bool
     */
    protected function valorPositivo($node, $tag)
    {
        $campo = $this->primeiroFilho($node, $tag);

        return !empty($campo) && (float) $campo->nodeValue > 0;
    }

    /**
     * Faixa de título do bloco: primeira linha do quadro, com fundo cinza claro e borda.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param string $texto
     * @return float
     */
    protected function tituloBloco($x, $y, $w, $texto)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->fundoCinza($x, $y, $w, self::H_BANDA, '', $aFont);
        // 0,15 mm acima: centraliza as maiúsculas de 7 pt na faixa
        $this->pdf->textBox($x, $y + 0.15, $w, self::H_BANDA, $texto, $aFont, 'T', 'L', 0, '');

        return $y + self::H_BANDA;
    }

    /**
     * Quadro com borda e o fundo cinza claro da faixa de título.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $texto
     * @param array $aFont
     * @param bool $forca encolhe o texto até caber numa linha
     * @param string $vAlign
     * @param string $hAlign
     * @return void
     */
    protected function fundoCinza($x, $y, $w, $h, $texto, $aFont, $forca = true, $vAlign = 'T', $hAlign = 'L')
    {
        $this->pdf->setFillColor(self::COR_BANDA[0], self::COR_BANDA[1], self::COR_BANDA[2]);
        $this->pdf->textBox($x, $y, $w, $h, $texto, $aFont, $vAlign, $hAlign, 1, '', $forca, 0, 0, true);
        $this->pdf->setFillColor(255, 255, 255);
    }

    /**
     * Rótulo de campo: 6 pt, cinza.
     *
     * @return array
     */
    protected function fonteRotulo()
    {
        return ['font' => $this->fontePadrao, 'size' => 6, 'style' => '', 'color' => self::COR_ROTULO];
    }

    /**
     * Valor de campo: 7 pt, regular.
     *
     * @param int $tamanho
     * @param string $estilo
     * @return array
     */
    protected function fonteValor($tamanho = 7, $estilo = '')
    {
        return [
            'font' => $this->fontePadrao,
            'size' => $tamanho,
            'style' => $estilo,
            'piso' => DanfeRtcPdf::PISO_FONTE,
        ];
    }

    /**
     * Uma linha de campos. Cada campo é [rótulo, valor, fração da largura], e 'estilo' => 'B' põe rótulo e
     * valor em negrito: sem fração os campos dividem a linha por igual; o último fica com o que sobra, e a
     * linha fecha na largura $w.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param array<int, array> $campos
     * @param float $h
     * @return float
     */
    protected function linhaCampos($x, $y, $w, array $campos, $h = self::H_CAMPO)
    {
        $larguras = $this->largurasCampos($w, $campos);
        $h = $this->alturaCampos($larguras, $campos, $h);
        $cursor = $x;
        foreach ($campos as $i => $campo) {
            $this->caixa($cursor, $y, $larguras[$i], $h, $campo[0], $campo[1], $campo['estilo'] ?? '');
            $cursor += $larguras[$i];
        }

        return $y + $h;
    }

    /**
     * Larguras dos campos de uma linha: a fração de cada um, e o último fica com o que sobra.
     *
     * @param float $w
     * @param array<int, array> $campos
     * @return float[]
     */
    protected function largurasCampos($w, array $campos)
    {
        $n = count($campos);
        $larguras = [];
        $usado = 0;
        foreach ($campos as $i => $campo) {
            $largura = $i === $n - 1 ? $w - $usado : $w * (isset($campo[2]) ? $campo[2] : 1 / $n);
            $larguras[] = $largura;
            $usado += $largura;
        }

        return $larguras;
    }

    /**
     * Altura da linha de campos: $h, ou mais quando um valor não cabe em uma linha nem na fonte mínima (5 pt) e
     * precisa quebrar; a linha cresce uma linha de texto por quebra, e nada é cortado.
     *
     * @param float[] $larguras
     * @param array<int, array> $campos
     * @param float $h
     * @return float
     */
    protected function alturaCampos(array $larguras, array $campos, $h = self::H_CAMPO)
    {
        $altura = $h;
        foreach ($campos as $i => $campo) {
            $altura = max($altura, $this->alturaCaixa($larguras[$i], $campo[1], $campo['estilo'] ?? ''));
        }

        return $altura;
    }

    /**
     * Altura da caixa para o valor: a de um campo (H_CAMPO) mais uma linha de texto por quebra.
     *
     * @param float $w
     * @param string $valor
     * @param string $estilo
     * @return float
     */
    protected function alturaCaixa($w, $valor, $estilo = '')
    {
        $medida = $this->pdf->medirTexto($valor, $w, $this->fonteValor(7, $estilo));

        return self::H_CAMPO + (count($medida['linhas']) - 1) * $medida['passo'];
    }

    /**
     * Campo: rótulo pequeno e cinza no alto e valor abaixo, os dois à esquerda; regulares, ou em negrito.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $titulo
     * @param string $valor
     * @param string $estilo '' ou 'B'
     * @return void
     */
    protected function caixa($x, $y, $w, $h, $titulo, $valor, $estilo = '')
    {
        $this->pdf->textBox($x, $y, $w, $h, $titulo, ['style' => $estilo] + $this->fonteRotulo(), 'T', 'L', 1, '');
        $this->pdf->textBox($x, $y, $w, $h, $valor, $this->fonteValor(7, $estilo), 'B', 'L', 0, '');
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @return void
     */
    protected function cabecalhoItens($x, $y, $w)
    {
        $cols = $this->colunasItem($w);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => 'B'];
        $h = self::H_CABECALHO_GRADE;
        $labels = [
            "DESCRIÇÃO DO PRODUTO / SERVIÇO",
            $this->rotuloCst() . " / CFOP",
            "QTD / UN",
            "VLR UNIT",
            "VLR TOTAL",
            "BASES DE CÁLCULO",
            "ALÍQUOTAS",
            "VALOR DOS TRIBUTOS",
        ];
        foreach ($cols as $i => $largura) {
            // a descrição fica numa linha só (o texto encolhe); as demais quebram, como "CST / CFOP"
            $this->fundoCinza($x, $y, $largura, $h, $labels[$i], $aFont, $i === 0, 'C', 'C');
            $x += $largura;
        }
    }

    /**
     * Uma faixa por item: identificação à esquerda e as linhas de tributo à direita; o bloco
     * de veículo novo, quando há, ocupa a largura toda sob a faixa.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param \DOMElement $det
     * @return void
     */
    protected function faixaItem($x, $y, $w, $h, $det)
    {
        $medida = $this->medidaFaixa($det);
        $cols = $this->colunasItem($w);
        $lh = $medida['lh'];
        $hMiolo = $medida['hMiolo'];
        $prod = $det->getElementsByTagName('prod')->item(0);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $aFontInfo = $aFont + ['color' => self::COR_ROTULO];

        $this->pdf->textBox($x, $y, $cols[0], $medida['hNome'], $medida['nome'], $aFont, 'T', 'L', 0, '', false);
        if ($medida['info'] !== '') {
            // false: quebra em linhas mantendo a fonte; o padrão (true) encolhe a fonte até caber numa linha.
            $this->pdf->textBox(
                $x,
                $y + $medida['hNome'],
                $cols[0],
                $medida['hInfo'],
                $medida['info'],
                $aFontInfo,
                'T',
                'L',
                0,
                '',
                false
            );
        }
        $this->pdf->textBox($x, $y + $hMiolo - $lh, $cols[0], $lh, $medida['rodape'], $aFontInfo, 'B', 'R', 0, '');

        $xCst = $x + $cols[0];
        $this->linhaPontilhada($xCst, $y, $cols[1], $lh, $this->rotuloCst(), $this->cstItem($det), false);
        $this->linhaPontilhada($xCst, $y + $lh, $cols[1], $lh, 'CFOP', $this->getTagValue($prod, 'CFOP'), false);

        $xQtd = $xCst + $cols[1];
        $xUnit = $xQtd + $cols[2];
        $xTotal = $xUnit + $cols[3];
        $r = $this->textoItem($xQtd, $y, $cols[2], $lh, $this->quantidade($prod, 'qCom'), 'C');
        $this->textoItem($xQtd, $y + $r * $lh, $cols[2], $lh, $this->unidade($prod, 'uCom'), 'C', $aFontInfo);
        $this->textoItem($xUnit, $y, $cols[3], $lh, $this->valorUnitario($prod, 'vUnCom'), 'R');
        $this->textoItem($xTotal, $y, $cols[4], $lh, $this->textoNumero($prod, 'vProd'), 'R');
        if ($medida['tributavel']) {
            // unidade tributável diferente da comercial (a Danfe imprime nas mesmas colunas)
            $yTrib = $y + $medida['linhasComerciais'] * $lh;
            $r = $this->textoItem($xQtd, $yTrib, $cols[2], $lh, $this->quantidade($prod, 'qTrib'), 'C');
            $this->textoItem($xQtd, $yTrib + $r * $lh, $cols[2], $lh, $this->unidade($prod, 'uTrib'), 'C', $aFontInfo);
            $this->textoItem($xUnit, $yTrib, $cols[3], $lh, $this->valorUnitario($prod, 'vUnTrib'), 'R');
        }

        $xBase = $xTotal + $cols[4];
        $xAliq = $xBase + $cols[5];
        $xValor = $xAliq + $cols[6];
        $colunas = [[$xBase, $cols[5]], [$xAliq, $cols[6]], [$xValor, $cols[7]]];
        foreach (array_values($medida['tributos']) as $c => $linhas) {
            $linhaAtual = 0;
            foreach ($linhas as $linha) {
                $yLinha = $y + ($linhaAtual * $lh);
                $linhaAtual += $this->linhaTributo($colunas[$c][0], $yLinha, $colunas[$c][1], $lh, $linha);
            }
        }

        if ($medida['hVeiculo'] > 0) {
            $yVeiculo = $y + $hMiolo + 0.8;
            $this->pdf->line($x, $y + $hMiolo + 0.4, $x + $w, $y + $hMiolo + 0.4);
            // o bloco vai até o pé da faixa e fecha com uma linha: as colunas da grade continuam abaixo dele
            $this->blocoVeiculoNovo($x, $yVeiculo, $w, $y + $h - $yVeiculo - 0.3, $medida['veiculo']);
            $this->pdf->line($x, $y + $h, $x + $w, $y + $h);
        }
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $texto
     * @param string $alinhamento
     * @param array|null $aFont
     * @return int linhas da grade que o texto ocupou
     */
    protected function textoItem($x, $y, $w, $h, $texto, $alinhamento, $aFont = null)
    {
        $aFont = $aFont ?: ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $aFont += ['piso' => DanfeRtcPdf::PISO_FONTE];
        $medida = $this->pdf->medirTexto($texto, $w, $aFont);
        if (count($medida['linhas']) === 1) {
            $this->pdf->textBox($x, $y, $w, $h, $texto, $aFont, 'T', $alinhamento, 0, '');

            return 1;
        }
        // não cabe nem no piso: quebra em linhas, uma por linha da grade
        foreach ($medida['linhas'] as $i => $linha) {
            $this->pdf->textBox($x, $y + $i * $h, $w, $h, $linha[0], $aFont, 'T', $alinhamento, 0, '');
        }

        return count($medida['linhas']);
    }

    /**
     * Quantas linhas da grade um valor numérico ocupa na coluna: uma, ou mais quando nem em 5 pt cabe.
     *
     * @param string $texto
     * @param float $w
     * @return int
     */
    protected function linhasDoTexto($texto, $w)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => '', 'piso' => DanfeRtcPdf::PISO_FONTE];

        return count($this->pdf->medirTexto($texto, $w, $aFont)['linhas']);
    }

    /**
     * Rótulo, pontos e valor ocupando a largura da coluna: "ICMS..........525,00".
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $rotulo
     * @param string $valor
     * @param bool $cinza rótulo e pontos em cinza, como os tributos do modelo
     * @param float $tamMax fonte maior que a linha pode usar (as metades de um par usam a mesma)
     * @return int
     */
    protected function linhaPontilhada($x, $y, $w, $h, $rotulo, $valor, $cinza = true, $tamMax = 6)
    {
        $medida = $this->medidaPontilhada($w, $rotulo, $valor, $tamMax);
        $aFont = ['font' => $this->fontePadrao, 'size' => $medida['tam'], 'style' => ''];
        $aFontRotulo = $cinza ? $aFont + ['color' => self::COR_ROTULO] : $aFont;
        $this->pdf->textBox($x, $y, $w, $h, $rotulo, $aFontRotulo, 'T', 'L', 0, '');
        if ($medida['rows'] > 1) {
            // rótulo, pontos e valor não cabem na coluna: o valor desce para a linha de baixo, à direita
            foreach ($medida['valor']['linhas'] as $i => $linha) {
                $aValor = ['font' => $this->fontePadrao, 'size' => $linha[1], 'style' => ''];
                $this->pdf->textBox($x, $y + ($i + 1) * $h, $w, $h, $linha[0], $aValor, 'T', 'R', 0, '');
            }

            return $medida['rows'];
        }
        if ($medida['pontos'] > 0) {
            // os pontos são um trecho à parte, em cinza mais claro, logo depois do rótulo
            $this->pdf->setFont($this->fontePadrao, '', $medida['tam']);
            $wRotulo = $this->pdf->getStringWidth($rotulo);
            $aFontPontos = $aFont + ['color' => self::COR_PONTOS];
            $pontos = str_repeat('.', $medida['pontos']);
            $this->pdf->textBox($x + $wRotulo, $y, $w - $wRotulo, $h, $pontos, $aFontPontos, 'T', 'L', 0, '');
        }
        $this->pdf->textBox($x, $y, $w, $h, $valor, $aFont, 'T', 'R', 0, '');

        return 1;
    }

    /**
     * Como "ROTULO.....valor" cabe na largura: em 6 pt com os pontos que sobram (até zero); se nem sem pontos
     * cabe, em 5 pt; e se ainda não cabe, o rótulo fica numa linha e o valor, à direita, na de baixo (quebrado
     * quando nem sozinho cabe em 5 pt).
     *
     * @param float $w largura da coluna
     * @param string $rotulo
     * @param string $valor
     * @param float $tamMax
     * @return array{rows: int, tam: float, pontos: int, valor: ?array}
     */
    protected function medidaPontilhada($w, $rotulo, $valor, $tamMax = 6)
    {
        foreach (array_unique([$tamMax, DanfeRtcPdf::PISO_FONTE]) as $tam) {
            $this->pdf->setFont($this->fontePadrao, '', $tam);
            $ponto = $this->pdf->getStringWidth('.');
            $texto = $this->pdf->getStringWidth($rotulo) + $this->pdf->getStringWidth($valor);
            $sobra = $w - self::FOLGA_PONTILHADA - $texto;
            if ($sobra >= 0) {
                return ['rows' => 1, 'tam' => $tam, 'pontos' => (int) floor(($sobra + 0.1) / $ponto), 'valor' => null];
            }
        }
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => '', 'piso' => DanfeRtcPdf::PISO_FONTE];
        $valorMedido = $this->pdf->medirTexto($valor, $w, $aFont);

        return ['rows' => 1 + count($valorMedido['linhas']), 'tam' => 6, 'pontos' => 0, 'valor' => $valorMedido];
    }

    /**
     * Uma linha de tributo: um item ocupa a coluna toda; um par divide a coluna ao meio, com " / ",
     * e as duas metades na mesma fonte.
     * Devolve quantas linhas da grade ela ocupou (o valor que não cabe desce para a de baixo).
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param array<int, array{0: string, 1: string}> $linha
     * @return int
     */
    protected function linhaTributo($x, $y, $w, $h, array $linha)
    {
        if (count($linha) === 1) {
            return $this->linhaPontilhada($x, $y, $w, $h, $linha[0][0], $linha[0][1]);
        }
        $meia = ($w - self::SEPARADOR_PAR) / 2;
        $tam = $this->tamanhoDoPar($linha[0], $linha[1], $meia - self::FOLGA_PONTILHADA) ?: 6;
        $this->linhaPontilhada($x, $y, $meia, $h, $linha[0][0], $linha[0][1], true, $tam);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => '', 'color' => self::COR_ROTULO];
        // a barra é mais estreita que o vão: a caixa dela, centrada no vão, é larga para a fonte não encolher
        $this->pdf->textBox($x + $meia + self::SEPARADOR_PAR / 2 - 1.5, $y, 3, $h, '/', $aFont, 'T', 'C', 0, '');
        $this->linhaPontilhada($x + $meia + self::SEPARADOR_PAR, $y, $meia, $h, $linha[1][0], $linha[1][1], true, $tam);

        return 1;
    }

    /**
     * Linhas da grade que as linhas de tributo de uma coluna ocupam.
     *
     * @param array<int, array<int, array{0: string, 1: string}>> $linhas
     * @param float $w
     * @return int
     */
    protected function linhasDaColuna(array $linhas, $w)
    {
        $total = 0;
        foreach ($linhas as $linha) {
            $total += count($linha) === 1 ? $this->medidaPontilhada($w, $linha[0][0], $linha[0][1])['rows'] : 1;
        }

        return $total;
    }

    /**
     * Dados do veículo novo (0 km), em 5 pt e três colunas de texto sob o item.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string[] $linhas
     * @return void
     */
    protected function blocoVeiculoNovo($x, $y, $w, $h, array $linhas)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 5, 'style' => '', 'piso' => 5];
        $wCol = $w / 3;
        // apaga as linhas de coluna da grade sob o bloco, que ocupa a largura toda
        $this->pdf->rect($x + 0.1, $y - 0.3, $w - 0.2, $h + 0.6, 'F');
        foreach (array_chunk($linhas, (int) ceil(count($linhas) / 3)) as $c => $grupo) {
            $this->pdf->textBox($x + $c * $wCol, $y, $wCol, $h, implode("\n", $grupo), $aFont, 'T', 'L', 0, '');
        }
    }

    /**
     * Altura da faixa desenhada por faixaItem().
     *
     * @param \DOMElement $det
     * @return array<string, mixed> h, hMiolo, lh, hNome, hInfo, hVeiculo, nome, info, rodape,
     *                              veiculo, tributavel e tributos
     */
    protected function medidaFaixa($det)
    {
        $cols = $this->colunasItem($this->larguraUtil(1));
        $wDesc = max(10, $cols[0] - 1);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $lh = 2.8;
        $prod = $det->getElementsByTagName('prod')->item(0);
        // xProd e o complemento (infAdProd, lote, ANVISA, impostos e FCI, como na Danfe) vêm de descricaoProduto()
        $partes = $prod ? explode("\n    ", $this->descricaoProduto($det), 2) : [''];
        $nome = $partes[0];
        $info = isset($partes[1]) ? trim($partes[1]) : '';
        $codigo = $prod ? $this->getTagValue($prod, 'cProd') : '';
        // O modelo da NT não tem a coluna do código, que o MOC (Anexo II, 3.1.7) não deixa suprimir:
        // vai no início da descrição, que quebra em linhas sem encolher a fonte.
        $nome = $codigo === '' ? $nome : $codigo . ' - ' . $nome;
        // O textBox sem $force avança uma linha por tamanho da fonte (fontSize, em mm): as alturas
        // saem da fonte usada, não de um valor fixo. A 1ª linha do nome ocupa a linha da grade ($lh).
        $nNome = max(1, (int) $this->pdf->getNumLines($nome, $wDesc, $aFont));
        $hNome = $lh + ($nNome - 1) * $this->pdf->fontSize;
        $nInfo = $info === '' ? 0 : max(1, (int) $this->pdf->getNumLines($info, $wDesc, $aFont));
        $hInfo = $nInfo * $this->pdf->fontSize;
        $tributos = $this->tributosItem($det);
        $tributavel = $prod && $this->mostrarUnidadeTributavel($prod);
        $hTexto = $hNome + $hInfo;
        $hNcm = $lh;
        // Linhas da grade nas colunas de quantidade, unitário e total; o valor que não cabe nem em 5 pt quebra.
        $comerciais = 2;
        $tribut = 0;
        if ($prod) {
            $comerciais = max(
                2,
                $this->linhasDoTexto($this->quantidade($prod, 'qCom'), $cols[2]) + 1,
                $this->linhasDoTexto($this->valorUnitario($prod, 'vUnCom'), $cols[3]),
                $this->linhasDoTexto($this->textoNumero($prod, 'vProd'), $cols[4])
            );
            if ($tributavel) {
                $tribut = max(
                    2,
                    $this->linhasDoTexto($this->quantidade($prod, 'qTrib'), $cols[2]) + 1,
                    $this->linhasDoTexto($this->valorUnitario($prod, 'vUnTrib'), $cols[3])
                );
            }
        }
        // Só as linhas que existem no XML: item sem tributo fica com a altura da descrição.
        $hTax = max(
            $comerciais + $tribut,
            $this->linhasDaColuna($tributos['bases'], $cols[5]),
            $this->linhasDaColuna($tributos['aliquotas'], $cols[6]),
            $this->linhasDaColuna($tributos['valores'], $cols[7])
        ) * $lh;
        $hMiolo = max($hTexto + $hNcm, $hTax);
        $veiculo = $prod ? $this->itemVeiculoNovo($prod) : '';
        $linhasVeiculo = $veiculo === '' ? [] : explode("\n", $veiculo);
        $hVeiculo = 0;
        if (!empty($linhasVeiculo)) {
            // três colunas de texto em 5 pt; a linha que não cabe na coluna quebra, e o bloco cresce
            $aVeiculo = ['font' => $this->fontePadrao, 'size' => 5, 'style' => '', 'piso' => 5];
            foreach (array_chunk($linhasVeiculo, (int) ceil(count($linhasVeiculo) / 3)) as $grupo) {
                $hVeiculo = max(
                    $hVeiculo,
                    $this->pdf->medirTexto(implode("\n", $grupo), $this->larguraUtil(1) / 3, $aVeiculo)['altura']
                );
            }
            $hVeiculo = max($hVeiculo, ceil(count($linhasVeiculo) / 3) * (5 / $this->pdf->k)) + 1;
        }

        return [
            'h' => round($hMiolo + ($hVeiculo > 0 ? $hVeiculo + 0.8 : 0) + 1.2, 2),
            'hMiolo' => $hMiolo,
            'lh' => $lh,
            'hNome' => $hNome,
            'hInfo' => $hInfo,
            'hVeiculo' => $hVeiculo,
            'nome' => $nome,
            'info' => $info,
            'rodape' => $this->rodapeItem($det),
            'veiculo' => $linhasVeiculo,
            'linhasComerciais' => $comerciais,
            'tributavel' => $tributavel,
            'tributos' => $tributos,
        ];
    }

    /**
     * A Danfe imprime a unidade tributável quando ela difere da comercial no valor unitário.
     *
     * @param \DOMElement $prod
     * @return bool
     */
    protected function mostrarUnidadeTributavel($prod)
    {
        $uTrib = $prod->getElementsByTagName('uTrib')->item(0);
        $qTrib = $prod->getElementsByTagName('qTrib')->item(0);
        if ($this->ocultarUnidadeTributavel || empty($uTrib) || empty($qTrib)) {
            return false;
        }
        $vUnCom = $this->formataDecimal($this->getTagValue($prod, 'vUnCom'), 2);
        $vUnTrib = $this->formataDecimal($this->getTagValue($prod, 'vUnTrib'), 2);

        return $vUnCom !== $vUnTrib;
    }

    /**
     * Quantidade com as casas de setQComCasasDec.
     *
     * @param \DOMElement $prod
     * @param string $tag
     * @return string
     */
    protected function quantidade($prod, $tag)
    {
        $valor = $this->getTagValue($prod, $tag);

        return $valor === '' ? '' : $this->formataDecimal($valor, $this->qComCasasDec);
    }

    /**
     * Valor unitário com as casas de setVUnComCasasDec.
     *
     * @param \DOMElement $prod
     * @param string $tag
     * @return string
     */
    protected function valorUnitario($prod, $tag)
    {
        $valor = $this->getTagValue($prod, $tag);

        return $valor === '' ? '' : $this->formataDecimal($valor, $this->vUnComCasasDec);
    }

    /**
     * @param \DOMElement $prod
     * @param string $tag
     * @return string
     */
    protected function unidade($prod, $tag)
    {
        $un = $this->getTagValue($prod, $tag);

        return $un;
    }

    /**
     * Colunas da grade em mm. Descrição, QTD, UNIT e TOTAL seguem o modelo da NT (retrato, pág. 8; paisagem,
     * pág. 9) e a CST / CFOP cresce o que "CFOP.5102" e "CSOSN.0/101" pedem em 6 pt. O resto da largura vai
     * para BASES, ALÍQUOTAS e VALOR DOS TRIBUTOS, em proporção ao que cada uma pede para os pares de tributos
     * caberem em uma linha ("IBS MUN..0,00% / IS..5,00%") e as bases até "IBS / CBS...9.999.999,99"; se o resto
     * não dá para as três, as bases ficam no mínimo, as alíquotas com o que pedem e os valores com o resto.
     *
     * @param float $w
     * @return float[]
     */
    protected function colunasItem($w)
    {
        $paisagem = $this->orientacao === 'L';
        $partes = $paisagem ? [0.323, 0.066, 0.076, 0.0765, 0.066] : [0.21, 0.062, 0.075, 0.087, 0.087];
        $largura = function ($texto) {
            return $this->pdf->getStringWidth($texto);
        };
        $this->pdf->setFont($this->fontePadrao, '', 6);
        $ponto = $largura('.');
        $minimo = 2.2 + 2 * $ponto + max(
            $largura($this->rotuloCst()) + $largura('0/000'),
            $largura('CFOP') + $largura('0000')
        );
        $partes[1] = max($partes[1], $minimo / $w);
        $cols = [];
        foreach ($partes as $parte) {
            $cols[] = round($w * $parte, 1);
        }
        // o que cada coluna de tributos pede, em mm
        $par = function ($itens) use ($largura, $ponto) {
            $meia = 0;
            foreach ($itens as $item) {
                $meia = max($meia, $largura($item[0]) + $largura($item[1]) + $ponto);
            }

            return 2 * ($meia + self::FOLGA_PONTILHADA) + self::SEPARADOR_PAR + 0.05;
        };
        // Simples (CSOSN) não tem IPI nem imposto seletivo: os pares são CBS / IBS UF, e os valores de
        // combustível (CBS 1.053,00) é que pedem largura; no regime normal, o pior par é "IBS MUN 0,00% / IS".
        if ($this->rotuloCst() === 'CSOSN') {
            $aliquotas = [['CBS', '0,00%'], ['IBS UF', '0,00%']];
            $valores = [['CBS', '0.000,00'], ['IBS UF', '0.000,00']];
        } else {
            $aliquotas = [['ICMS', '00,00%'], ['CBS', '0,00%'], ['IBS MUN', '0,00%'], ['IS', '00,00%']];
            $valores = [['ICMS', '00,00'], ['CBS', '0,00'], ['IBS UF', '0,00'], ['IBS MUN', '0,00'], ['IS', '00,00']];
        }
        $pedem = [
            self::FOLGA_PONTILHADA + $largura('IBS / CBS') + $largura('9.999.999,99') + $ponto,
            $par($aliquotas),
            $par($valores),
        ];
        $resto = $w - array_sum($cols);
        if (array_sum($pedem) <= $resto) {
            $fator = $resto / array_sum($pedem);
            $tributos = array_map(function ($pede) use ($fator) {
                return round($pede * $fator, 1);
            }, $pedem);
        } else {
            // sem lugar para tudo: as bases ficam no mínimo, as alíquotas com o que pedem e os valores com o resto
            $tributos = [round($pedem[0], 1), round($pedem[1], 1), 0];
        }
        $cols[] = $tributos[0];
        $cols[] = $tributos[1];
        $cols[] = $w - array_sum($cols);

        return $cols;
    }

    /**
     * Base, alíquota e valor do item no modelo da NT 2026.010 (item 4.3): cada linha
     * leva o rótulo do tributo e só entra o que existe no XML. Bases uma por linha;
     * alíquotas e valores em pares, na ordem do modelo (ICMS, CBS, IBS UF, IPI,
     * IBS MUN, IS). Monofasia (CST 620) vem de gIBSCBSMono, que não tem gIBSCBS.
     * Cada linha é uma lista de [rótulo, valor]: um item, ou um par que divide a coluna.
     *
     * @param \DOMElement $det
     * @return array{bases: array, aliquotas: array, valores: array}
     */
    protected function tributosItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $icms = $imposto ? $imposto->getElementsByTagName('ICMS')->item(0) : null;
        $ipi = $imposto ? $imposto->getElementsByTagName('IPI')->item(0) : null;
        $is = $this->primeiroFilho($imposto, 'IS');
        $ibscbs = $this->primeiroFilho($imposto, 'IBSCBS');
        $gIbsCbs = $this->primeiroFilho($ibscbs, 'gIBSCBS');
        $gIbsUf = $this->primeiroFilho($gIbsCbs, 'gIBSUF');
        $gIbsMun = $this->primeiroFilho($gIbsCbs, 'gIBSMun');
        $gCbs = $this->primeiroFilho($gIbsCbs, 'gCBS');

        $bases = [
            ['ICMS', $this->textoNumero($icms, 'vBC')],
            ['IBS / CBS', $this->textoNumero($gIbsCbs, 'vBC')],
            ['IS', $this->textoNumero($is, 'vBCIS')],
            ['IPI', $this->textoNumero($ipi, 'vBC')],
        ];
        $aliquotas = [
            ['ICMS', $this->textoPercentual($icms, 'pICMS')],
            ['CBS', $this->textoPercentual($gCbs, 'pCBS')],
            ['IBS UF', $this->textoPercentual($gIbsUf, 'pIBSUF')],
            ['IPI', $this->textoPercentual($ipi, 'pIPI')],
            ['IBS MUN', $this->textoPercentual($gIbsMun, 'pIBSMun')],
            ['IS', $this->textoPercentual($is, 'pIS')],
        ];
        $valores = [
            ['ICMS', $this->textoNumero($icms, 'vICMS')],
            ['CBS', $this->textoNumero($gCbs, 'vCBS')],
            ['IBS UF', $this->textoNumero($gIbsUf, 'vIBSUF')],
            ['IPI', $this->textoNumero($ipi, 'vIPI')],
            ['IBS MUN', $this->textoNumero($gIbsMun, 'vIBSMun')],
            ['IS', $this->textoNumero($is, 'vIS')],
        ];
        $prod = $det->getElementsByTagName('prod')->item(0);
        $unidade = $prod ? $this->getTagValue($prod, 'uTrib') : '';
        $grupos = $this->tributosMonoItem($this->primeiroFilho($ibscbs, 'gIBSCBSMono'), $unidade);
        $grupos[0] = [
            array_merge($bases, $grupos[0][0]),
            array_merge($aliquotas, $grupos[0][1]),
            array_merge($valores, $grupos[0][2]),
        ];
        // Os grupos seguem um atrás do outro: a retenção sobe para o lado do último tributo normal.
        $itens = [[], [], []];
        foreach ($grupos as $grupo) {
            foreach ($grupo as $i => $coluna) {
                $itens[$i] = array_merge($itens[$i], $coluna);
            }
        }
        $cols = $this->colunasItem($this->larguraUtil(1));

        return [
            'bases' => $this->linhasRotuladas($itens[0]),
            'aliquotas' => $this->linhasRotuladas($itens[1], $cols[6]),
            'valores' => $this->linhasRotuladas($itens[2], $cols[7]),
        ];
    }

    /**
     * Monofasia do item em três grupos de [bases, alíquotas, valores]: padrão, retenção
     * (gMonoReten) e retido anteriormente (gMonoRet). Ad valorem traz base em R$ e
     * alíquota %; ad rem, quantidade e R$ por unidade. O padrão segue a ordem do modelo.
     *
     * @param \DOMElement|null $mono gIBSCBSMono
     * @param string $unidade uTrib do item: unidade da base e da alíquota ad rem
     * @return array<int, array<int, array<int, array{0: string, 1: string}>>>
     */
    protected function tributosMonoItem($mono, $unidade = '')
    {
        $vazio = [[[], [], []], [[], [], []], [[], [], []]];
        if (empty($mono)) {
            return $vazio;
        }
        $ibs = $this->primeiroFilho($mono, 'gIBSMonoAdValorem') ?: $this->primeiroFilho($mono, 'gIBSMonoAdRem');
        $cbs = $this->primeiroFilho($mono, 'gCBSMonoAdValorem') ?: $this->primeiroFilho($mono, 'gCBSMonoAdRem');

        $ibsPad = $this->primeiroFilho($ibs, 'gMonoPadrao');
        $cbsPad = $this->primeiroFilho($cbs, 'gMonoPadrao');
        $ufMun = $this->primeiroFilho($ibsPad, 'vIBSMonoUF') !== null;
        $padrao = [
            [['MONO', $this->baseMono($ibsPad ?: $cbsPad, 'vBCMono', 'qBCMono', $unidade)]],
            [
                ['CBS', $this->textoPercentual($cbsPad, 'pAliqMonoCBS')],
                ['CBS', $this->textoAdRem($cbsPad, 'adRemCBS', $unidade)],
                ['IBS UF', $this->textoPercentual($ibsPad, 'pAliqMonoUF')],
                ['IBS', $this->textoAdRem($ibsPad, 'adRemIBS', $unidade)],
                ['IBS MUN', $this->textoPercentual($ibsPad, 'pAliqMonoMun')],
            ],
            [
                ['CBS', $this->textoNumero($cbsPad, 'vCBSMono')],
                ['IBS UF', $this->textoNumero($ibsPad, 'vIBSMonoUF')],
                ['IBS', $ufMun ? '' : $this->textoNumero($ibsPad, 'vIBSMono')],
                ['IBS MUN', $this->textoNumero($ibsPad, 'vIBSMonoMun')],
            ],
        ];

        $ibsReten = $this->primeiroFilho($ibs, 'gMonoReten');
        $cbsReten = $this->primeiroFilho($cbs, 'gMonoReten');
        $reten = [
            [['RET', $this->baseMono($ibsReten ?: $cbsReten, 'vBCMonoReten', 'qBCMonoReten', $unidade)]],
            [
                ['CBS RET', $this->textoPercentual($cbsReten, 'pAliqMonoReten')],
                ['CBS RET', $this->textoAdRem($cbsReten, 'adRemCBSReten', $unidade)],
                ['IBS RET', $this->textoPercentual($ibsReten, 'pAliqMonoReten')],
                ['IBS RET', $this->textoAdRem($ibsReten, 'adRemIBSReten', $unidade)],
            ],
            [
                ['CBS RET', $this->textoNumero($cbsReten, 'vCBSMonoReten')],
                ['IBS RET', $this->textoNumero($ibsReten, 'vIBSMonoReten')],
            ],
        ];

        $retAnt = [[], [], [
            ['CBS RET ANT', $this->textoNumero($this->primeiroFilho($cbs, 'gMonoRet'), 'vCBSMonoRet')],
            ['IBS RET ANT', $this->textoNumero($this->primeiroFilho($ibs, 'gMonoRet'), 'vIBSMonoRet')],
        ]];

        return [$padrao, $reten, $retAnt];
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tagValor base em R$ (ad valorem)
     * @param string $tagQtd base em quantidade (ad rem)
     * @param string $unidade
     * @return string
     */
    protected function baseMono($grupo, $tagValor, $tagQtd, $unidade = '')
    {
        if ($this->primeiroFilho($grupo, $tagValor)) {
            return $this->textoNumero($grupo, $tagValor);
        }
        if (!$this->primeiroFilho($grupo, $tagQtd)) {
            return '';
        }

        return trim($this->textoQuantidade($grupo, $tagQtd) . ' ' . $unidade);
    }

    /**
     * Alíquota ad rem é em R$ por unidade tributável (ex.: R$ 1,0530/L), não percentual.
     *
     * @param \DOMElement|null $grupo
     * @param string $tag
     * @param string $unidade
     * @return string
     */
    protected function textoAdRem($grupo, $tag, $unidade = '')
    {
        $campo = $this->primeiroFilho($grupo, $tag);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }

        $unidade = $unidade !== '' ? $unidade : 'un';

        return 'R$ ' . $this->formataDecimal($campo->nodeValue, 4) . '/' . $unidade;
    }

    /**
     * Linhas de [rótulo, valor], descartando o que não existe no XML: em pares quando o par
     * cabe em $largura (cada metade com rótulo, ao menos um ponto e valor), em 6 pt ou em 5 pt.
     *
     * @param array<int, array{0: string, 1: string}> $itens
     * @param float $largura largura da coluna em mm; 0 = um por linha
     * @return array<int, array<int, array{0: string, 1: string}>>
     */
    protected function linhasRotuladas(array $itens, $largura = 0)
    {
        $itens = array_values(array_filter($itens, function ($item) {
            return $item[1] !== '';
        }));
        // Par que não cabe na coluna nem em 5 pt (ad rem, valores grandes) vai um por linha.
        // A medida é a do texto na fonte do item, não a contagem de letras.
        $meia = ($largura - self::SEPARADOR_PAR) / 2 - self::FOLGA_PONTILHADA;
        $linhas = [];
        for ($i = 0; $i < count($itens); $i++) {
            if ($largura > 0 && isset($itens[$i + 1]) && $this->tamanhoDoPar($itens[$i], $itens[$i + 1], $meia) > 0) {
                $linhas[] = [$itens[$i], $itens[$i + 1]];
                $i++;
                continue;
            }
            $linhas[] = [$itens[$i]];
        }

        return $linhas;
    }

    /**
     * @param array{0: string, 1: string} $item
     * @param float $largura
     * @param float $ponto largura de um ponto
     * @return bool
     */
    protected function cabeNaMetade(array $item, $largura, $ponto)
    {
        return $this->pdf->getStringWidth($item[0]) + $this->pdf->getStringWidth($item[1]) + $ponto <= $largura;
    }

    /**
     * Fonte em que as duas metades do par cabem: 6 pt ou, no limite, 5 pt; 0 quando não cabem.
     *
     * @param array{0: string, 1: string} $um
     * @param array{0: string, 1: string} $outro
     * @param float $largura largura de cada metade, já sem a folga
     * @return float
     */
    protected function tamanhoDoPar(array $um, array $outro, $largura)
    {
        foreach ([6, DanfeRtcPdf::PISO_FONTE] as $tam) {
            $this->pdf->setFont($this->fontePadrao, '', $tam);
            $ponto = $this->pdf->getStringWidth('.');
            if ($this->cabeNaMetade($um, $largura, $ponto) && $this->cabeNaMetade($outro, $largura, $ponto)) {
                return $tam;
            }
        }

        return 0;
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function rodapeItem($det)
    {
        $prod = $det->getElementsByTagName('prod')->item(0);
        $ncm = $prod ? $this->getTagValue($prod, 'NCM') : '';
        $classe = $this->cClassTribItem($det);
        $partes = [];
        if ($ncm !== '') {
            $partes[] = 'NCM ' . $ncm;
        }
        if ($classe !== '') {
            $partes[] = 'cClassTrib ' . $classe;
        }

        return implode(' / ', $partes);
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tagCheia
     * @return string
     */
    protected function textoPercentual($grupo, $tagCheia)
    {
        $numero = $this->textoAliquota($grupo, $tagCheia);

        return $numero === '' ? '' : $numero . '%';
    }

    /**
     * Rótulo da coluna do ICMS: CSOSN no Simples Nacional (CRT 1 ou 4), como no cabeçalho da Danfe.
     *
     * @return string
     */
    protected function rotuloCst()
    {
        return in_array($this->getTagValue($this->emit, 'CRT'), ['1', '4']) ? 'CSOSN' : 'CST';
    }

    /**
     * Origem e CST do ICMS (ou CSOSN, no Simples), no mesmo formato da Danfe: "0/00", "1/102".
     * O CST do IBS/CBS não vai nesta coluna: a NT 2026.010 (item 4.3) não o lista entre os campos
     * novos e manda reaproveitar as colunas existentes.
     *
     * @param \DOMElement $det
     * @return string
     */
    protected function cstItem($det)
    {
        $icms = $det->getElementsByTagName('ICMS')->item(0);
        if (empty($icms)) {
            return '';
        }

        return $this->getTagValue($icms, 'orig')
            . '/' . $this->getTagValue($icms, 'CST')
            . $this->getTagValue($icms, 'CSOSN');
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function cClassTribItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $ibscbs = $this->primeiroFilho($imposto, 'IBSCBS');

        return $this->getTagValue($ibscbs, 'cClassTrib');
    }

    /**
     * Com gRed, a alíquota impressa é a efetiva. Sem a tag, usa a alíquota cheia.
     *
     * @param \DOMElement|null $grupo
     * @param string $tagCheia
     * @return string
     */
    protected function textoAliquota($grupo, $tagCheia)
    {
        if (empty($grupo)) {
            return '';
        }
        $gRed = $this->primeiroFilho($grupo, 'gRed');
        $origem = empty($gRed) ? $grupo : $gRed;
        $tag = empty($gRed) ? $tagCheia : 'pAliqEfet';
        $campo = $this->primeiroFilho($origem, $tag) ?: $origem->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        // Alíquotas são 3v2-4: até 4 casas (0,0723% não vira 0,07%), mínimo 2.
        $texto = $this->formataDecimal($campo->nodeValue, 4);

        return preg_replace('/(,\d\d)0{1,2}$/', '$1', $texto);
    }

    /**
     * O infAdProd do schema tem até 500 caracteres (não bytes): sai inteiro, sem partir um caractere UTF-8.
     *
     * @param string $texto
     * @return string
     */
    protected function limitaInfAdProd($texto)
    {
        return mb_substr($texto, 0, 500, 'UTF-8');
    }

    /**
     * Formata um decimal do XML (pt-BR, milhar com ponto) a partir da STRING, sem passar por float: não perde
     * dígito nem vira notação científica. Mais casas que $casas arredondam meio para cima, como o number_format
     * da Danfe; menos casas completam com zeros.
     *
     * @param string $valor decimal do XML ("1234.5678")
     * @param int $casas
     * @return string
     */
    protected function formataDecimal($valor, $casas)
    {
        $valor = trim((string) $valor);
        if (!preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $valor, $m) || ($m[2] === '' && !isset($m[3]))) {
            return number_format((float) $valor, $casas, ',', '.');
        }
        $inteiro = ltrim($m[2], '0');
        $fracao = isset($m[3]) ? $m[3] : '';
        if (strlen($fracao) > $casas) {
            $arredonda = $fracao[$casas] >= '5';
            $digitos = ($inteiro === '' ? '0' : $inteiro) . substr($fracao, 0, $casas);
            if ($arredonda) {
                $digitos = $this->somaDecimal($digitos, '1');
            }
            $digitos = str_pad($digitos, $casas + 1, '0', STR_PAD_LEFT);
            $inteiro = substr($digitos, 0, strlen($digitos) - $casas);
            $fracao = substr($digitos, strlen($digitos) - $casas);
        } else {
            $fracao = str_pad($fracao, $casas, '0');
        }
        $inteiro = ltrim($inteiro, '0');
        $inteiro = $inteiro === '' ? '0' : $inteiro;
        $texto = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $inteiro) . ($casas > 0 ? ',' . $fracao : '');

        return ($m[1] === '-' && preg_match('/[1-9]/', $texto) ? '-' : '') . $texto;
    }

    /**
     * Soma de dois decimais não negativos em string, sem float nem bcmath: "9999999999999.99" + "0.01".
     *
     * @param string $a
     * @param string $b
     * @return string
     */
    protected function somaDecimal($a, $b)
    {
        $partes = function ($v) {
            $v = explode('.', trim((string) $v), 2);

            return [$v[0] === '' ? '0' : $v[0], isset($v[1]) ? $v[1] : ''];
        };
        list($ia, $fa) = $partes($a);
        list($ib, $fb) = $partes($b);
        $casas = max(strlen($fa), strlen($fb));
        $x = $ia . str_pad($fa, $casas, '0');
        $y = $ib . str_pad($fb, $casas, '0');
        $n = max(strlen($x), strlen($y));
        $x = str_pad($x, $n, '0', STR_PAD_LEFT);
        $y = str_pad($y, $n, '0', STR_PAD_LEFT);
        $soma = '';
        $vai = 0;
        for ($i = $n - 1; $i >= 0; $i--) {
            $d = (int) $x[$i] + (int) $y[$i] + $vai;
            $soma = ($d % 10) . $soma;
            $vai = intdiv($d, 10);
        }
        $soma = ($vai ? (string) $vai : '') . $soma;
        $soma = str_pad($soma, $casas + 1, '0', STR_PAD_LEFT);
        if ($casas === 0) {
            return $soma;
        }

        return substr($soma, 0, -$casas) . '.' . substr($soma, -$casas);
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoNumero($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $direto = $this->primeiroFilho($node, $tag);
        $campo = $direto ?: $node->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }

        return $this->formataDecimal($campo->nodeValue, 2);
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoQuantidade($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $campo = $this->primeiroFilho($node, $tag);
        if (empty($campo)) {
            $campo = $node->getElementsByTagName($tag)->item(0);
        }
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        $texto = $this->formataDecimal($campo->nodeValue, 4);

        return rtrim(rtrim($texto, '0'), ',');
    }

    /**
     * @param \DOMNode|null $node
     * @param string $nome
     * @return \DOMElement|null
     */
    protected function primeiroFilho($node, $nome)
    {
        if (empty($node) || empty($node->childNodes)) {
            return null;
        }
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE && $child->localName === $nome) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @param string $crt
     * @return string
     */
    protected function rotuloCrt($crt)
    {
        $mapa = [
            '1' => '1 - SIMPLES NACIONAL',
            // o texto oficial inteiro (excesso de sublimite; Microempreendedor Individual) não cabe na caixa
            '2' => '2 - SIMPLES NACIONAL - EXCESSO',
            '3' => '3 - REGIME NORMAL',
            '4' => '4 - SIMPLES NACIONAL - MEI',
        ];

        return isset($mapa[$crt]) ? $mapa[$crt] : (string) $crt;
    }

    /**
     * @param int|string $pag
     * @return float
     */
    protected function larguraUtil($pag)
    {
        if ($this->orientacao === 'P' || (int) $pag !== 1 || !$this->exibirCanhoto) {
            return $this->wPrint;
        }

        return $this->wPrint - $this->wCanhoto;
    }
}
