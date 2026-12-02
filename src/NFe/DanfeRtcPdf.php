<?php

namespace NFePHP\DA\NFe;

use NFePHP\DA\Legacy\Pdf;

/**
 * Pdf da DanfeRtc: quadros de cantos retos, como no modelo da NT 2026.010, e respiro
 * entre o texto e a borda. A chave opcional "color" ([r, g, b]) do $aFont pinta só aquele
 * texto, como o rótulo cinza dos campos. Também desenha o que tem de ficar por cima do conteúdo
 * da folha (marca d'água) no fim dela, com transparência.
 */
class DanfeRtcPdf extends Pdf
{
    /** Respiro horizontal e acima da linha de base, em mm. */
    const RESPIRO_X = 0.5;
    const RESPIRO_Y = 0.6;

    /** Menor fonte, em pt, a que um texto de dado do XML encolhe antes de quebrar em linhas. */
    const PISO_FONTE = 5;

    /** Entrelinha das linhas quebradas no piso, em proporção ao tamanho da fonte. */
    const ENTRELINHA = 1.1;

    /**
     * Desenhos para o fim da folha atual.
     *
     * @var callable[]
     */
    protected $aoFimDaFolha = [];

    /**
     * Estados gráficos (ExtGState) com a opacidade usada na folha: alfa => [índice, objeto].
     *
     * @var array
     */
    protected $opacidades = [];

    public function textBox(
        $x,
        $y,
        $w,
        $h,
        $text = '',
        $aFont = ['font' => 'Times', 'size' => 8, 'style' => ''],
        $vAlign = 'T',
        $hAlign = 'L',
        $border = true,
        $link = '',
        $force = true,
        $hmax = 0,
        $vOffSet = 0,
        $fill = false
    ) {
        if (is_int($text) || is_float($text)) {
            $text = (string) $text;
        }
        // A borda é desenhada aqui, de cantos retos; o Pdf::textBox() só mede e escreve o texto.
        if ($border && $fill) {
            $this->rect($x, $y, $w, $h, 'DF');
        } elseif ($border) {
            $this->rect($x, $y, $w, $h, 'D');
        } elseif ($fill) {
            $this->rect($x, $y, $w, $h, 'F');
        }
        if (!is_string($text) || trim($text) === '') {
            return parent::textBox(
                $x,
                $y,
                $w,
                $h,
                $text,
                $aFont,
                $vAlign,
                $hAlign,
                0,
                $link,
                $force,
                $hmax,
                $vOffSet,
                false
            );
        }
        // Valor de campo (na base da caixa, 7 pt ou mais) sobe e desgruda da linha.
        $valor = $vAlign === 'B' && $aFont['size'] >= 7;
        $hTexto = $valor ? $h - self::RESPIRO_Y : $h;
        $cor = $aFont['color'] ?? null;
        if ($cor !== null) {
            $this->setTextColor($cor[0], $cor[1], $cor[2]);
        }
        if ($force && isset($aFont['piso'])) {
            $alt = $this->textoNoPiso(
                $x + self::RESPIRO_X,
                $y,
                $w - 2 * self::RESPIRO_X,
                $hTexto,
                $text,
                $aFont,
                $vAlign,
                $hAlign
            );
            if ($cor !== null) {
                $this->setTextColor(0, 0, 0);
            }

            return $alt;
        }
        $alt = parent::textBox(
            $x + self::RESPIRO_X,
            $y,
            $w - 2 * self::RESPIRO_X,
            $hTexto,
            $text,
            $aFont,
            $vAlign,
            $hAlign,
            0,
            $link,
            $force,
            $hmax,
            $vOffSet,
            false
        );
        if ($cor !== null) {
            $this->setTextColor(0, 0, 0);
        }

        return $alt;
    }

    /**
     * Mede um texto de dado do XML que não pode encolher abaixo de $aFont['piso'] (pt): cada linha, separada por
     * "\n", encolhe de 1 em 1 pt até caber em $w - 2 * RESPIRO_X; se nem no piso cabe, quebra em linhas no piso
     * (palavra maior que a largura é partida). Nada é cortado.
     *
     * @param string $text
     * @param float $w largura da caixa
     * @param array $aFont com a chave "piso"
     * @return array{linhas: array<int, array{0: string, 1: float}>, passo: float, altura: float}
     *               cada linha com o texto, já em ISO-8859-1, e o tamanho em pt; o passo entre linhas e a altura
     *               do conjunto, em mm
     */
    public function medirTexto($text, $w, array $aFont)
    {
        $text = html_entity_decode($this->convertToIso(trim((string) $text)));
        $largura = $w - 2 * self::RESPIRO_X;
        $piso = min($aFont['size'], $aFont['piso']);
        $linhas = [];
        $quebrou = false;
        $maior = 0;
        foreach (explode("\n", $text) as $linha) {
            $linha = trim($linha);
            $tam = $aFont['size'];
            $this->setFont($aFont['font'], $aFont['style'], $tam);
            while ($tam > $piso && $this->getStringWidth($linha) > $largura) {
                $tam = max($piso, $tam - 1);
                $this->setFont($aFont['font'], $aFont['style'], $tam);
            }
            if ($this->getStringWidth($linha) <= $largura) {
                $linhas[] = [$linha, $tam];
                $maior = max($maior, $tam);
                continue;
            }
            $quebrou = true;
            foreach ($this->quebraEmLinhas($linha, $largura) as $parte) {
                $linhas[] = [$parte, $tam];
            }
            $maior = max($maior, $tam);
        }
        $passo = $maior / $this->k * ($quebrou ? self::ENTRELINHA : 1);

        return ['linhas' => $linhas, 'passo' => $passo, 'altura' => $passo * count($linhas)];
    }

