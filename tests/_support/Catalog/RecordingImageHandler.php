<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use CodeIgniter\Images\Handlers\GDHandler;

/**
 * The GD handler, recording the size of the image each step that makes a
 * second buffer (flatten, rotate) works on. Register it as the "gd"
 * handler in Config\Images for a test, and reset() before.
 */
final class RecordingImageHandler extends GDHandler
{
    /**
     * @var list<array{step: string, width: int, height: int}>
     */
    public static array $steps = [];

    public static function reset(): void
    {
        self::$steps = [];
    }

    /**
     * The largest side any recorded step worked at.
     */
    public static function largestSide(): int
    {
        $side = 0;

        foreach (self::$steps as $step) {
            $side = max($side, $step['width'], $step['height']);
        }

        return $side;
    }

    protected function _flatten(int $red = 255, int $green = 255, int $blue = 255)
    {
        $this->record('flatten');

        return parent::_flatten($red, $green, $blue);
    }

    protected function _rotate(int $angle): bool
    {
        $this->record('rotate');

        return parent::_rotate($angle);
    }

    private function record(string $step): void
    {
        $image = $this->createImage();

        // flatten() sizes its new buffer from the handler, not the image
        self::$steps[] = [
            'step'   => $step,
            'width'  => max(imagesx($image), (int) $this->width),
            'height' => max(imagesy($image), (int) $this->height),
        ];
    }
}
