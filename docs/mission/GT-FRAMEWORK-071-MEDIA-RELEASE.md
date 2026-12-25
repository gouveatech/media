# GT-FRAMEWORK-071-MEDIA-RELEASE — Publicação P3/P4 do Media 0.1.0

## Retomada

- Feito e provado: tag anotada `v0.1.0` → `19e5036`, GitHub Release estável com ZIP e SHA-256, Packagist com auto-update e webhook único, consumidor público, integridade arquivo a arquivo, regressão publicada 28/28 e CI 25/25.
- Decisões fechadas: a tag aponta para um commit só de documentação depois do SHA auditado `e84d266`. O diff funcional é vazio e o workflow de release confere isso.
- Bloqueio atual: nenhum.
- Próximo passo: nenhum nesta frente. O ramo negativo do D7 (GD sem WebP) continua sem execução real, como registrado abaixo.

Agente: Claudinho (Claude Code). Data: 25/12/2026. Etapas P3 e P4 da Onda 2, Raia 2C.

## Veredito

**MEDIA v0.1.0 PUBLICADO E HOMOLOGADO NO PACKAGIST.**

## 1. SHAs e objetos

| Item | Valor |
|---|---|
| SHA funcional aprovado na P2 (070) | `e84d2668c583dbb3678fdcf387a7ea5ec95a688a` |
| Commit de preparação da release (alvo da tag) | `19e50366f653ac5933d2d43cd3a8717f2d5a5293` |
| Objeto da tag anotada `v0.1.0` | `aa3bb3c8b51a4a45189f8951d71055a3f1f95db9` (tipo `tag`, alvo `19e5036…`) |
| Workflow de release | `a17b095569e32c25dc598093c775d741db14c4d2` |
| Workflow de regressão publicada | `c657acde25e875608bd195f1571967932419b59b` |

Diff funcional entre o SHA aprovado e o alvo da tag, sem saída:

```
git diff --exit-code e84d266 19e5036 -- composer.json composer.lock src resources examples tests \
  scripts phpunit.xml.dist phpstan.neon.dist .gitattributes .github
```

O commit `19e5036` mudou somente `CHANGELOG.md`, `README.md`, `SECURITY.md` e `docs/RELEASE-NOTES-v0.1.0.md` (arquivo novo). Nenhum código funcional foi alterado nesta missão. O `release.yml` repete essa verificação antes de publicar: tipo e alvo da tag, ancestralidade em relação ao SHA aprovado e diff funcional vazio.

## 2. Preparação documental (P3)

- `CHANGELOG.md`: seção `0.1.0 — 2026-12-25` com as correções D1–D7 da auditoria 070.
- `README.md`: instalação `composer require gouveatech/media:^0.1`, versão atual e nova seção **Limitations**.
- `SECURITY.md`: tabela de versões suportadas (0.1.x) e o canal de relato.
- `docs/RELEASE-NOTES-v0.1.0.md`: destaques, garantias, limitações conhecidas, verificação e requisitos.
- Conferidos sem necessidade de mudança: `composer.json` (contrato preservado), `LICENSE` (MIT), `docs/ARCHITECTURE.md`, `docs/THREAT-MODEL.md`, `docs/ACCESSIBILITY.md` e os exemplos.

Contrato preservado:

- PHP `>=8.1 <8.6`.
- Obrigatórios: `ext-fileinfo`, `ext-gd`, `psr/http-message ^1.1||^2.0`, `gouveatech/storage ^0.1.0`, `gouveatech/ui ^0.1.1` e `gouveatech/assets ^0.1.0`.
- Sugeridos: `gouveatech/multitenant` e `gouveatech/ui-live`.
- O Design System chega de forma transitiva, pelo UI.

Limitações documentadas:

- GD é o backend obrigatório; WebP depende do suporte do GD; Imagick não é necessário.
- O cropper em JavaScript é opcional e não faz parte da 0.1.0.
- JPEG completo com corrupção interna pode exibir defeitos visuais.
- A orientação EXIF é aplicada somente a JPEG.
- Uma escrita interrompida em Storage não atômico pode deixar arquivo parcial; a limpeza cabe à aplicação.
- Autorização e isolamento entre tenants cabem à aplicação.
- Não há certificação WCAG.
- A correção D7 foi revisada, mas não reproduzida num ambiente sem suporte a WebP (seção 9).

## 3. Tag e GitHub Release

