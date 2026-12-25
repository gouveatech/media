<?php
declare(strict_types=1);

namespace GouveaTech\Media\Tests;

use GouveaTech\Media\MediaChoice;
use GouveaTech\Media\MediaPicker;
use GouveaTech\Ui\Ui;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MediaPickerTest extends TestCase
{
    public function testRendersEscapedNativeControlsWithASelectedChoice(): void
    {
        $scope = (new Ui())->scope(idPrefix: 'media');
        $html = (new MediaPicker())->render('avatar', 'Choose an image', [
            new MediaChoice('one', '<First>', '/media/one.png', 'First preview'),
            new MediaChoice('two', 'Second', '/media/two.png'),
        ], $scope, 'two')->toString();

        self::assertStringContainsString('&lt;First&gt;', $html);
        self::assertStringNotContainsString('<First>', $html);
        self::assertStringContainsString('type="radio"', $html);
        self::assertStringContainsString('name="avatar"', $html);
        self::assertStringContainsString('checked', $html);
        self::assertStringContainsString('for="media-media-choice-', $html);
        self::assertStringContainsString('loading="lazy"', $html);
    }

    public function testRendersAnAccessibleEmptyStateWithoutJavaScript(): void
    {
        $scope = (new Ui())->scope(idPrefix: 'media');
        $html = (new MediaPicker())->render('cover', 'Cover image', [], $scope)->toString();

        self::assertStringContainsString('<fieldset', $html);
        self::assertStringContainsString('<legend', $html);
        self::assertStringContainsString('Nenhuma mídia disponível.', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    public function testRejectsUnsafePreviewUrls(): void
    {
        $this->expectException(\GouveaTech\Ui\Exception\UnsafeUrlException::class);
        new MediaChoice('bad', 'Unsafe', 'javascript:alert(1)');
    }

    public function testRejectsUnknownSelectedChoice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MediaPicker())->render('avatar', 'Choose an image', [new MediaChoice('one', 'One', '/one.png')], (new Ui())->scope(), 'missing');
    }

    public function testEnforcesChoiceAndFieldBounds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MediaPicker())->render('bad[]', 'Images', [], (new Ui())->scope());
    }
}
