<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Render\RenderScope;
use InvalidArgumentException;

/** A native-radio media selector. It has a complete HTML form fallback and requires no JavaScript. */
final class MediaPicker
{
    /** @param array<array-key, mixed> $choices */
    public function render(
        string $name,
        string $legend,
        array $choices,
        RenderScope $scope,
        ?string $selectedValue = null,
    ): TrustedHtml {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $name) !== 1) {
            throw new InvalidArgumentException('Media picker field names must be simple HTML form identifiers.');
        }
        if (preg_match('//u', $legend) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $legend) === 1
            || trim($legend) === ''
            || strlen($legend) > 240
        ) {
            throw new InvalidArgumentException('A media picker legend must be non-empty UTF-8 within 240 bytes.');
        }
        if (!array_is_list($choices) || count($choices) > 100) {
            throw new InvalidArgumentException('A media picker can render at most 100 choices.');
        }

        $seen = [];
        $selectedFound = $selectedValue === null;
        foreach ($choices as $choice) {
            if (!$choice instanceof MediaChoice) {
                throw new InvalidArgumentException('Media picker choices must be MediaChoice values.');
            }
            if (isset($seen[$choice->value])) {
                throw new InvalidArgumentException('Media picker choice values must be unique.');
            }
            $seen[$choice->value] = true;
            $selectedFound = $selectedFound || $selectedValue === $choice->value;
        }
        if (!$selectedFound) {
            throw new InvalidArgumentException('The selected media value is not present in the choices.');
        }

        $legendHtml = Element::render('legend', Attributes::of(['class' => 'gt-media-picker__legend']), $legend);
        if ($choices === []) {
            $empty = Element::render('p', Attributes::of(['class' => 'gt-media-picker__empty']), 'Nenhuma mídia disponível.');
            return Element::render(
                'fieldset',
                Attributes::of(['class' => 'gt-media-picker', 'id' => $scope->id('media-picker')]),
                TrustedHtml::join($legendHtml, $empty),
            );
        }

        $items = [];
        foreach ($choices as $choice) {
            $id = $scope->id('media-choice');
            $input = Element::render('input', Attributes::of([
                'type' => 'radio',
                'name' => $name,
                'id' => $id,
                'value' => $choice->value,
                'checked' => $selectedValue === $choice->value,
            ]));
            $image = Element::render('img', Attributes::of([
                'src' => $choice->previewUrl,
                'alt' => $choice->alt,
                'loading' => 'lazy',
                'decoding' => 'async',
            ]));
            $label = Element::render('span', Attributes::of(['class' => 'gt-media-picker__label']), $choice->label);
            $content = Element::render(
                'label',
                Attributes::of(['class' => 'gt-media-picker__choice', 'for' => $id]),
                TrustedHtml::join($input, $image, $label),
            );
            $items[] = Element::render('li', Attributes::none(), $content);
        }

        $list = Element::render('ul', Attributes::of(['class' => 'gt-media-picker__grid']), TrustedHtml::join(...$items));
        return Element::render(
            'fieldset',
            Attributes::of(['class' => 'gt-media-picker', 'id' => $scope->id('media-picker')]),
            TrustedHtml::join($legendHtml, $list),
        );
    }
}
