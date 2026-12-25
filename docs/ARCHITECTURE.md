# Architecture

## Responsibilities

- `MediaUploadService` composes the stable Storage upload and file contracts. Generic files use the caller's
  `UploadPolicy`; images are captured after Storage validation and before any persistent write.
- `ImageProcessor` checks byte signatures, format agreement, JPEG completeness, dimensions, the crop rectangle on
  the oriented size and the working-memory estimate before decoding. It then applies JPEG orientation, performs
  crop/resize, releases the source and encodes with GD into a temporary stream. Re-encoding removes EXIF and other
  source metadata.

## Memory model

GD's bundled allocator counts toward `memory_limit`, so an under-estimate ends in a fatal error. The estimate is the
largest processing stage: decode (input copy, plus a full RGBA row buffer for PNG), orientation (source and rotated
copy), resample (source and target) and encode (target, the RGBA copy made by the PNG and WebP encoders, and the
encoded result, capped by `maxOutputBytes` because larger output is refused by size before it is read). Images are
costed as GD allocates them, one block per row, rounded to the PHP allocator's bins, 4 KiB pages and 2 MiB chunks.
The audit sweep in `tests/AuditRegressionTest.php` runs real subprocesses across restricted memory limits.
- `MediaPicker` composes only UI `Attributes`, `Element`, `TrustedHtml` and a per-render `RenderScope`. It stores no
  request or tenant state.
- `MediaAssets` registers the external picker stylesheet with the stable Assets catalog.

## Boundaries

Storage owns paths, upload transport validation, the configurable extension allow-list, scanner integration and
backend behavior. Media never derives a Storage path from the client filename. The application owns authorization,
tenant context, metadata persistence, URL generation and serving policy. A tenant-scoped Storage instance must be
passed for tenant data; Media does not keep a current tenant globally.

GD is the one image backend in P1, so Composer requires `ext-gd`; applications do not need both GD and Imagick.
The optional cropper JavaScript is outside this P1. The picker uses native HTML radio controls and a normal form.
