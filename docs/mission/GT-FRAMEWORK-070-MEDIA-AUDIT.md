# GT-FRAMEWORK-070-MEDIA-AUDIT

> **Retomada:** auditoria P2 concluída. Sete defeitos reproduzidos e corrigidos; SHA funcional aprovado `e84d2668c583dbb3678fdcf387a7ea5ec95a688a` (CI 51855699159, 25/25).
> **Decisões:** contratos públicos preservados; uma escrita que falhou nunca apaga o destino; a estimativa de memória segue as alocações reais do GD; o picker usa tokens do Design System; o cropper JS segue opcional, como no roadmap.
> **Bloqueio atual:** nenhum.
> **Próximo passo:** P3/P4 (tag v0.1.0, GitHub Release, Packagist), quando autorizadas.

## Veredito

**MEDIA P2 APROVADO PARA RELEASE.**

SHA funcional aprovado: `e84d2668c583dbb3678fdcf387a7ea5ec95a688a`. Não houve tag, GitHub Release nem cadastro Packagist; a contagem do catálogo
continua em 42 pacotes.

## Escopo auditado

- **Commits:** SHA funcional da P1 `093c071cf8fac55c554d68b93347f51f34f4d2ab`; HEAD publicado `ff84a6e6fbcf517c29c180a55490f8c35c3d35c0`
  (só documental: `git diff 093c071 ff84a6e -- src resources` vazio).
- **Código:** as 11 classes de `src/`, `resources/media-picker.css`, `scripts/browser-check.php`, a CI de 25 jobs.
- **Documentos:** ROADMAP (linha 98), SEQUENCIA-TECNICA, README, ARCHITECTURE, THREAT-MODEL, ACCESSIBILITY e o
  relatório da P1.

A auditoria não repetiu os testes da P1. Construiu sondas próprias em PHP (subprocessos para cargas perigosas),
um decorador de Storage que injeta concorrência e falhas, fuzzing de EXIF, varreduras de `memory_limit` e um
fixture separado no Chrome real via DevTools Protocol.

## Defeitos encontrados

