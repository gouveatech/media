# GT-FRAMEWORK-068-MEDIA-P1

## Retomada

- Feito: núcleo Media sobre Storage, UI e Assets; suíte local, auditoria e sete viewports Chrome passaram.
- Decisão: GD é o único backend desta P1; EXIF é removido por reencode; o picker funciona sem JavaScript.
- Bloqueio atual: primeiro push e CI pública pendentes; não há tag, Release nem cadastro Packagist.
- Próximo passo: publicar `main`, confirmar a matriz CI e registrar os SHAs finais e o catálogo ADM.

## Veredito provisório

**MEDIA P1 IMPLEMENTADA LOCALMENTE; HOMOLOGAÇÃO NO GITHUB PENDENTE.** A P1 não cria tag, GitHub Release ou
cadastro Packagist. Os 42 pacotes públicos permanecem inalterados.

## Escopo implementado

- `MediaUploadService::storeFile()` encaminha uploads genéricos para a allow-list explícita de Storage.
- `MediaUploadService::storeImage()` reutiliza `Storage\UploadHandler` para validar bytes, extensão, tamanho e
  scanner. Os bytes validados ficam em buffer de memória limitado e não são persistidos antes da sanitização.
- `ImageProcessor` aceita JPEG, PNG e WebP, valida assinatura/MIME/decoder, limites de bytes/pixels/dimensões e
  estimativa de memória; aplica orientação EXIF JPEG e reencoda a imagem para remover EXIF e demais metadados.
- `ImageTransform` permite resize proporcional, recorte retangular validado e saída JPEG, PNG ou WebP.
- `MediaPicker` gera radios nativos, labels e previews com UI `RenderScope`, URL policy e escaping. A seleção e
  submissão usam HTML comum sem JavaScript.
- `MediaAssets` declara a folha externa do picker pelo catálogo de Assets.

## Contratos e dependências

- PHP `>=8.1 <8.6`, `ext-fileinfo`, `ext-gd`, `psr/http-message`.
- Runtime: `gouveatech/storage ^0.1.0`, `gouveatech/ui ^0.1.1`, `gouveatech/assets ^0.1.0`.
- Multitenant e UI Live são opcionais. A aplicação passa uma instância de Storage já escopada ao tenant. Media não
  guarda tenant, autorização, URLs públicas ou catálogo persistente.
- GD é usado como único backend; não é necessária instalação simultânea de GD e Imagick.
- O cropper JavaScript permanece opcional e fora do candidato P1; resize e crop server-side estão implementados.

## Verificações

Executado no candidato local final com PHP 8.5.13 no Windows:

| Verificação | Evidência |
|---|---|
| `composer validate --strict` | aprovado |
| PHPUnit | 21 testes, 138 assertions; nenhum teste ignorado, aviso, risky ou deprecated |
| PHPStan máximo sem baseline | aprovado, sem erros |
| Lint e exemplo | 25 arquivos sem erros; exemplo gerou WebP 16x10 e registrou 1 asset |
| `composer audit --locked` | audit online aprovado; sem advisories |
| MediaPicker Chrome, CSP, 7 larguras e fallback sem JS | aprovado em 1920, 1440, 1024, 768, 430, 390 e 360 CSS px; 7 assertions em cada processo isolado |
| Code Audit `scan` e `git-meta` | `scan --changed` e `scan . --fail-on low`: 43 arquivos, zero achados; `git-meta` após commit |
| GitHub CI PHP 8.1–8.5, Ubuntu/Windows | pendente |

## Riscos e limites

- Reencode e MIME real não substituem antivírus; o scanner de Storage é opcional e fail-closed quando configurado.
- O processo depende de GD e dos decodificadores nativos instalados com PHP. WebP de saída depende de WebP habilitado
  no build de GD.
- O aplicativo é responsável por autorizar acesso, escolher Storage tenant-scoped, persistir metadados e servir
  downloads com `nosniff` e `Content-Disposition` seguro.
- As verificações automatizadas do picker não certificam WCAG e não substituem testes com leitor de tela ou teclado
  físico.

## SHAs e CI

Preencher depois do primeiro push e da execução pública. Não criar tag, Release ou versão Packagist nesta missão.
