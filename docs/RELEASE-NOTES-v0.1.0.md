# gouveatech/media v0.1.0

First stable release of the GouveaTech Media library for PHP 8.1–8.5 (MIT). It stores uploads through
`gouveatech/storage`, re-encodes images with GD so source metadata never reaches persistent storage, and renders an
accessible, server-side media selector that works without JavaScript.

## Highlights

- `MediaUploadService::storeImage()` validates the upload through Storage's `UploadHandler` (transport errors,
  MIME detected from the bytes, extension match, byte limit, optional fail-closed scanner), processes the captured
  bytes and writes only the re-encoded image under a random name. `storeFile()` stores generic files with the
  caller's `UploadPolicy`.
- `ImageProcessor` accepts JPEG, PNG and WebP, checks byte signature and decoder agreement, JPEG completeness,
  dimensions, pixel count, input and output bytes and a working-memory estimate before decoding, applies JPEG EXIF
  orientation (all eight values) and removes EXIF, GPS and other metadata by re-encoding.
- `ImageTransform`: proportional resize, rectangular crop on the oriented image, JPEG, PNG or WebP output and
  quality. `MediaLimits` holds every bound.
- `MediaPicker` and `MediaChoice`: native fieldset, legend and labelled radios with preview images, contextual
  escaping and UI URL policy; a plain form submits the selection. `MediaAssets` publishes the token-based picker
  stylesheet through `gouveatech/assets`.

## Guarantees

- A restricted `memory_limit` produces `MediaLimitException` instead of a fatal error: the estimate follows GD's
  real allocations and is checked against `MediaLimits::$maxWorkingBytes` and the PHP limit. A 4000x3000 photo fits
  the default limits.
- A failed write never deletes the destination object, because the failure does not prove this call created it.
- Truncated JPEG data is rejected.
- An input or output format that the installed GD build does not support raises
  `MediaProcessingUnavailableException`.
- Picker text is valid UTF-8 without C0/C1 controls and must contain a visible character; everything is escaped.
- The picker follows the Design System light and dark themes.

## Known limitations

- GD is the required image backend in v0.1.0; Imagick is not required and not used. WebP input and output need
  WebP support in the GD build.
- The optional JavaScript cropper listed in the roadmap is not part of this version.
- A structurally complete JPEG with corrupted scan data can still decode with visual artifacts.
- EXIF orientation is applied to JPEG only; PNG (`eXIf`) and WebP orientation are not applied.
- With a Storage backend that does not report atomic writes, an interrupted write can leave a partial object.
  Media reports its path in `MediaStorageException`; the application is responsible for cleaning it up.
- The application is responsible for authorization, tenant selection (pass a tenant-scoped Storage), metadata
  persistence and serving policy (`nosniff`, `Content-Disposition`).
- Accessibility was checked with automated tests and real-Chrome measurements; no WCAG conformance is claimed and no
  screen-reader or physical-device testing was done.
- GD and fileinfo remain native decoders in the trusted computing base.

## Verification

- Independent audit GT-FRAMEWORK-070 approved functional commit `e84d2668c583dbb3678fdcf387a7ea5ec95a688a` after
  fixing seven findings:
  - a failed write deleting another operation's object (D1);
  - truncated JPEG accepted (D2);
  - memory estimate below the real peak, causing fatal errors (D3);
  - inconsistent default limits (D4);
  - invisible and C1 picker text (D5);
  - picker ignoring the dark theme (D6);
  - unsupported GD formats reported as invalid files (D7).

  D1–D6 have regression tests that fail on the P1 commit. The D7 branch for a GD build without WebP support was
  reviewed in code but not executed, because every available build supports WebP.
- CI: PHP 8.1–8.5 on Ubuntu and Windows (32 tests, 1201 assertions, including restricted-`memory_limit` subprocess
  sweeps), real Chrome on Ubuntu and Windows at seven exact CSS widths in light and dark themes (two pickers, trusted
  keyboard flow, strict CSP, no JavaScript), PHPStan max, Composer strict and audit, the example, Code Audit and Git
  metadata.

## Requirements

`php >=8.1 <8.6`, `ext-fileinfo`, `ext-gd`, `psr/http-message ^1.1 || ^2.0`, `gouveatech/storage ^0.1.0`,
`gouveatech/ui ^0.1.1` and `gouveatech/assets ^0.1.0`. `gouveatech/multitenant` and `gouveatech/ui-live` are
optional suggestions. No Node.js, React or Imagick.
