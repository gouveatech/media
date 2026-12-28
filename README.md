# GouveaTech Media

Secure image uploads and processing over GouveaTech Storage, with an accessible server-rendered media selector.
Supports PHP 8.1–8.5 and requires the GD extension. It does not require a JavaScript framework or Node.js.

```bash
composer require gouveatech/media:^0.2
```

Current version: 0.1.0. See the [release notes](docs/RELEASE-NOTES-v0.1.0.md) and the [changelog](CHANGELOG.md).

## Upload and process an image

`MediaUploadService` delegates upload errors, real MIME detection, extension matching, byte limits, random storage
names and optional scanning to `gouveatech/storage`. It captures the validated bytes in a bounded in-memory buffer,
decodes them with GD and writes only the re-encoded image to persistent storage.

```php
use GouveaTech\Media\ImageFormat;
use GouveaTech\Media\ImageTransform;
use GouveaTech\Media\MediaUploadService;
use GouveaTech\Storage\Local\LocalStorage;

$storage = new LocalStorage('/srv/app/private-media');
$media = (new MediaUploadService())->storeImage(
    $request->getUploadedFiles()['photo'],
    $storage,
    'tenants/acme',
    new ImageTransform(width: 1200, height: 1200, format: ImageFormat::Webp),
);
```

The upload name and HTTP `Content-Type` are informational only. The Storage upload contract checks the bytes with
`ext-fileinfo`. JPEG, PNG and WebP are accepted for image processing. The processor removes metadata by decoding
and re-encoding; JPEG EXIF orientation is applied before re-encoding. It enforces input bytes, dimensions, pixel
count, output bytes and a working-memory estimate before decoding. The estimate follows GD's real allocations and is
checked against both `MediaLimits::$maxWorkingBytes` and the PHP `memory_limit`, so an image that does not fit is
refused with `MediaLimitException` rather than a fatal error. Truncated JPEG files are rejected.

A failed write is never cleaned up by deleting the destination, because the failure does not prove that this call
created the object there. Storage backends with atomic writes leave nothing behind; with a backend that does not
report atomic writes, `MediaStorageException` names the path that may hold a partial object.

The generic `storeFile()` method accepts a caller-owned `Storage\Upload\UploadPolicy`, so this package does not
duplicate the file allow-list or malware scanner contracts from Storage. Storage scans are fail-closed. Apps should
use a private or tenant-scoped Storage instance and serve user media with `X-Content-Type-Options: nosniff` and a
safe `Content-Disposition` policy.

## MediaPicker

`MediaPicker` renders native radio controls, labels and previews with UI's contextual escaping and URL policy. It
does not need JavaScript to select or submit a media identifier.

```php
use GouveaTech\Media\MediaChoice;
use GouveaTech\Media\MediaPicker;
use GouveaTech\Ui\Ui;

$scope = (new Ui())->scope();
$html = (new MediaPicker())->render('avatar', 'Choose an image', [
    new MediaChoice('avatar-1', 'Profile image', '/media/avatar-1.webp', 'Profile image preview'),
], $scope);
```

Register the external stylesheet through Assets with an application-owned relative source path:

```php
use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Media\Integration\Assets\MediaAssets;

$catalog = new AssetCatalog();
MediaAssets::register($catalog, 'vendor/gouveatech/media/resources/media-picker.css');
```

The caller owns authorization, tenant selection, persistence of media records, URL routing and form validation.
The optional Multitenant integration is provided by passing a tenant-scoped Storage implementation. UI Live is
optional; normal HTML forms remain available without it. A browser cropper is optional roadmap scope and is not
part of version 0.1.0.

See [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), [`docs/THREAT-MODEL.md`](docs/THREAT-MODEL.md),
[`docs/ACCESSIBILITY.md`](docs/ACCESSIBILITY.md) and [`examples/basic.php`](examples/basic.php).

## Limitations

- GD is the required image backend; Imagick is not required. WebP needs WebP support in the GD build.
- The optional JavaScript cropper is not part of this version.
- A complete JPEG with corrupted scan data can decode with visual artifacts.
- EXIF orientation is applied to JPEG only.
- An interrupted write on Storage without atomic writes can leave a partial object; the application cleans it up
  using the path reported in `MediaStorageException`.
- Authorization and tenant isolation belong to the application.
- No WCAG conformance is claimed.

## Verification

Run `composer check` for strict metadata validation, PHP lint, PHPUnit, maximum-level PHPStan, online Composer audit
and the executable example. The real-Chrome picker check takes one exact width per process, for example
`php scripts/browser-check.php 430`; the CI matrix runs each accepted width on Ubuntu and Windows.

## License

Starting with `v0.2.0`, this package is source-available under the MIT License, Commons Clause 1.0 and
GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, modification and
integration into commercial software and SaaS, and restricts selling or hosting the package itself or a
substantially equivalent derivative. Earlier releases (`v0.1.0`) remain under their original MIT terms. This is not an
OSI-approved open source license. See [LICENSE](LICENSE).
