# Architecture

## Responsibilities

- `MediaUploadService` composes the stable Storage upload and file contracts. Generic files use the caller's
  `UploadPolicy`; images are captured after Storage validation and before any persistent write.
- `ImageProcessor` checks byte signatures, format agreement, dimensions and resource budgets, applies JPEG
  orientation, performs crop/resize, then encodes with GD. Re-encoding removes EXIF and other source metadata.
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
