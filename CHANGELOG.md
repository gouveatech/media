# Changelog

## 0.2.0 — 2026-12-28

- The license is now source-available under MIT + Commons Clause 1.0 + GouveaTech Commercial Integration and
  Attribution Addendum 1.0. Earlier releases (`v0.1.0`) remain under their original MIT terms.
- Composer requirements now accept the source-available releases of: `gouveatech/assets` ^0.1.0 || ^0.2.1, `gouveatech/storage` ^0.1.0 || ^0.2.0, `gouveatech/ui` ^0.1.1 || ^0.2.0.
- PHP code, APIs and behavior are unchanged.

## 0.1.0 — 2026-12-25

First stable release. See [`docs/RELEASE-NOTES-v0.1.0.md`](docs/RELEASE-NOTES-v0.1.0.md).

- Add safe image upload processing over Storage with byte-verified JPEG, PNG and WebP inputs.
- Strip image metadata, normalize JPEG EXIF orientation, and support bounded resize, crop and WebP output.
- Add a no-JavaScript MediaPicker and optional Assets stylesheet registration.
- Add PHP 8.1–8.5 quality and browser CI definitions.

### Fixed by the independent audit (GT-FRAMEWORK-070)

- A failed image write no longer deletes the destination object: the write does not prove ownership, and the object
  may belong to a concurrent writer. Storage without atomic writes reports `MediaStorageException` instead.
- Truncated JPEG files are rejected; GD previously decoded them with gray padding.
- The working-memory estimate now follows GD's real allocations (per-row blocks, page and chunk rounding, PNG row
  buffers, encoder copies), so a restricted `memory_limit` yields `MediaLimitException` instead of a fatal error.
  The decoded source is released before encoding, JPEG output is composited onto white during resampling, and the
  encoded image is size-checked in a temporary stream before it is read into memory. A 4000x3000 photo now fits
  the default limits.
- MediaPicker legends, labels and alternative text reject C1 controls and text made only of invisible characters.
- An input format that the installed GD build cannot decode (WebP and JPEG are optional GD features) is reported as
  `MediaProcessingUnavailableException` before decoding, instead of `InvalidMediaException`.
- The picker stylesheet uses Design System color tokens (with the previous colors as fallbacks), so it follows the
  light and dark themes.