| ID | Severidade | Defeito | Prova antes da correção (P1 `093c071`) |
|---|---|---|---|
| D1 | Alta | Limpeza após falha de escrita apagava objeto de outra operação | Decorador grava "OTHER OPERATION OBJECT" no mesmo caminho antes da escrita; a escrita falha com `FileAlreadyExistsException` e a P1 chama `delete()`: 0 objetos restantes |
| D2 | Média | JPEG truncado aceito e persistido | JPEG cortado em 95%, 60% e 30% é decodificado pelo GD com faixas cinzas (`gd.jpeg_ignore_warning`) e gravado; PNG e WebP truncados já eram recusados |
| D3 | Média | Estimativa de memória abaixo do pico real: fatal em vez de exceção | 3000x2000 JPEG→JPEG: pico 94,5 MB contra estimativa 70,7 MB. Com `memory_limit` de 98M a 115M, `Allowed memory size exhausted` em `imagefill()`; a P1 só recusava abaixo de 98M |
| D4 | Baixa | Limites padrão incoerentes | `maxPixels` aceita 12.000.000, mas uma foto 4000x3000 sem resize era recusada pelo orçamento de 128 MiB (`working-memory budget`) |
| D5 | Média | Texto invisível ou com controles C1 aceito | Legenda, rótulo e alt aceitavam U+00A0, U+200B, U+3000, U+FEFF e C1 (U+0085, U+009B); `trim()` só remove ASCII |
| D6 | Média | Picker ignorava o tema escuro | CSS com cores fixas (#fff/#1f2937): no tema escuro do Design System a legenda fica sobre a página com contraste 1,25:1 (Chrome real, 7 larguras) |
| D7 | Baixa | Formato de entrada sem suporte no GD virava "arquivo inválido" | Só a saída WebP era verificada; uma entrada WebP num GD sem WebP falharia em `imagecreatefromstring()` com `InvalidMediaException` |

D1–D6 têm regressão automatizada que falha na P1 (`tests/AuditRegressionTest.php`, executado sobre a árvore de
`093c071`): 8 dos 10 testes iniciais falharam ali, com as mensagens acima; os 2 restantes são testes de cobertura
(orientação e JPEGs completos), que passam nas duas versões. O teste de navegador do D6 também falha na P1:
`MediaPicker legendPageContrast is below 4.5:1 in the dark theme`. D7 foi corrigido por revisão de código: todo
PHP 8.1–8.5 disponível aqui e na CI tem GD com WebP, então o ramo negativo não pode ser executado (limitação de
evidência, não do código).

## Correções

- **D1** `MediaUploadService::storeImage()` não apaga mais o destino após falha. A tentativa de escrita não prova
  propriedade do objeto. Em Storage com `atomicWrites` (Local e S3) a exceção original sobe sem resíduo; sem
  escrita atômica, `MediaStorageException` informa o caminho que pode conter objeto parcial, sem apagá-lo.
- **D2** `ImageProcessor` percorre a estrutura de marcadores do JPEG, inclusive os scans entrópicos e os marcadores
  entre scans progressivos, e exige EOI. Um EOI dentro da miniatura EXIF (APP1) não mascara o corte. Dados após
  o EOI continuam aceitos.
- **D3/D4** A estimativa passou a seguir as alocações do GD, medidas no PHP real:
  - uma linha por bloco, arredondada aos bins de até 3 KiB, a páginas de 4 KiB e a chunks de 2 MiB;
  - buffer de linhas RGBA do decodificador PNG e cópia RGBA dos codificadores PNG e WebP;
  - cópia da entrada, imagem girada e resultado codificado.
  
  Além disso:
  - a origem é liberada antes de codificar;
  - o JPEG é composto sobre branco durante o resample, sem segunda imagem cheia;
  - `imagefill()`, cuja pilha de flood fill tem o tamanho da imagem bruta, foi trocado por `imagefilledrectangle()`;
  - a saída é escrita em `php://temp` e recusada por tamanho antes de ser lida;
  - há folga mínima antes de `finfo`;
  - o recorte e as dimensões finais são calculados antes de decodificar, já com a orientação aplicada.
  
  Uma foto 4000x3000 agora cabe nos limites padrão.
- **D5** `Internal\MediaText` (mesma regra do Dashboards) recusa C0/C1 e texto só de espaços ou invisíveis em
  legenda, rótulo e alt (alt vazio continua permitido).
- **D6** `media-picker.css` usa `var(--gt-color-*)` com as cores antigas como fallback.
- **D7** O formato de entrada e o de saída são verificados contra `gd_info()` antes de decodificar e de codificar.
- **Harness de navegador** O servidor PHP embutido escrevia o log em pipes nunca lidos e travava quando o buffer
  enchia (apareceu ao ampliar os casos). O log agora vai para arquivos no diretório temporário do teste.

## Memória e `memory_limit` restrito

- **Teste de regressão automatizado:** 4 cenários de 1200x800 em subprocessos, de 10M a 40M em passos de 2M:
  - JPEG→JPEG;
  - PNG com alfa→JPEG;
  - PNG→PNG;
  - JPEG progressivo com orientação 6→WebP.

  Cada execução precisa terminar em `processed` ou `limited`, e cada cenário precisa ter os dois resultados.
- **Varredura ampla (passo de 1M):** 28 casos com 700, 1024, 1500 e 2600 px de largura, combinando:
  - formatos de origem e de saída;
  - orientações 3 e 6;
  - recorte e resize;
  - conteúdo ruidoso, para produzir saída grande.

  Resultado no código final: 0 fatais nos 28 casos, cada um varrido de 6M até 6M acima do primeiro sucesso. Antes das duas últimas correções, a mesma varredura achou o fatal do
  `imagefill()` (1500 px a 25M) e o do `finfo` (6–7M com entrada de 3,8 MB). Nos casos de 4000x3000 houve zero
  fatais entre 6M e 200M.
- **12 MP com limites padrão:** uma foto 4000x3000 é processada com os limites padrão (teste dedicado). Um PNG
  ruidoso 4000x3000 é recusado de forma controlada por `maxOutputBytes`.

## Verificações sem defeito

- **Upload:**
  - recusados: extensão falsa (PNG como `.jpg`), arquivo vazio, SVG, GIF, erro de transporte;
  - scanner que recusa (`scanner_rejected`) ou lança exceção (`scanner_failed`): fail-closed;
  - MIME declarado errado é ignorado, pois os bytes mandam;
  - nomes adversos (`../`, U+202E, NUL, HTML) são saneados pelo Storage e nunca viram caminho;
  - diretório com traversal é recusado.
- **Orientação EXIF:** as 8 orientações, inclusive as espelhadas, foram conferidas por pixel. Uma imagem de
  quadrantes coloridos sai com os cantos na posição de exibição, nas saídas JPEG, PNG e WebP. Virou teste de
  cobertura.
- **Privacidade:** as saídas foram inspecionadas nos bytes. EXIF com GPS (latitude), Make, Model e
  ImageDescription some em JPEG, PNG e WebP: nenhum `SECRET`/`Exif` nos bytes.
- **EXIF malformado:** 24.024 variações aleatórias e de borda (offsets fora do limite, IFD truncado, comprimento
  de APP1 0/2/0xFFFF) produziram só exceções controladas ou sucesso, sem warning nem fatal.
- **MediaPicker:**
  - fieldset/legend, radios nativos com label associado e escaping de payloads (`<b>`, aspas);
  - duas instâncias na mesma página mantêm IDs únicos e grupos de rádio separados;
  - URL policy recusa `javascript:`, `//host` e controles.
- **Integrações:**
  - Storage 0.1.0 (Local, Namespaced/tenant);
  - UI 0.1.1;
  - Assets 0.1.0;
  - Design System 0.1.0 via UI.
- **Escopo:** o roadmap (linha 98) lista o "cropper JS leve opcional"; a ausência na P1 é aceitável e está
  documentada no README. Não há outro backend; Imagick não é exigido.

## Navegador (Chrome real)

`scripts/browser-check.php <largura>`, uma largura por processo, com viewport CSS exato via DevTools. Em cada uma
das 7 larguras (1920, 1440, 1024, 768, 430, 390, 360) e nos temas claro e escuro:

- sem overflow horizontal;
- label associado e radio focável;
- contraste ≥ 4,5:1 do rótulo, da legenda contra o fieldset e da legenda contra a página;
- tema efetivamente aplicado;
- duas instâncias com IDs únicos, grupos separados e texto escapado.

Cada largura também roda um fluxo de teclado com eventos confiáveis: Tab até o radio marcado, ArrowDown muda a
seleção com o contorno de foco visível, Tab até o botão e Enter envia `asset=two`. Por fim, uma execução sem
JavaScript e com CSP estrita mantém o formulário completo. São 25 asserções por largura, 175 no total, aprovadas
localmente no Windows e na CI em Ubuntu e Windows.

Isto não é declaração de conformidade WCAG nem teste com leitor de tela.

## Testes e qualidade

- **Suíte:** 32 testes, 1201 asserções (eram 21/138 na P1), sem pulos.
- **`composer check`:**
  - `validate --strict`;
  - lint de 27 arquivos;
  - PHPUnit;
  - PHPStan no nível máximo;
  - `composer audit` online, sem advisories;
  - exemplo executável.
- **Code Audit:** 0 achados nos arquivos alterados.
- **git-meta:** 0 achados no intervalo publicado.
- **Consumidor Composer descartável:** VCS `https://github.com/gouveatech/media` em `dev-main#e84d266` (também
  em `aa666b0`), sem repositório path nem alias.
  - Dependências resolvidas do Packagist: storage v0.1.0, ui v0.1.1, assets v0.1.0, design-system v0.1.0.
  - Smoke aprovado com autoload PSR-4 padrão e com classmap autoritativo: WebP, JPEG truncado recusado, upload
    gravado, rótulo invisível recusado, picker, tokens.

## CI pública

| Commit | Conteúdo | Run | Resultado |
|---|---|---|---|
| `aa666b01bdd50252c4e2972bf5491b1a05c944b5` | correções D1–D6 | 51855103143 | 25/25, todos os jobs nesse SHA |
| `e84d2668c583dbb3678fdcf387a7ea5ec95a688a` | D7 | 51855699159 | 25/25, todos os jobs nesse SHA |

Os 25 jobs são:

- PHP 8.1, 8.2, 8.3, 8.4 e 8.5 em Ubuntu e Windows;
- navegador em 7 larguras, em Ubuntu e Windows;
- Code Audit e metadados Git.

## Limitações remanescentes

- **Decodificadores nativos:** GD e fileinfo continuam na base confiável. Os limites reduzem o risco, mas não
  provam a ausência de defeitos neles.
- **Corrupção no meio do JPEG:** um JPEG estruturalmente completo, com dados corrompidos no meio dos scans, ainda
  é decodificado com artefatos. Detectar isso exigiria decodificar com `gd.jpeg_ignore_warning=0`, o que também
  recusaria fotos reais com avisos benignos do libjpeg.
- **Orientação fora do JPEG:** a orientação EXIF é aplicada só a JPEG, como o README define. PNG (eXIf) e WebP
  com orientação não são girados.
- **Storage sem escrita atômica:** uma escrita interrompida pode deixar objeto parcial. O caminho é informado na
  exceção e a reconciliação fica com o chamador.
- **Ramo negativo do D7:** não foi executado, porque não há GD sem WebP no ambiente nem na CI.
- **Propriedade NTFS:** não foi verificada nos arquivos criados.

## Arquivos alterados

`src/ImageProcessor.php`, `src/MediaUploadService.php`, `src/MediaChoice.php`, `src/MediaPicker.php`,
`src/Internal/MediaText.php` (novo), `resources/media-picker.css`, `tests/AuditRegressionTest.php` (novo),
`scripts/browser-check.php`, `README.md`, `CHANGELOG.md`, `docs/ARCHITECTURE.md`, `docs/THREAT-MODEL.md`,
`docs/ACCESSIBILITY.md` e este relatório. Os contratos públicos foram preservados: nenhuma assinatura, classe
pública ou exceção pública mudou. `MediaText` é `@internal`.
