# Changelog

All Notable changes to `sped-da` will be documented in this file.

Todas as atualizações a partir de 30/05/206 devem observar os principios [Mantendo o CHANGELOG](http://keepachangelog.com/).

## 0.3.0-dev - 

### Added
- `Dacte`: CT-e Simplificado (`tpCTe` 5 e 6), modal rodoviário, com as prestações e seus documentos no quadro de documentos originários.
- `DanfeRtc`: DANFE no leiaute da NT 2026.010, retrato e paisagem, (IBS, CBS e IS), com campos condicionados, monofasia e grade de itens do modelo; canhoto, cabeçalho, blocos com faixa de título, fatura em grade, transportador condicionado e quadro do QR Code (`infNFeSupl/qrCode`) como no modelo da NT.
- Geração local do DANFSe v2.0 nacional conforme NT 008, com QR Code, blocos de identificação, tributação, totalizadores, informações complementares, marcas d'água de cancelamento/substituição e canhoto opcional.
- DANFE-ABI (NF-e de Alienação de Bens Imóveis, modelo 77) conforme o capítulo 6 da NT 2026.001 v1.00, em retrato e paisagem, com impressão em mais de uma folha.

### Deprecated
- Nothing

### Fixed
- `Dacte`: NF-e e CT-e anterior no mesmo CT-e, acima de 24 documentos, saíam por cima do rodapé e parte não era impressa; as colunas do CT-e anterior ficam alinhadas às da NF-e.
- `Dacte`: a primeira folha do CT-e normal com mais de uma folha saía "1/1"; agora traz o total (exceto no aquaviário).
- `DanfeRtc`: dados do XML não encolhem abaixo de 5 pt (quebram em linhas e a caixa cresce), rótulo e valor da grade de itens não se sobrepõem, números saem da string do XML sem perder dígito, `infAdProd` sai inteiro sem partir UTF-8 e mais de 12 formas de pagamento mostram aviso.
- Travessão e meia-risca saíam como "?" nas caixas de texto: o texto passa a ser convertido para Windows-1252, a codificação das fontes do FPDF.

### Removed
- Nothing

### Security
- Nothing