- Não havia tag nem Release antes. Antes da tag, o CI `51857858594` passou em 25/25 no commit `19e5036`.
- Release: https://github.com/gouveatech/media/releases/tag/v0.1.0
  - id 497791017, estável (`draft=false`, `prerelease=false`), publicada em 2026-12-25T22:36:04Z.
  - Criada pelo run `51858357857` do workflow *Stable release*.
- O segundo run do *Stable release* (`51859211913`, disparado pelo push de `c657acd`, job `publish` de 4 s) concluiu com sucesso pelo caminho sem efeito ("already exists"). O repositório segue com uma Release e uma tag.

| Artefato | Bytes | SHA-256 |
|---|---|---|
| `gouveatech-media-v0.1.0.zip` (Release) | 73118 | `08deddcea393c66ca026c1bb580cae717351704f8296bdac2377b3d26911af2e` |
| `gouveatech-media-v0.1.0.zip.sha256` | 94 | (contém o hash acima) |
| dist do Packagist (zipball `19e5036`) | 73244 | `32bdebf0c4541eac84af9fb4c563227bed846ee9f6fa38fe798545d996dd2712` |

## 4. As seis evidências P4

1. **Cadastro público no Packagist.** https://packagist.org/packages/gouveatech/media foi cadastrado pela sessão autenticada do proprietário, sem token novo. O JSON público aponta o repositório `https://github.com/gouveatech/media`. O aviso de nomes semelhantes listava pacotes de outros vendors; o nome vem do `composer.json`, portanto não é fork.
2. **Versão indexada no SHA correto.** `v0.1.0` tem source e dist em `19e50366f653ac5933d2d43cd3a8717f2d5a5293`. As únicas versões são `v0.1.0` e `dev-main`, e os requisitos batem com o contrato.
3. **Auto-update ativo.** A página do pacote exibe "This package is auto-updated." A marca sozinha não foi tomada como prova (ver item 4).
4. **Webhook funcional.**
   - Em `/settings/hooks` há um único hook, id 729880776, apontando para `https://packagist.org/api/github`, com eventos `push` e `repository_advisory` e "Last delivery was successful".
   - Sincronização observada: antes do push, `dev-main` estava em `a17b095`. O push normal de `c657acd` saiu às 22:41:06 UTC. Às 22:41:14 UTC, `repo.packagist.org/p2/gouveatech/media~dev.json` já mostrava `c657acd`, sem atualização manual, igual ao `git ls-remote` de `main`.
5. **Instalação pública pelo Composer.**
   - Projeto vazio, sem `repositories`, path, VCS local, alias, versão dev ou dependência privada.
   - `composer require gouveatech/media:0.1.0` instalou `media 0.1.0`, `storage 0.1.0`, `ui 0.1.1`, `assets 0.1.0`, `design-system 0.1.0` e `psr/http-message 2.0`.
   - Para os testes entraram ainda `nyholm/psr7 1.8.3` e `psr/http-factory 1.1.0`, uma implementação PSR-7 e não dependência do Media.
   - `validate --strict` OK; `audit --locked` sem advisories.
   - Não foram instalados `multitenant`, `ui-live`, `package.json`, `node_modules` nem Imagick.
6. **Integridade da distribuição.**
   - Comparados arquivo a arquivo: o ZIP da Release, o dist do Packagist, `git archive` de `19e5036` e o `vendor/gouveatech/media` do consumidor. Cada um tem 48 arquivos, e `diff -r` não mostra diferença entre nenhum par.
   - Os ZIPs diferem em bytes (73118 contra 73244) só pelo empacotamento.

## 5. Testes funcionais no pacote instalado do Packagist (§10)

Consumidor público, PHP 8.5 no Windows, com PSR-4 e depois com classmap autoritativo. Resultado: 23 PASS e 0 FAIL em cada modo.

- `storeFile` permitido; `storeImage` válido.
- PNG com extensão `.jpg` recusado (`UploadRejectedException`); JPEG truncado recusado.
- Limite de bytes e limite de dimensões recusados.
- Resize 64x48 → 32x24; crop 20x10; crop fora dos limites recusado.
- Conversão para JPEG, PNG e WebP.
- EXIF `Make` removido e orientação 6 aplicada, com saída em JPEG, PNG e WebP.
- Falha de escrita propagada (`FileAlreadyExists`) sem apagar o arquivo alheio (regressão D1).
- Varredura de `memory_limit` em subprocessos: 12, 16 e 20 MB recusados com limite; 24 a 40 MB processados; nenhum fatal (regressão D3).
- MediaPicker: estrutura, escape, múltiplos pickers com ids únicos, texto invisível recusado e URL insegura recusada.

