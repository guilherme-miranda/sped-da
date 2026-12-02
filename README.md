# sped-da

Classes para geração dos documentos auxiliares usados pelos padrões Sped

> NOTA: Este repositório contêm as classes "LEGADAS", para criação dos PDF's do projeto original NFePHP.
> Porém essas classes foram ajustadas e alguns recursos estarão ausentes ou pelo menos diferentes das suas contrapartes originais.

> Serão retiradas das classes todas os recursos considerados como não "pertencentes" ao escopo das mesmas e não serão mais aceitas inclusões de métodos referentes a particuliaridades de qualquer sistema.
> Deve se ter mente que esses documentos auxiliares (Danfe, Dacte e Damdfe) tem como ÚNICO proposito acompanhar a marcadoria durante o seu transporte. E não tem a intenção de serem usadas como FONTE de informações administrativas ou operacionais. Para essas funções o XML é mais apropriado.
> Estas classes deverão observar o quanto possivel as orientações da SEFAZ.
> Estas classes devem ser e permanecer tão genéricas e simples quanto possivel.
> Se você necessita que o DANFE ou qualquer outro documento seja diferente em termos de recursos que esses disponíveis, CRIE o seu próprio gerador de PDF.

![PHP Supported Version][ico-php]
![Actions](https://github.com/nfephp-org/sped-da/actions/workflows/ci.yml/badge.svg)
[![Latest Version on Packagist][ico-version]][link-packagist]
[![License][ico-license]][link-packagist]
[![Total Downloads][ico-downloads]][link-downloads]

[![Issues][ico-issues]][link-issues]
[![Forks][ico-forks]][link-forks]
[![Stars][ico-stars]][link-stars]
[![Chat][ico-gitter]][link-gitter]


# Orientação

Abaixo seguem as orientações gerais para desenvolvedores que desejarem contribuir para a construção e melhoria dos códigos.

**As classes deste repositório serão refatoradas e divididas em 4 outros repositórios:**

- sped-da-common (com as classes de uso comum para a criação dos pdfs)
- sped-da-nfe (com as classes para a criação de PDF dos documentos referentes a NFe)
- sped-da-cte (com as classes para a criação de PDF dos documentos referentes a CTe)
- sped-da-mdfe (com as classes para a criação de PDF dos documentos referentes a MDFe)

## Estrutura das classes

Para a geração dos documentos auxiliares devem feitas as seguintes considerações:

* Esta biblioteca deverá ser escrita para PHP7, não será testado ou aceito o seu uso em ambientes com php menor que o 5.6 (por ora, pelo menos durante o seu desenvolvimento) e apartir da sua primeira versão estável somente PHP >= 7.0 será aceitável.
* Este pacote *"sped-da"* se tornará uma dependência (sugerida) dos demais, e será de competência do desenvolvedor coloca-la como dependência de sua aplicação ou não, usando o composer.
* A renderização das classes principais (Danfe, Dacte, Damdfe, Dacce e o NFCe, este com ressalvas) devem ser feita em PDF ou em HTML.
* Essas classes principais devem extender a classe Da.php que é a construtora básica.
* Os documentos auxiliares podem ser renderizados a partir dos XMLs ou das classes construtoras, estabelecidas em cada pacote. Ou seja, tanto pode ser passada uma classe com os dados do documento como o próprio documento em XML.
* Deve ser permitida e facilitada a criação de um PDF com múltiplos documentos.
* Todas as classes devem observar os principios S.O.L.I.D. e atender aos PSR-2 e PSR-4.
* Todos os métodos devem possuir testes unitários utilizando o phpunit, de forma a evitar a quebra do funcionamento das classes.
* Será montado um esquema que permitirá o "pull request" apenas se os testes unitários não falharem.
* No caso especifico da NFC-e (Nota fiscal do consumidor) existe um outro pacote que poderá vir a ser usado, trata-se do [*"posprint"*](https://github.com/nfephp-org/posprint) devido ao fato desse documento auxiliar normalmente ser impresso em impressoras térmicas POS, que não trabalham adequadamente com PDF e devem receber os dados em sua pópria linguagem (RAW data). Dessa forma o pacote *"posprint"* poderá tornar-se ser uma das dependências desse pacote.
* Para a conversão dos dados em PDF é necessário o uso de uma biblioteca que seja ativamente mantida, usada por um grande contingente de programadores e que atenda minimamente os PSR. Uma grande atenção deve ser dedicada a esse ponto pois com a inclusão do PHP7 podem surgir problemas de incompatibilidade com bibliotecas que não sejam mantidas atualizadas.

## DanfeRtc

Leiaute da NT 2026.010 (Reforma Tributária do Consumo), em retrato e paisagem (segue o `tpImp` do XML quando `printParameters()` recebe a orientação vazia). A classe `NFePHP\DA\NFe\Danfe` permanece com o leiaute atual; a `DanfeRtc` desenha com o `DanfeRtcPdf` (quadros de cantos retos e texto afastado da borda), trocado em `Danfe::novoPdf()`.

```php
$danfe = new \NFePHP\DA\NFe\DanfeRtc($xml);
$pdf = $danfe->render();
```

Segue o modelo da NT na disposição, nos rótulos e nas proporções, com a fonte da `Danfe` em tamanho menor (título 7 pt negrito, rótulo 6 pt cinza, valor 7 pt regular). O fundo azul e a borda tracejada do modelo só marcam os campos facultativos (item 4.4) e não são impressos.

- Canhoto do modelo: no topo da folha 1 em retrato e na lateral direita, na vertical, em paisagem. `$danfe->setExibirCanhoto(false)` o suprime (NT 2026.010, item 4.4; MOC 3.3.1): em retrato o conteúdo sobe e ganha a altura para os itens, em paisagem a largura útil passa a ser a da folha.
- Cabeçalho sem o título "Identificação do emitente"; a logo (`logoParameters()`) continua aceita. A inscrição municipal sai só no quadro do ISSQN.
- Cada bloco tem a faixa de título cinza como primeira linha do quadro: destinatário, fatura/duplicatas, totais dos produtos e da nota, ICMS/IPI, IBS/CBS/IS, ISSQN, transportador e itens.
- Só é impresso o que existe no XML (item 4.4): os totais condicionados saem em linhas inteiras com as quatro caixas em posição fixa, como no modelo (FCP e DIFAL; ICMS monofásico; IBS/CBS monofásicos; e os totais fora do modelo): a linha só aparece se algum valor dela for maior que zero, e a caixa cuja tag não existe no XML fica em branco. Cada item mostra só as linhas de base, alíquota e valor dos tributos que tem. A fatura é a grade FATURA/DUPLICATA, VENCIMENTO e VALOR, três por linha, precedida, com `<fat>`, de uma linha com FATURA, VALOR ORIGINAL, DESCONTO e VALOR LÍQUIDO (MOC 3.3.2); sai com `fat` ou com duplicatas, e some sem os dois; o transportador some sem `transporta`, `vol`, `veicTransp`, `reboque` nem frete por conta de alguém (`modFrete` diferente de 9); `vol` com todos os números zerados e sem texto não conta.
- O quadro do QR Code só sai com `infNFeSupl/qrCode`; sem ele, informações complementares e reservado ao fisco ocupam a largura toda.
- Itens: rótulo, pontos e valor em cada tributo (`ICMS..........525,00`), na ordem do modelo; pares (`ICMS....12,00% / CBS....0,90%`) em sequência, a retenção (`CBS RET`, `IBS RET`) logo depois do último tributo normal; o par que não cabe em 6 pt sai em 5 pt, e o que não cabe nem assim vai um por linha. O desconto do item não sai (o modelo não o tem; o `vDesc` fica no DESCONTO do total da nota).
- Monofasia (CST 620): padrão, retenção e retido anteriormente, ad valorem (R$ e %) e ad rem (quantidade e R$ por unidade tributável).
- O quadro "Tipo de regime de apuração do IBS e da CBS" é facultativo e a tag ainda não existe: ele não é desenhado e o código do regime tributário ocupa a linha toda (`tipoRegimeApuracao()` devolve o texto quando a tag for publicada).
- Continua o que a `Danfe` imprime e o modelo não mostra: locais de retirada e de entrega, unidade tributável, veículo novo (bloco na largura da grade, fechado por uma linha), lote e código ANVISA (`descProdInfoComplemento`), contingência, marcas d'água, imposto de importação, ICMS UF do remetente, PIS/COFINS e tributos aproximados (com as mesmas flags). Sem duplicatas e com `exibirTextoFatura` ligado (padrão do fork) sai o quadro PAGAMENTO com as formas de pagamento (`detPag`), como na `Danfe`; o texto corrido da fatura não sai, porque a linha FATURA / VALOR ORIGINAL / DESCONTO / VALOR LÍQUIDO já traz os dados de `<fat>`.
- Paginação do MOC (Anexo II, 3.5): a folha 1 leva todos os quadros e os dados adicionais no pé; os itens ocupam o que sobra, e as folhas seguintes levam só itens e a continuação dos dados adicionais ("DADOS ADICIONAIS (CONTINUAÇÃO)"), em fonte de 6 pt no mínimo.

## Contribuindo
Este é um projeto totalmente *OpenSource*, para usa-lo e modifica-lo você não paga absolutamente nada. Porém para continuarmos a mante-lo é necessário qua alguma contribuição seja feita, seja auxiliando na codificação, na documentação ou na realização de testes e identificação de falhas e BUGs.

**Este pacote esta listado no [Packgist](https://packagist.org/) foi desenvolvido para uso do [Composer](https://getcomposer.org/), portanto não será explicitada nenhuma alternativa de instalação.**

*Durante a fase de desenvolvimento e testes este pacote deve ser instalado com:*
```bash
composer require nfephp-org/sped-da:dev-master
```

*Ou ainda alterando o composer.json do seu aplicativo inserindo:*
```json
"require": {
    "nfephp-org/sped-da" : "dev-master"
}
```

> NOTA: Ao utilizar este pacote ainda na fase de desenvolvimento não se esqueça de alterar o composer.json da sua aplicação para aceitar pacotes em desenvolvimento, alterando a propriedade "minimum-stability" de "stable" para "dev".
> ```json
> "minimum-stability": "dev"
> ```

*Os stable realeases estão disponíveis (mas com algumas classes ainda em desenvolvimento), pode ser instalado com:*
```bash
composer require nfephp-org/sped-da
```
Ou ainda alterando o composer.json do seu aplicativo inserindo:
```json
"require": {
    "nfephp-org/sped-da" : "^0.3"
}
```

## Forma de uso

- [DANFE](docs/Danfe.md)
- [DANFSe](docs/Danfse.md)
- [DANFE-ABI](docs/DanfeAbi.md)

## Log de mudanças e versões
Acompanhe o [CHANGELOG](CHANGELOG.md) para maiores informações sobre as alterações recentes.

## Testing

Todos os testes são desenvolvidos para operar com o PHPUNIT

## Security

Caso você encontre algum problema relativo a segurança, por favor envie um email diretamente aos mantenedores do pacote ao invés de abrir um ISSUE.

## Credits

Roberto L. Machado (owner and developer)
Newton Pasqualini Filho (DANFE Simplificado)

## License

Este pacote está diponibilizado sob LGPLv3 ou MIT License (MIT). Leia  [Arquivo de Licença](LICENSE) para maiores informações.

[ico-php]: https://img.shields.io/packagist/php-v/nfephp-org/sped-da
[ico-stars]: https://img.shields.io/github/stars/nfephp-org/sped-nfe.svg?style=flat-square
[ico-forks]: https://img.shields.io/github/forks/nfephp-org/sped-da.svg?style=flat-square
[ico-issues]: https://img.shields.io/github/issues/nfephp-org/sped-da.svg?style=flat-square
[ico-downloads]: https://img.shields.io/packagist/dt/nfephp-org/sped-da.svg?style=flat-square
[ico-version]: https://img.shields.io/packagist/v/nfephp-org/sped-da.svg?style=flat-square
[ico-license]: https://poser.pugx.org/nfephp-org/nfephp/license.svg?style=flat-square
[ico-gitter]: https://img.shields.io/badge/GITTER-4%20users%20online-green.svg?style=flat-square


[link-packagist]: https://packagist.org/packages/nfephp-org/sped-da
[link-downloads]: https://packagist.org/packages/nfephp-org/sped-da
[link-author]: https://github.com/nfephp-org
[link-issues]: https://github.com/nfephp-org/sped-da/issues
[link-forks]: https://github.com/nfephp-org/sped-da/network
[link-stars]: https://github.com/nfephp-org/sped-da/stargazers
[link-gitter]: https://gitter.im/nfephp-org/sped-da?utm_source=badge&utm_medium=badge&utm_campaign=pr-badge&utm_content=badge
