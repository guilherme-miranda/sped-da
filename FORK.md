# FORK.md — guia deste fork do sped-da

> **Leia este arquivo antes de mexer no código ou atualizar a partir do upstream.**
> Ele existe porque o fork diverge bastante do projeto original, e várias das
> diferenças são intencionais. Um merge feito sem conhecê-las quebra layout,
> paginação ou cálculo de chave — já aconteceu.

Última revisão: **01/12/2026**

---

## 1. O que é este repositório

Fork de [`nfephp-org/sped-da`](https://github.com/nfephp-org/sped-da), a biblioteca
que gera os PDFs dos documentos auxiliares do SPED (DANFE, DACTE, DAMDFE, etc.).

| | |
|---|---|
| Origem | `https://github.com/guilherme-miranda/sped-da` (público) |
| Upstream | `https://github.com/nfephp-org/sped-da` |
| Branch principal | `master` |
| PHP | >= 7.4 (roda em 8.3) |
| Dependência crítica | `nfephp-org/sped-common: ^5.1.0` — precisa ser **>= v5.1.15** para CNPJ alfanumérico |

O fork existe porque o código da comunidade tinha bugs e limitações de layout que
precisavam de correção imediata. Com o tempo acumulou melhorias de paginação e
formatação que **não existem no upstream**.

### Quem consome

| Projeto | Constraint | Observação |
|---|---|---|
| `emissor-back` | `dev-master` | consumidor principal |
| `tef-pos` | `^1.0` | preso na tag `v1.0.1`, bem antiga |

⚠️ Existem **32 tags** publicadas (até v1.1.x). Criar uma tag nova faz o `tef-pos`
saltar de v1.0.1 para ela no próximo `composer update`. Se for criar tag, valide o
`tef-pos` antes.

### Classes efetivamente usadas em produção

`Danfe` (NF-e 55) · `Danfce` (NFC-e 65) · `Dacte` (CT-e 57) · `DacteOS` (CT-e OS 67) ·
`Damdfe` (MDF-e 58) · `Daevento` (NFe/CTe/MDFe) · `DanfeAbi` (NF-e ABI 77, só existe no fork)

`DanfeRtc` (DANFE da Reforma Tributária, NT 2026.010, vale desde 01/12/2026) entrou em
01/12/2026 vinda do upstream, mas **o emissor-back ainda não a instancia**: ele segue com `Danfe`.

**Não** são usadas: `DanfeVarejo`, `Danfse` (NFS-e), `Dabpe` (BP-e), `DanfeEtiqueta`.
Mudanças do upstream nesses arquivos podem ser aceitas sem medo.

### Como o emissor-back instancia

Reproduza estes parâmetros ao testar — **sem `printParameters()` o DACTE sai em branco**:

```php
$danfe   = new Danfe($xml);   $danfe->setDefaultFont('arial');   $danfe->printParameters('P','A4',6,6);
                              $danfe->descProdInfoComplemento = true;
$dacte   = new Dacte($xml);   $dacte->setDefaultFont('arial');   $dacte->printParameters('P','A4',5,6);
$dacteos = new DacteOS($xml); $dacteos->setDefaultFont('arial'); $dacteos->printParameters('P','A4',6,6);
$damdfe  = new Damdfe($xml);  $damdfe->setDefaultFont('arial');  $damdfe->printParameters('P','A4',5,5);
$danfeabi = new DanfeAbi($xml); $danfeabi->setDefaultFont('arial'); $danfeabi->printParameters('','A4',5,5);
$danfertc = new DanfeRtc($xml); $danfertc->setDefaultFont('arial'); $danfertc->printParameters('','A4',6,6);
```

No `DanfeAbi` (e no `DanfeRtc`), passe a orientação vazia: ela segue o `tpImp` do XML, como pede a NT.

---

## 2. Flags com default invertido

O fork mudou o **valor padrão** destas propriedades. São diferenças silenciosas: um
merge que traga a linha do upstream reverte o comportamento sem gerar conflito.

| Flag | Fork | Upstream | Efeito |
|---|:---:|:---:|---|
| `powered` (`DaCommon`) | `false` | `true` | não imprime "Powered by NFePHP" |
| `exibirValorTributos` | `false` | `true` | não soma o texto de tributos aprox. |
| `exibirTextoFatura` | `true` | `false` | exibe o texto da fatura |
| `exibirEmailDestinatario` | `false` | `true` | não imprime e-mail do destinatário |
| `usarLinhaTracejadaSeparacaoItens` | `false` | `true` | separador **sólido** entre colunas |

---

## 3. Customizações do fork, por documento

### CT-e (`src/CTe/Dacte.php`) — o mais divergente

- **`calculoAlturaObservacao()`** — método que **só existe aqui**. Mede o texto de
  `xObs`, reduz a fonte de 7.5 até 5 e calcula a altura do bloco de observações,
  encolhendo `docsPrimeiraPag` para abrir espaço.
- **Paginação de documentos originários reescrita** — a tabela hardcoded de 11 faixas
  (`switch ($qtdeNFe) { case > 1044 ... }`) foi trocada por cálculo genérico com
  `docsPrimeiraPag` / `docsPagAdic`. Passou a contar também `infNF` e `idDocAntEle`. O total sai de
  `totalPaginasDocOrig()`, usado também na primeira folha (antes saía sempre "1/1"; no aquaviário ainda sai).
  Todos os tipos de documento formam uma lista só (`listaDocOrig()`), dividida entre as folhas: contar cada tipo em
  separado sobrepunha o rodapé e perdia documentos quando havia NF-e e CT-e anterior juntos.
- **Peso KG/TON automático** — se qualquer item tem `cUnid=01`, tudo sai em KG;
  senão, converte para TON.
- **Coluna `QTDE(LTS)`** dedicada (unidade 04). O MMBTU (unidade 05) foi portado do
  upstream para a coluna `QTDE(VOL)`, na linha de baixo.
- Margens configuráveis, QR Code com posição/tamanho parametrizáveis, layout em
  colunas dinâmicas (`$wa`/`$xa`) no lugar de offsets fixos.
- **CT-e Simplificado (`tpCTe` 5 e 6, só modal rodoviário)** — não existe no upstream. O `loadDoc()` detecta o tipo;
  `carregaSimplificado()` põe totais, componentes, tomador e medidas no formato que os quadros do CT-e normal leem, e
  `montaSimplificado()` monta as folhas num fluxo próprio, para não mexer no `monta()` do CT-e normal. O fisco não
  publicou modelo de DACTE para ele (conferido em 29/12/2026: MOC 4.00 Anexo II e NTs até a CT-e 2027.001). São
  decisões nossas: os quadros de remetente, destinatário, expedidor e recebedor não saem e a altura deles vai para o de
  documentos originários; este lista cada prestação (municípios e valores) com as suas chaves; o município de
  início/término só sai no cabeçalho se for o mesmo em todas as prestações. O texto do "TIPO DO CTE" é o oficial da NT 2024.002 e do XSD
  ("CTe Simplificado" e "Substituição CTe Simplificado", este em 6 pt para caber em uma linha).
  Sem os quatro quadros, o papel do tomador (`toma/toma`) sai no título: "TOMADOR DO SERVIÇO (DESTINATÁRIO):".

### CT-e OS (`src/CTe/DacteOS.php`)

- Correção do **CSLL** — havia um `%` indevido num valor monetário.
- `getTagValue($this->infCteComp, "chCTe")` — o upstream lia a tag `"chave"`, que não
  existe no schema, então a referência vinha sempre vazia.
- Suporte a **CT-e Substituto** (`tpCTe == 3`) e cabeçalho impresso nos dois ramos.
- Rodapé esvaziado (o "Impresso em ..." virou string vazia).
- **Fonte dinâmica nas observações** (7.5 → 4), com o bloco "Motorista:" reposicionado
  por `max(11.5, altura real do texto)`.

### MDF-e (`src/MDFe/Damdfe.php`)

- **CIOT com Nº e Responsável** (CNPJ/CPF), em tabela, dentro do bloco do modal
  rodoviário. O upstream imprime só os números concatenados, no cabeçalho.
  ⚠️ **As duas implementações ocupam regiões diferentes do arquivo** — ver §6.
- Cabeçalho **"Documentos"** acima de "Chaves de acesso"; `quantidadeChavesLayout`
  21 → 18 (retrato).
- Rodapé "Page X/{nb}" → **"Página X/{nb}"**, impresso só quando `flagDocs`.
- Data de emissão via `date(...strtotime())` no lugar de `explode('T', ...)`.
- **Fonte dinâmica nas observações** (8 → 4). A **altura do bloco é fixa** (`$h`);
  só a fonte se adapta.
- Título e conteúdo das observações em `textBox` separados — juntos, a linha
  divisória cortava a primeira linha do texto.
- Fontes maiores nos rótulos de seção (Vale Pedágio, Veículo, Condutor: 8 → 10pt).

### NF-e (`src/NFe/Danfe.php`)

- **FCP/FCPST não somam** a `vICMS`/`vST` nos totais (bloco comentado).
  → O PR #647 do upstream faz isso via flag; se for adotado, esta customização some.
- Rótulo **"V. TOT. TRIB." → "TRIBUTOS APROXIMADOS"**.
- **"FONE / FAX" → "FONE"** em destinatário, entrega e retirada.
- Telefone do emitente com máscara `(##)#####-####` / `(##)####-####`.
  ⚠️ Não trata prefixos não geográficos (0800/0300/0500/0900).
- `rodape()` **desativado** (chamadas comentadas).
- Veículos novos: bloco reposicionado antes do NCM, fonte 5pt, um campo por linha;
  `dadosItenVeiculoDANFE` desativado.
- **RESERVADO AO FISCO com fonte dinâmica** (7 → 4) e altura do bloco considerando
  também a coluna do fisco.
- `valor_original` só é impresso quando > 0.
- **Altura real da folha 1** (upstream `ec6d56d`, adaptado). `monta()` virou um laço de duas
  passadas: `montaFolhas()` mede onde a grade termina (`medirFolha1()`) e, se a estimativa de
  alturas fixas errou, monta de novo com a altura real. A grade da folha 1 passa a ir até os dados
  adicionais. **Adaptação nossa:** `medirFolha1()` desconta os 11 mm do quadro do ISSQN, que a
  `Danfe` imprime *depois* da grade (o upstream não considerou isso e o ISSQN saía por cima dos
  dados adicionais); `DanfeRtc` sobrescreve `issqnAposAGrade()` porque imprime o ISSQN antes.
  Efeito conhecido na paginação: ver a tabela do §7.
- `exibirTextoFatura` desligado não reserva os 12 mm das formas de pagamento (upstream `63630fa`).
  Com a flag no padrão do fork (`true`) nada muda.

### NF-e da Reforma Tributária (`src/NFe/DanfeRtc.php`, `DanfeRtcPdf.php`)

- Vem do upstream (PR #649 e sucessores, NT 2026.010) e **estende `Danfe`**: tudo da seção
  anterior vale também aqui, e mudar `Danfe` muda o `DanfeRtc`. Cabeçalho com CRT e regime de
  apuração, totais de IBS/CBS/IS, grade em faixa por item (descrição com `cProd`, ICMS, IBS, CBS, IS,
  monofasia), paisagem, itens em 6 pt. `Danfe` ganhou só ganchos (`hCabecalho`, `hImposto`,
  `hCabecalhoItens`, `novoPdf()`); o PDF da `Danfe` não depende deles.
- **Customização do fork: coluna "CST / CFOP".** O `cstItem()` do upstream imprimia o CST do
  IBS/CBS no lugar do CST do ICMS. A NT 2026.010 (item 4.3) não lista o CST do IBS/CBS entre os
  campos novos e manda reaproveitar as colunas existentes; o CST do ICMS continua obrigatório.
  Aqui imprime `orig/CST` (regime normal) ou `orig/CSOSN` (Simples), igual à `Danfe`, e vazio se o
  item não tem ICMS. **Um patch do upstream em `cstItem()` volta a imprimir o CST do IBS/CBS** —
  confira. Testes em `tests/DanfeRtcTest.php` (`testColunaCst*`).
- **Fidelidade ao modelo da NT (dez/2026).** O leiaute foi refeito sobre as imagens da NT 2026.010
  (retrato: pág. 8; paisagem: pág. 9): canhoto ("RECEBEMOS DE ... INDICADA AO LADO" e, como na `Danfe`,
  emissão, valor total e destinatário com o endereço; data, assinatura
  e bloco NF-e/Nº/série; em paisagem na lateral direita, na vertical), cabeçalho sem o título do emitente,
  cada bloco com a faixa de título cinza como primeira linha do quadro e 2 mm de espaço entre blocos,
  quadros de cantos retos (`DanfeRtcPdf`), proporções de colunas do modelo. Fonte da `Danfe`, menor:
  título 7 pt negrito, rótulo 6 pt cinza, valor 7 pt regular, tudo alinhado à esquerda. O azul e o
  tracejado do modelo só marcam o campo facultativo (4.4): não se imprimem. Regras de 4.4 aplicadas:
  fatura e transportador somem sem dados (transportador: sem `transporta`/`vol`/`veicTransp`/`reboque`
  e `modFrete` 9; frete por conta de alguém ainda é dado a mostrar; `vol` só conta com texto ou número maior
  que zero, porque o emissor grava `<vol/>` vazio); QR Code só com `infNFeSupl/qrCode`.
- **Grade de itens.** Descrição, CST/CFOP, QTD/UN, VLR UNIT e VLR TOTAL seguem o modelo da NT (páginas 8 e 9):
  retrato 21 / 7,1 / 7,5 / 8,7 / 8,7 % e paisagem 32,3 / 6,6 / 7,6 / 7,65 / 6,6 %. A coluna CST / CFOP cresce só o
  que "CFOP..5102" e "CSOSN....0/101" pedem em 6 pt (cerca de 7,1% com CST e 8,2% com CSOSN em retrato). O resto
  vai para BASES DE CÁLCULO, ALÍQUOTAS e VALOR DOS TRIBUTOS em proporção ao que cada uma pede para os pares
  ("ICMS..12,00% / CBS..0,90%", "IBS MUN..0,00% / IS..5,00%") caberem em uma linha em 6 pt e as bases até
  "IBS / CBS...9.999.999,99" (retrato: 12,4 / 18,3 / 16,3 % com CST e 12,2 / 18,0 / 15,7 % com CSOSN; paisagem: 10,3 / 15,2 / 13,7 %). Se não sobra para as três, as bases ficam
  no mínimo e as alíquotas têm prioridade sobre os valores. Os tributos seguem em pares sem fechar grupo: a
  retenção monofásica (`CBS RET`, `IBS RET`) sobe para o lado do último tributo normal; o par que não cabe em 6 pt
  sai em 5 pt, as duas metades na mesma fonte (`tamanhoDoPar()`), e o que não cabe nem assim sai um por linha. O
  desconto do item não sai (o modelo não tem; o `vDesc` fica no DESCONTO do total). Pontos entre rótulo
  e valor em cinza 185 (o rótulo, 125); rodapé "NCM x / cClassTrib y" e unidade sem colchetes.
- **Dado do XML nunca encolhe abaixo de 5 pt nem é cortado.** `DanfeRtcPdf::medirTexto()` encolhe o texto de
  1 em 1 pt até 5 pt (a chave `piso` do `$aFont`, que `fonteValor()` já traz) e, se nem assim cabe, quebra em
  linhas em 5 pt (palavra mais larga que a caixa é partida). A linha de campos cresce uma linha de texto por
  quebra (`alturaCampos()`), o emitente aumenta a altura do cabeçalho, o canhoto a do texto de recebimento e o
  bloco de veículo novo a dele; as estimativas de `cabeNaFolha1()` usam as mesmas alturas. Quadros adiados que
  não cabem na folha 2 seguem na 3. Os textos fixos do cabeçalho ("DOCUMENTO AUXILIAR..." e "Consulte a
  autenticidade...") ficam como aprovados. Na grade de itens, "ROTULO.....valor" tira os pontos, usa 5 pt e, por
  fim, desce o valor para a linha de baixo, à direita (o item cresce); valores de QTD, UNIT e TOTAL que não cabem
  quebram nos separadores de milhar. Mais de 12 formas de pagamento (sem duplicatas) mostram o mesmo aviso das
  duplicatas. A mensagem da Sefaz (`xMsg`) abre o texto do fisco em vez de ir no rótulo.
- **Números pela string do XML.** `formataDecimal()` agrupa milhares e arredonda (meio para cima, como o
  `number_format` da Danfe) nas casas configuradas sem passar por float; as somas de volumes e pesos usam
  `somaDecimal()`. O `infAdProd` sai inteiro (até 500 caracteres do schema, por `mb_substr`, gancho
  `limitaInfAdProd()`), e o endereço só junta as partes que existem (`logradouro()`).
- **Linhas condicionadas (4.4) por linha, não por campo.** FCP/FCP ST/DIFAL/FCP UF destino; ICMS
  monofásico (BC, valor, BC retenção, valor retenção); IBS/CBS monofásicos; e os totais fora do modelo
  (imposto de importação, ICMS UF remetente, PIS, COFINS). Cada linha sai inteira se algum valor dela for
  maior que zero, com as quatro caixas nas larguras do modelo; a caixa cuja tag não existe no XML fica em
  branco e a que existe com zero imprime 0,00. Ver `camposIcmsCondicionais()`/`camposMonoCondicionais()`.
- **Fora do modelo, de propósito:** o quadro de fatura tem a grade FATURA/DUPLICATA | VENCIMENTO |
  VALOR (3 por linha; `nDup` vazio ou "0" fica em branco), precedida, quando o XML tem `<fat>`, de uma linha
  FATURA | VALOR ORIGINAL | DESCONTO | VALOR LÍQUIDO (o MOC 3.3.2 exige todos os dados da tag; a caixa DESCONTO só
  existe se `vDesc` existe, e a linha fecha na largura do bloco; caixa vazia se outra tag não existe). As grades
  de duplicatas e de PAGAMENTO são de três grupos por linha, e os que faltam na última linha saem como caixas vazias e sai com `fat` ou com `dup` (gancho `imprimeFatura()` na `Danfe`). O texto corrido da fatura não
  sai (a linha de `fat` já traz os dados). Sem duplicatas e com `exibirTextoFatura` (padrão do fork) sai o quadro
  PAGAMENTO, com as mesmas regras da `Danfe` (forma 90 não sai, e só ela não abre o quadro), no lugar da fatura, ou
  logo depois da linha de `fat` se não há duplicatas. Mais de 12 duplicatas viram a linha de aviso da `Danfe`.
- **Tipo de regime de apuração do IBS e da CBS:** facultativo (NT 4.4) e sem tag publicada: a caixa não é desenhada
  e o CRT ocupa a linha toda; `tipoRegimeApuracao()` é o ponto único que devolverá o valor e dividirá a linha.
- **O que a `Danfe` imprime e o modelo não mostra continua:** locais de retirada e de entrega, unidade
  tributável, veículo novo (5 pt, três colunas sob o item, fechado por uma linha), lote/rastro, ANVISA e
  FCI (`descricaoProduto()` da `Danfe`, com `descProdInfoComplemento`), contingência (chave adicional e
  texto no "reservado ao fisco"), marcas d'água, `setQComCasasDec`/`setVUnComCasasDec`,
  `setUsarLinhaTracejadaSeparacaoItens` e os totais que o modelo não tem (imposto de importação, ICMS UF do
  remetente, PIS/COFINS, em linha própria; tributos aproximados na linha do total), só com valor maior que zero e respeitando
  `exibirIcmsInterestadual`/`exibirPIS`. A inscrição municipal saiu do cabeçalho (o modelo só a tem no
  ISSQN); arma e combustível a `Danfe` não imprime.
- **Paginação conforme o MOC 7.0, Anexo II, 3.5.** A folha 1 leva todos os quadros e o quadro DADOS
  ADICIONAIS no pé, na margem inferior; os itens ocupam o que sobra entre eles (se nada sobra, a grade
  começa na folha 2). As folhas adicionais levam só o cabeçalho de identificação, a grade de itens e o que não
  coube dos dados adicionais, em "DADOS ADICIONAIS (CONTINUAÇÃO)" depois dos itens (3.1.8). As informações
  complementares e o reservado ao fisco saem em 7 pt, ou 6 pt se passam de 80 mm; a caixa da folha 1 tem a altura
  do texto, sem passar do espaço que sobra depois dos quadros (no mínimo a faixa e um campo), e o resto vai para a
  continuação. O QR Code pede 22 mm. O "FOLHA x/y" impresso é o total medido na montagem anterior (`monta()`
  monta de novo quando o total muda), não a estimativa da `Danfe`, e da folha 2 em diante toda folha leva ao
  menos um item, para a paginação sempre terminar.
- **Fallback fora do MOC (só se os quadros não cabem na folha 1).** Se um quadro não deixa na folha 1 o lugar
  do menor quadro de dados adicionais (7 pt: faixa e um campo), ele e os seguintes abrem a folha 2, e os itens
  seguem depois deles; os dados adicionais continuam na folha 1. Em retrato isso não acontece (conferido em 96
  combinações de retirada, entrega, 3/6/12 duplicatas, ISSQN, transportador e linhas condicionadas). Em paisagem
  acontece com retirada e/ou entrega somadas a ISSQN, transportador e linhas condicionadas, ou com 12
  duplicatas. O QR Code vai para a primeira folha de continuação quando a caixa da folha 1 não chega a 22 mm
  (paisagem com quase tudo ligado e, em retrato, retirada + entrega + ISSQN + transportador + linhas ligadas).
- **Canhoto opcional.** `setExibirCanhoto(false)` (padrão `true`) suprime o canhoto e a linha de picote: em retrato o
  conteúdo sobe e a altura vira itens; em paisagem a largura útil é a da folha (`larguraUtil()`), e `qCanhoto`
  vai a 0 para a estimativa da `Danfe` não reservar os 24 mm.
- Os ganchos da `Danfe` para o `DanfeRtc` não mudam o PDF dela: `larguraFisco()`, `xPrimeiraFolhaPaisagem()`,
  `alturaVeiculoNovo()`, `imprimeFatura()` e `limitaInfAdProd()`. O PDF da `Danfe` mudou, em relação a `40acc77`,
  só pela paginação trazida na mesma sincronização ("Altura real da folha 1", a reserva das formas de pagamento
  só com `exibirTextoFatura` e o total de folhas do §6): a grade da folha 1 cresce 1 a 3 mm até os dados
  adicionais, e um item pode mudar de folha; o leiaute é o mesmo. O resto (emitente com logo, marca d'água) o `DanfeRtc` refaz, porque o
  `Danfe::header()` é um método só.
- Armadilha do `Pdf::textBox90()`: o `q/Q` da rotação desfaz a fonte, e o cache de fonte do FPDF pula a
  escolha seguinte quando é igual; o `DanfeRtcPdf` zera o cache antes e depois.
- Os testes do upstream precisam de `setDefaultFont('arial')` + `printParameters('', 'A4', 6, 6)`
  (helpers `renderRtc()`/`renderDanfe()` em `DanfeRtcTest`). Com margem 6 mm e
  `exibirTextoFatura = true` (padrão do fork) as folhas levam menos itens que no upstream; os testes
  que medem encaixe usam margem 2 mm e a flag desligada, e dizem isso no comentário.

### NF-e Simples (`src/NFe/DanfeSimples.php`) — reescrito

⚠️ **O parsing inteiro foi trocado.** O upstream ainda usa
`simplexml_load_string()` + `json_encode/decode` sobre um array associativo; aqui foi
reescrito para `DOMDocument` / `getElementsByTagName()`, no padrão do `Danfe.php`.

Consequência prática: **patches do upstream nesse arquivo não se aplicam** — vêm
escritos em termos de um array que não existe mais. Cada mudança precisa ser
reimplementada à mão. Ver §6.

Outras correções aqui: máscara da chave de acesso com 11 grupos (era 9, e os últimos
8 dígitos sumiam), máscaras de CNPJ/CPF, cabeçalho da etiqueta impresso mesmo sem
`<transp><vol>`, e `PESO LIQ/BRT` só quando > 0.

### NFC-e (`src/NFe/Traits/`)

- **`TraitBlocoIV`** — o rótulo `"Frete R$"` virou **`"Acréscimo R$"`** e o valor passa
  a somar `vOutro` (outras despesas) ao frete.
- **`TraitBlocoIX`** — o texto da **Lei 12.741/2012** (tributos totais incidentes) está
  desativado; `infCpl` é impresso centralizado e sem concatenar `textoExtra`.

### `src/Legacy/FPDF/Fpdf.php`

- `cell()` passa todo texto por `trim()` + `mb_convert_encoding()` +
  `html_entity_decode()` antes de medir e desenhar. O upstream usa o texto cru.
  Afeta **todos** os documentos, já que é a base de renderização.
  (Era `utf8_decode()`, deprecated no PHP 8.2 e removido no 9.)

### `src/Legacy/Pdf.php`

- `convertToIso()` (usado pelo `textBox()`) converte para **Windows-1252**, não ISO-8859-1.
  As fontes do FPDF são WinAnsi; na ISO-8859-1 o travessão e a meia-risca viravam "?".
  As letras acentuadas são idênticas nas duas codificações. Os caracteres de controle
  U+0080–U+009F (XML com acentuação corrompida, ex.: "MOSSORÃ“") mantêm o byte de antes.
  Validado em 11/11/2026: 38 PDFs de Danfe, Danfce, Dacte, DacteOS, Damdfe e Daevento
  gerados com todos os XMLs de `examples/` e `tests/` saem idênticos aos do código
  anterior. O upstream ainda usa ISO-8859-1.

### NF-e ABI (`src/NFeABI/DanfeAbi.php`) — só existe no fork

- DANFE-ABI conforme o capítulo 6 da NT 2026.001 v1.00. Não há equivalente no upstream.
- Segue o padrão das demais classes (`DaCommon`, helpers do `Legacy\Common` e `Legacy\Pdf`,
  parsing por DOM). Do `Danfse` aproveita o QR Code via `tc-lib-barcode`.
- Visual igual ao do `Danfe` (caixas arredondadas, valor em 10 pt negrito pela base,
  dinheiro à direita, "—" centralizado), com a redução de fonte limitada a 7 pt pela NT.
- Força A4 e margem mínima de 5 mm. Recusa `tpImp=0` e `tpNF=2` (transição).
- Paginação própria (item 6.5 da NT): cabeçalho e rodapé repetidos em todas as folhas,
  blocos e linhas de listagem nunca divididos.
- Lê de forma tolerante campos da NT ainda ausentes no XSD 1.00 (`tpPagAnt`, `nRIP`, `CNO`...).
- Especificação e decisões: `nfe-abi/docs/specs/003-danfe-abi.md`.

### Eventos (`Daevento` de NFe, CTe e MDFe)

- `preg_replace('/^ID/', '', $id)` no lugar de `str_replace('ID', '', $id)` — o
  `str_replace` removeria um "ID" que aparecesse **dentro** do trecho alfanumérico
  da chave.
- No `Daevento` do **CT-e** as margens vêm de `printParameters()` (`$this->margesq`,
  `$this->maxW`); no do **MDF-e** ainda são variáveis locais. Abordagens diferentes
  para a mesma coisa.

### `src/Legacy/Common.php`

- **`modulo11()` mantido**, com `ord($c) - 48` no lugar de `(int)$c`. Ver §4.
- `toDateTime()` retorna `false` para entrada vazia — `new \DateTime('')` devolve a
  data/hora atual, o que fazia a DANFE imprimir o horário da impressão em
  "HORA DA SAÍDA/ENTRADA".
- `toTimestamp()` com guarda para `null` (deprecation no PHP 8.1, erro no PHP 9).

---

## 4. CNPJ alfanumérico — o ponto mais delicado

Obrigatório desde 2026. A chave de acesso segue `^[0-9]{6}[A-Z0-9]{12}[0-9]{26}$`:
as 12 posições do meio (parte do CNPJ) **podem conter letras**.

### O que o fork faz

| Ponto | Solução |
|---|---|
| Extrair chave do `@Id` | `Keys::extractAccessKey()` |
| DV da **chave de acesso** (43 chars) | `Keys::verifyingDigit()` — do `sped-common` |
| DV da **chave de contingência** (35 chars) | **`$this->modulo11()` local** |
| Máscara CNPJ | `##.###.###/####-##` |
| Id de evento | `preg_replace('/^ID/', ...)` |

### ⚠️ Por que `modulo11()` continua existindo

O upstream **removeu** `modulo11()` e trocou as 4 chamadas por `Keys::verifyingDigit()`.
Isso está **errado** para a chave adicional de contingência:

```
Keys::verifyingDigit() exige exatamente 43 caracteres e retorna '' fora disso.
A chave de acesso tem 43 + DV.  ✅
A chave adicional de contingência tem 35 + DV.  ❌ → devolvia string vazia
```

Resultado no upstream: DANFE em contingência (`tpEmis` 2 ou 5) sai com a chave
adicional **sem dígito verificador**.

O `modulo11()` do fork usa `ord($c) - 48`, então aceita letras **e** funciona com
qualquer comprimento. Validado: com CNPJ alfanumérico, `(int)'A'` dá 0 e
`ord('A')-48` dá 17 — o DV muda de `2` (errado) para `6` (correto). Com CNPJ
numérico o resultado é idêntico ao anterior, então é retrocompatível.

> **Não aceite a remoção do `modulo11()` num merge futuro.** É a diferença mais
> importante deste fork em relação ao upstream.

### O que NÃO precisa de tratamento

- `substr($chave, 22, 3)` (série) e `substr($chave, 25, 9)` (número) — ficam na
  faixa sempre numérica; o CNPJ está em 6-19.
- Máscara: `formatField()` alinha à direita e ignora `#` sobrando, então
  `###.###.###/####-##` e `##.###.###/####-##` produzem **saída idêntica**. A
  correção de máscara do upstream é cosmética.
- `Pdf::code128()` já faz auto-switching A/B/C e renderiza chave com letras.

---

## 5. Como atualizar a partir do upstream

A sincronização é **seletiva**, commit a commit por `cherry-pick`, e não por
`merge`. O passo a passo está no [AGENTS.md](AGENTS.md); esta seção cobre a
validação.

### Antes de começar

1. **Gere os PDFs de referência** com o código atual, usando XMLs reais de cada tipo
   de documento, e guarde. Sem isso não há como provar que nada regrediu.
2. Cubra estes cenários — são os que pegam regressão:
   - CT-e com muitos documentos originários (força paginação)
   - CT-e e MDF-e com observação longa (`xObs` até 2000, `infCpl` até 5000)
   - NF-e com muitos itens
   - **NF-e com 3 e 4 veículos novos** (`veicProd`) — ver §6
   - NF-e em **contingência** (`tpEmis` 2 ou 5)
   - MDF-e com `chNFe` **e** com `chCTe` vinculados

### Depois de aplicar

```bash
find src -name "*.php" -exec php -l {} \;    # lint
vendor/bin/phpunit -c phpunit.xml.dist       # testes
```

Regenere os PDFs e compare com os de referência. Vale comparar **pixel a pixel**
(`pdftoppm -r 100 -png` + `compare -metric AE`) e conferir a **contagem de páginas**
de cada documento — mudança de paginação é o sinal mais confiável de regressão.

⚠️ Os XMLs reais contêm dados de clientes e **este repositório é público**. Mantenha-os
fora do git.

---

## 6. Armadilhas conhecidas

### CIOT do MDF-e — mescla errado sem gerar conflito

Fork e upstream implementaram CIOT em **regiões diferentes** do `Damdfe.php`. O git
mescla os dois sem acusar conflito e o campo sai **impresso duas vezes**. Ao mesclar,
confirme que existe **uma só** ocorrência:

```bash
grep -n "CIOT" src/MDFe/Damdfe.php
```

A versão correta é a do fork: dentro do `if ($this->rodo)`, com Nº e Responsável.

Sobrou a propriedade `$this->infCIOT` (declarada na linha 74, preenchida em 185-187),
que **não é lida por ninguém** — o bloco do fork consulta o DOM direto. Ela é o resto
da implementação do upstream. Foi mantida de propósito, para reduzir divergência, mas
é justamente o rastro que facilita a duplicação voltar. Se remover, o merge futuro
fica mais barulhento porém mais seguro.

### `DanfeSimples.php` — patches do upstream não se aplicam

O arquivo foi reescrito de `simplexml` para DOM (§3). Um patch do upstream ali vem
expresso em termos de `$this->nfeArray[...]`, que não existe mais aqui. Não tente
aplicar: reimplemente a mudança em DOM, ou o merge conflita linha a linha sem solução
razoável.

### Altura do bloco de veículo novo — dois pontos que precisam concordar

Existem duas contas de altura para `veicProd`, e elas precisam bater **no valor e na
ordem**:

| Onde | O que faz |
|---|---|
| contagem de páginas (`montaFolhas()`, ~linha 798) | soma `55` **depois** de avaliar a quebra |
| impressão (`itens()`, ~linha 3571) | soma `55` **depois** de avaliar a quebra |

- Se o valor da contagem for **menor** que o da impressão → o total de páginas é
  subestimado e **os últimos itens somem sem aviso** (NF-e com 3 veículos perdia 1).
- Se a contagem somar **antes** da quebra → quebra cedo demais e o PDF ganha uma
  **página final repetida**.

As duas issues abertas no upstream (#532 e #466) são o mesmo defeito visto pelos dois
lados. Corrigir só um aspecto troca um bug pelo outro.

### `$totpag` é passado por valor

Em `itens($x, $y, &$nInicio, $hmax, $pag, $totpag, ...)` só `$nInicio` é referência.
O incremento de `$totpag` lá dentro **não volta** para `montaFolhas()`. O mecanismo de
recuperação (`if ($n == $totPag && qtdeItensProc < qtdeItens)`) vive **dentro** do
laço `for ($n = 2; $n <= $totPag; $n++)` — com `$totPag = 1` o laço não roda e a
recuperação não acontece.

### Flags de default invertido

Ver §2. Um merge pode trazer a linha do upstream e reverter o comportamento sem
gerar conflito. Confira as 5 depois de mesclar.

---

## 7. Estado em 01/12/2026

Merge do upstream até o commit `2a003cc` (23/07/2026), com 43 commits da comunidade
e autoria preservada. Sobre ele, 4 commits do fork:

| Commit | O quê |
|---|---|
| `35bc2b8` | fonte dinâmica nas observações (MDF-e, CT-e OS, DANFE) |
| `f3488c2` | remoção do `DacteV4` |
| `4642a2a` | guarda de `null` em `toTimestamp` (issue #537) |
| `2bd8bbc` | paginação de veículos novos (issues #532 e #466) |

Para separar o que é nosso do que é da comunidade:

```bash
git diff 7546997 master     # só as customizações do fork
git show 7546997            # só o merge da comunidade
```

### Sincronização seletiva com o upstream

A partir de 10/11/2026 o upstream é avaliado commit a commit (ver
[AGENTS.md](AGENTS.md)). Como nada é mesclado, `git log master..upstream/master`
sempre lista commits já avaliados; o ponto de partida é o marcador abaixo.

**Último commit do upstream avaliado: `260c827`** (19/11/2026), exceto `329881e`
(DanfeSimples), que **segue pendente de avaliação** — a próxima sincronização começa por ele.

| Commit (PR) | Assunto | Decisão | Motivo |
|---|---|---|---|
| `a33dfd2` (#684) | quadro do CT-e Substituto no DACTE | **trazido** | `tpCTe = 3` saía como "DETALHAMENTO DO CT-E ANULADO". Teste adaptado para chamar `printParameters()` |
| `95380a6` | `exibirInfAdProd` e `---` em `vTotTrib` | **rejeitado** | o fork trata `infAdProd` e os tributos aproximados de outra forma (nas informações adicionais); com o nosso `exibirValorTributos = false` o campo "TRIBUTOS APROXIMADOS" sairia `---` em todo DANFE |
| `70b9326`, `794aaf9`, `5369644`, `7343724`, `b270eb9`, `a19f0ae` (#673–#676) | seguro e vale-pedágio no DAMDFE | **rejeitado** | o mantenedor reverteu os PRs (`a19f0ae`, "quebrando o layout e sobrepondo dados"). O que sobrou dá fatal error com `<seg>` sem `infSeg` (opcional no schema), troca `quantidadeChavesLayout` por `30 - $this->condutor->length` (nulo fora do rodoviário) e mexe na região do CIOT. O CPF do pagador do vale-pedágio (`CPFPg`) foi reimplementado no fork; o seguro será implementado no padrão do fork |
| `f98437e`, `619f48a`, `cf13d40`, `cc8ea5d`, `3a5caf4` (#667, #672, #680) | DANFSe | indiferente | `Danfse` não é usado; pode entrar quando quiserem reduzir divergência |
| `ea07622` (#649) | `DanfeRtc` e ganchos de altura na `Danfe` | **trazido** | DANFE da NT 2026.010, obrigatório desde 01/12/2026; a `Danfe` só ganhou propriedades com os mesmos valores de antes; este commit não muda o PDF da `Danfe` (a paginação da folha 1, de `ec6d56d`, muda) |
| `c4d58b7` | grade de produtos do `DanfeRtc` | **trazido** | só `DanfeRtc` |
| `f817920` | campos e itens do `DanfeRtc` | **trazido** | só `DanfeRtc` (README e CHANGELOG também) |
| `87ae837` | texto afastado da borda (`DanfeRtcPdf`) | **trazido** | `Danfe::novoPdf()` devolve o mesmo `Pdf` de antes; só o `DanfeRtc` usa o `DanfeRtcPdf` |
| `63630fa` | `detPag` não reserva espaço sem `exibirTextoFatura` | **trazido** | com a flag em `true` (padrão do fork) não muda nada; PDFs de referência idênticos com a flag ligada |
| `7b11a45` | `DanfeRtc` em paisagem | **trazido** | só `DanfeRtc` |
| `4db108c` | `infAdProd` em linhas e folha 1 com altura real no `DanfeRtc` | **trazido** | só `DanfeRtc` (a medição foi para a `Danfe` no commit seguinte) |
| `ec6d56d` | folha 1 com altura real na `Danfe` | **trazido adaptado** | muda a paginação da `Danfe` (ver abaixo) e **não cobria o ISSQN**: `medirFolha1()` agora desconta os 11 mm do quadro; teste de regressão no `DanfeTest` |
| `4d39e97` | `cProd` na descrição e itens em 6 pt | **trazido** | só `DanfeRtc` |
| `260c827` | alíquota efetiva com até 4 casas | **trazido** | só `DanfeRtc` |
| `329881e` | `DanfeSimples` | **pendente de avaliação** | `DanfeSimples` é reescrito em DOM no fork (§6): o patch não se aplica, tem de ser reimplementado |

Efeito do `ec6d56d` na `Danfe` (validado em 01/12/2026, 60 PDFs de NF-e, retrato e paisagem,
com `exibirTextoFatura` ligado e desligado, comparando antes/depois): nenhuma nota perdeu nem
repetiu item, o texto das notas de **uma folha** não mudou (única exceção: a nota com ISSQN em paisagem e 7 duplicatas, onde o valor do ISSQN deixou de se sobrepor ao título dos dados adicionais), e os veículos novos 1, 3, 4 e 8
ficaram com a mesma distribuição. Mudou onde a estimativa errava:
- a grade da folha 1 agora termina colada no título "DADOS ADICIONAIS" (folga 0), o que muda a
  altura da caixa de itens em todo DANFE, inclusive de uma folha;
- notas de 41 e 150 itens trocam 1 a 3 itens de folha, e a de 150 itens em paisagem com 7
  duplicatas ganha uma 5ª folha (11+46+46+46+1): antes a grade invadia o título dos dados
  adicionais em 3 mm (1 mm em retrato) e levava um item a mais na folha 1.

### Bugs do upstream corrigidos neste fork

1. `Keys::verifyingDigit()` na chave de contingência (§4)
2. `new \DateTime('')` devolvendo a hora atual
3. "Peso Total" some no MDF-e do modal aquaviário
4. Perda de itens / página repetida com múltiplos veículos (§6)
5. `preg_match(null)` em `toTimestamp`
6. "Folha n/total" subestimado em nota longa: a contagem de folhas não somava a altura do item
   que estoura a folha (`Danfe::montaFolhas()`); as folhas saíam com totais diferentes ou menores
   que o número real. Vale para `Danfe` e `DanfeRtc`
7. ISSQN desenhado por cima dos dados adicionais com a medição da folha 1 do upstream (`ec6d56d`);
   corrigido em `medirFolha1()` (§3)
8. `DanfeRtc` imprimia o CST do IBS/CBS no lugar do CST do ICMS na coluna "CST / CFOP" (§3)
9. `descProdInfoLoteTxt = false` deixava `$med` indefinido em `Danfe::descricaoProduto()`: aviso de
   variável indefinida (exceção no Laravel) e o código ANVISA sumia. Vale para `Danfe` e `DanfeRtc`

### O `DacteV4` foi removido

Existiu de fev/2024 a jul/2026. Nunca esteve no upstream, nunca foi usado por
nenhum projeto e estava quebrado (`canhoto()` lançava
`Cannot access offset of type string on string`). O `Dacte` comum imprime CT-e 4.00
normalmente. Está no histórico (`git show f3488c2^:src/CTe/DacteV4.php`) se
alguém precisar.

### Pendências conhecidas

| Item | Situação |
|---|---|
| Seguro da carga no DAMDFE | o fork não imprime o grupo `<seg>`; campos em definição |
| Teste de regressão dos veículos novos | não existe — hoje só há validação manual |
| PR #647 (flag de FCP) | tornaria a customização do FCP desnecessária |
| PR #649 (IBS/CBS, Reforma Tributária) | **resolvido em 01/12/2026**: o `DanfeRtc` e a NT 2026.010 (item 4.3) entraram (§3). Falta o emissor-back instanciar o `DanfeRtc` (hoje usa `Danfe`) e a origem do "Tipo de regime de apuração do IBS e da CBS", cuja caixa só sai quando `tipoRegimeApuracao()` tiver valor (a tag não foi publicada). QR Code e supressão do transportador foram feitos (§3) |
| PR #609 (sobreposição de itens) | **não afeta o fork** — verificado em 14 combinações de duplicata × pagamento × itens, nenhuma perde item. O PR troca o `elseif` por `if` para imprimir fatura **e** pagamentos juntos; aqui o `elseif` foi mantido, então só um dos dois é impresso e o cálculo de altura bate. Só adotar se quiserem exibir os dois blocos |
| Issue #568 (timeout com muitas tags `RASTRO`) | não investigado |
| `infAdFisco` não é impresso no CT-e OS | `DacteOS.php:1552` concatena num `$texto` já consumido pelo `explode()` acima |
| Telefone não geográfico (0800 etc.) | máscara do `Danfe.php` não trata |
| `$this->infCIOT` órfã | `Damdfe.php:74,185-187` — preenchida e nunca lida (§6) |
| Paginação do CT-e é assimétrica | `infOutros` e `infCTeMultimodal` entram na contagem de `$qtdDocs` mas nunca são truncados nem reimpressos na continuação; só `arrayNFe`, `infNF` e `idDocAntEle` têm a proteção completa |