## 6. Regressão do pacote publicado (§11)

### Execução local

Suíte da tag executada contra `vendor` instalado do Packagist, com `--fail-on-skipped --fail-on-warning --fail-on-risky`:

- 32 testes e 1201 asserções aprovados, com PSR-4 e com classmap autoritativo.
- `browser-check.php` da tag, usando os resources do vendor (idênticos aos da tag): 25 verificações × 7 larguras = 175 PASS no Chrome real.

### Workflow público `published.yml`

Run `51858958051` em `c657acd`: **Success, 28/28 jobs**, 3m16s.

- `published-suite`, 10/10 (PHP 8.1–8.5 × Ubuntu e Windows). Cada job:
  - instala a 0.1.0 do Packagist e confere versão, source e dist;
  - compara o vendor com `git archive` da tag;
  - roda a suíte da tag sem testes pulados, com PSR-4 e com classmap autoritativo;
  - guarda `composer.lock` e o JUnit como artefatos.
- `published-browser`, 14/14 (Ubuntu e Windows × 360, 390, 430, 768, 1024, 1440 e 1920 px):
  - Chrome real com viewport CSS efetivo;
  - temas claro e escuro, dois pickers, navegação por teclado, CSP estrita e fallback sem JavaScript;
  - nenhum evento simulado no lugar de interação.
- `published-minimal`, 4/4 (Ubuntu e Windows × PHP 8.1 e 8.5):
  - instala só o Media e os pacotes de runtime, sem `ui-live`, `multitenant` ou Node;
  - processa, armazena e renderiza com PSR-4 e com classmap autoritativo.
- Artefatos: 24 (10 da suíte e 14 do navegador).

## 7. CI por SHA

| Commit | Workflow | Run | Resultado |
|---|---|---|---|
| `19e5036` (alvo da tag) | CI | 51857858594 | 25/25 |
| `a17b095` | CI | 51858154150 | 25/25 |
| `a17b095` | Stable release | 51858357857 | Success (criou a Release) |
| `c657acd` | CI | 51858957944 | 25/25 (10 quality, 14 browser, Code Audit e git-meta) |
| `c657acd` | Published package regression | 51858958051 | 28/28 |
| `c657acd` | Stable release | 51859211913 | Success (sem efeito) |

O commit deste relatório também dispara CI e regressão publicada. O resultado está registrado no catálogo do ADM.

## 8. Metadados GitHub (§13, padrão 069)

| Campo | Antes | Depois |
|---|---|---|
| Description | terminava em "In development." | "Secure PHP media toolkit for file validation, image processing, and visual media selection." |
| Homepage | vazia | `https://packagist.org/packages/gouveatech/media` (responde 200) |
| Topics | 9 tópicos | preservados: file-validation, gd, gouveatech, image-processing, media, php, php-library, server-rendered, uploads |
| Seções | releases 1, deployments 0, packages 1 | preservadas |

A API pública confirma o resultado: repositório público, branch `main`, não arquivado, issues ativas.

## 9. Testes negativos e ramos não exercitados

- **D7 (GD sem suporte ao formato): NÃO EXECUTADO.** Todo ambiente disponível, local e na CI, tem `WebP Support = yes`. A correção foi revisada no código e não é declarada como testada.
- Imagick: nenhum caminho depende dele, e a ausência de dependência foi verificada. Não há teste com Imagick carregado.
- Escrita interrompida em Storage não atômico: limitação documentada, sem teste de interrupção física.
- Certificação WCAG: não declarada. As verificações de navegador cobrem só o que listam.

## 10. Qualidade

composer validate --strict, PHPUnit, PHPStan no nível máximo, `composer audit`, Chrome, Code Audit e git-meta passaram em cada commit, pelos jobs de CI acima. Code Audit e git-meta também rodaram localmente antes de cada push (0 achados).

## 11. Limitações operacionais

- O limite da API anônima do GitHub (60 requisições por hora) foi atingido durante o acompanhamento. Os runs foram lidos pela sessão autenticada do proprietário no github.com, sem criar token.
- O proprietário NTFS dos arquivos criados não foi verificado.