    /**
     * Quebra uma linha nos espaços, sem encolher a fonte atual; a palavra mais larga que a linha é partida.
     *
     * @param string $linha
     * @param float $largura
     * @return string[]
     */
    protected function quebraEmLinhas($linha, $largura)
    {
        $saida = [];
        $atual = '';
        foreach (preg_split('/ +/', $linha) as $palavra) {
            $teste = $atual === '' ? $palavra : $atual . ' ' . $palavra;
            if ($this->getStringWidth($teste) <= $largura) {
                $atual = $teste;
                continue;
            }
            if ($atual !== '') {
                $saida[] = $atual;
                $atual = '';
            }
            while ($this->getStringWidth($palavra) > $largura && strlen($palavra) > 1) {
                $n = strlen($palavra) - 1;
                while ($n > 1 && $this->getStringWidth(substr($palavra, 0, $n)) > $largura) {
                    $n--;
                }
                $saida[] = substr($palavra, 0, $n);
                $palavra = substr($palavra, $n);
            }
            $atual = $palavra;
        }
        if ($atual !== '' || empty($saida)) {
            $saida[] = $atual;
        }

        return $saida;
    }

    /**
     * Escreve o texto medido por medirTexto(): linhas na fonte que coube (nunca abaixo do piso), no alinhamento
     * vertical e horizontal pedidos.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $text
     * @param array $aFont
     * @param string $vAlign
     * @param string $hAlign
     * @return float altura usada
     */
    protected function textoNoPiso($x, $y, $w, $h, $text, array $aFont, $vAlign, $hAlign)
    {
        $medida = $this->medirTexto($text, $w + 2 * self::RESPIRO_X, $aFont);
        $passo = $medida['passo'];
        $n = count($medida['linhas']);
        if ($vAlign === 'B') {
            $y1 = ($y + $h) - 0.5 - ($n - 1) * $passo;
        } elseif ($vAlign === 'C') {
            $y1 = $y + $passo + (($h - $n * $passo) / 2);
        } else {
            $y1 = $y + $passo;
        }
        foreach ($medida['linhas'] as $linha) {
            $this->setFont($aFont['font'], $aFont['style'], $linha[1]);
            $comp = $this->getStringWidth($linha[0]);
            $x1 = $x;
            if ($hAlign === 'L') {
                $x1 = $x + 0.5;
            } elseif ($hAlign === 'C') {
                $x1 = $x + (($w - $comp) / 2);
            } elseif ($hAlign === 'R') {
                $x1 = $x + $w - ($comp + 0.5);
            }
            $this->text($x1, $y1, $linha[0]);
            $y1 += $passo;
        }

        return $medida['altura'];
    }

    /**
     * O Pdf::textBox90() gira o quadro dentro de um par q/Q, e o Q desfaz a fonte escolhida lá dentro:
     * o FPDF, que guarda a fonte atual, pula a escolha seguinte quando ela é igual e o texto sai com a
     * fonte errada. Zerar a fonte guardada antes e depois obriga a repetir a escolha.
     */
    public function textBox90(
        $x,
        $y,
        $w,
        $h,
        $text = '',
        $aFont = ['font' => 'Times', 'size' => 8, 'style' => ''],
        $vAlign = 'T',
        $hAlign = 'L',
        $border = 1,
        $link = '',
        $force = true,
        $hmax = 0,
        $vOffSet = 0
    ) {
        $this->fontFamily = '';
        $alt = parent::textBox90(
            $x,
            $y,
            $w,
            $h,
            $text,
            $aFont,
            $vAlign,
            $hAlign,
            $border,
            $link,
            $force,
            $hmax,
            $vOffSet
        );
        $this->fontFamily = '';

        return $alt;
    }

    /**
     * Agenda um desenho para o fim da folha atual, por cima de tudo o que já foi desenhado nela.
     *
     * @param callable $desenho
     * @return void
     */
    public function aoFimDaFolha(callable $desenho)
    {
        $this->aoFimDaFolha[] = $desenho;
    }

    /**
     * Opacidade do que vem a seguir, de 0 (transparente) a 1 (opaco); exige PDF 1.4.
     *
     * @param float $alfa
     * @return void
     */
    public function opacidade($alfa)
    {
        $chave = (string) $alfa;
        if (!isset($this->opacidades[$chave])) {
            $this->opacidades[$chave] = ['i' => count($this->opacidades) + 1, 'n' => 0, 'alfa' => $alfa];
        }
        $this->pdfVersion = '1.4';
        $this->out('/GS' . $this->opacidades[$chave]['i'] . ' gs');
    }

    protected function endPage()
    {
        $desenhos = $this->aoFimDaFolha;
        $this->aoFimDaFolha = [];
        foreach ($desenhos as $desenho) {
            $desenho();
        }
        parent::endPage();
    }

    protected function putImages()
    {
        parent::putImages();
        foreach ($this->opacidades as $chave => $opacidade) {
            $this->newObj();
            $this->opacidades[$chave]['n'] = $this->n;
            $alfa = $opacidade['alfa'];
            $this->out(sprintf('<</Type /ExtGState /ca %.2F /CA %.2F /BM /Normal>>', $alfa, $alfa));
            $this->out('endobj');
        }
    }

    protected function putResourceDict()
    {
        parent::putResourceDict();
        $this->out('/ExtGState <<');
        foreach ($this->opacidades as $opacidade) {
            $this->out('/GS' . $opacidade['i'] . ' ' . $opacidade['n'] . ' 0 R');
        }
        $this->out('>>');
    }
}
