<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Media\ImageFormat;
use GouveaTech\Media\ImageTransform;
use GouveaTech\Media\Integration\Assets\MediaAssets;
use GouveaTech\Media\MediaChoice;
use GouveaTech\Media\MediaPicker;
use GouveaTech\Media\MediaUploadService;
use GouveaTech\Media\StoredMedia;
use GouveaTech\Storage\Local\LocalStorage;
use GouveaTech\Ui\Ui;
use Nyholm\Psr7\UploadedFile;

$image = imagecreatetruecolor(24, 16);
if (!$image instanceof GdImage) {
    throw new RuntimeException('GD could not create the synthetic example image.');
}
$color = imagecolorallocate($image, 52, 102, 153);
if ($color === false) {
    throw new RuntimeException('GD could not allocate the synthetic example color.');
}
imagefill($image, 0, 0, $color);
ob_start();
imagepng($image);
$bytes = ob_get_clean();
if (!is_string($bytes)) {
    throw new RuntimeException('The synthetic example image could not be encoded.');
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-media-example-' . bin2hex(random_bytes(8));
$storage = new LocalStorage($root, createRoot: true);
$stream = fopen('php://temp', 'w+b');
if (!is_resource($stream) || fwrite($stream, $bytes) !== strlen($bytes)) {
    throw new RuntimeException('The synthetic example upload could not be prepared.');
}
rewind($stream);
$upload = new UploadedFile($stream, strlen($bytes), UPLOAD_ERR_OK, 'example.png', 'image/png');
$stored = null;

try {
    $stored = (new MediaUploadService())->storeImage(
        $upload,
        $storage,
        'examples',
        new ImageTransform(width: 16, height: 16, format: ImageFormat::Webp),
    );
    $scope = (new Ui())->scope();
    $picker = (new MediaPicker())->render('image', 'Example media', [
        new MediaChoice('example', 'Processed synthetic image', '/media/' . $stored->path->value(), 'Blue sample image'),
    ], $scope, 'example');
    $assets = new AssetCatalog();
    MediaAssets::register($assets, 'vendor/gouveatech/media/resources/media-picker.css');

    fwrite(STDOUT, 'Stored ' . $stored->mimeType . ' ' . $stored->width . 'x' . $stored->height . ', sha256 ' . $stored->sha256 . "\n");
    fwrite(STDOUT, 'Picker HTML bytes: ' . strlen($picker->toString()) . '; registered assets: ' . count($assets->all()) . "\n");
} finally {
    if ($stored instanceof StoredMedia) {
        $storage->delete($stored->path);
    }
    if (is_dir($root . DIRECTORY_SEPARATOR . 'examples')) {
        rmdir($root . DIRECTORY_SEPARATOR . 'examples');
    }
    if (is_dir($root)) {
        rmdir($root);
    }
}
