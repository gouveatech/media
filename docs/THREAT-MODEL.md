# Threat model

## Protected assets

- Application and tenant files stored behind `StorageInterface`.
- PHP worker memory and CPU used to inspect or transform untrusted image bytes.
- Browser markup and same-origin form values rendered by `MediaPicker`.
- Sensitive image metadata, including EXIF location and device information.

## Adversary input

The package treats file bytes, client filename, HTTP media type, Storage directory input, picker labels, values and
preview URLs as untrusted. Upload transport validation and MIME detection are delegated to Storage's
`UploadHandler`; the processor independently checks MIME bytes and decoder format agreement.

## Controls

- Client names never form a path; Storage creates a random upload name for generic files, and Media creates a
  separate random output name for transformed images.
- Storage path validation refuses traversal, controls, reserved Windows names and unsafe segments.
- Image processing limits input bytes, dimensions, total pixels, output bytes and estimated working memory before
  GD decode. Crop rectangles are checked after JPEG orientation normalization.
- Images are re-encoded, which removes EXIF and other source metadata. WebP output requires WebP support in GD.
- MediaPicker applies UI URL validation and contextual escaping, renders native labelled radios, and uses an
  external stylesheet that remains compatible with a strict CSP.
- No upload is executed or included by this package. Storage scanner errors reject the upload.

## Residual risks and caller duties

- GD and fileinfo are native decoders and remain part of the trusted computing base; keep PHP and native libraries
  patched. Resource limits reduce but cannot prove absence of every decoder defect.
- MIME and successful decoding are not malware scans. Configure Storage's scanner integration when the threat model
  requires one.
- Media does not authorize access, choose the tenant or persist a media catalogue. The caller must pass a correctly
  scoped Storage implementation and authorize reads and writes.
- A valid preview URL can still point at an unauthorized application route. The caller controls URL generation and
  route access.
- Deployments must prevent user content from being executed and should send `nosniff` and safe download headers.
