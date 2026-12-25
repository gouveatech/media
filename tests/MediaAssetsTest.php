<?php
declare(strict_types=1);

namespace GouveaTech\Media\Tests;

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Media\Integration\Assets\MediaAssets;
use PHPUnit\Framework\TestCase;

final class MediaAssetsTest extends TestCase
{
    public function testRegistersExternalPickerStylesheet(): void
    {
        $catalog = new AssetCatalog();
        MediaAssets::register($catalog, 'vendor/gouveatech/media/resources/media-picker.css');

        self::assertTrue($catalog->has(MediaAssets::PICKER_STYLESHEET));
        self::assertSame('stylesheet', $catalog->ordered()[0]->type->value);
    }
}
