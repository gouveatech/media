<?php
declare(strict_types=1);

namespace GouveaTech\Media\Integration\Assets;

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetType;

/** Registers MediaPicker's external stylesheet with the application's stable Assets catalog. */
final class MediaAssets
{
    public const PICKER_STYLESHEET = 'media/picker';

    public static function register(AssetCatalog $catalog, string $sourcePath): void
    {
        $catalog->add(new AssetDefinition(self::PICKER_STYLESHEET, $sourcePath, AssetType::Stylesheet));
    }
}
