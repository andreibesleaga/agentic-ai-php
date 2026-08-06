<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use GdImage;
use RuntimeException;

/**
 * Downscale to fit inside a 1024×1024 box (never enlarging) and re-encode as
 * PNG — the GD equivalent of the TypeScript original's
 * `sharp(...).resize(1024, 1024, { fit: "inside", withoutEnlargement: true })`
 * and of the Python port's `Pillow.thumbnail`.
 *
 * A cost, latency and payload-size control (ADR-003), not an image-quality one.
 * It also means a 60 MB DICOM export cannot be posted to a provider by accident.
 */
final readonly class ImagePreparer
{
    /** Images are downscaled to fit this box before submission. */
    public const int MAX_IMAGE_EDGE = 1024;

    public function prepare(string $imagePath): ImagePart
    {
        $source = $this->load($imagePath);

        try {
            $scaled = $this->scaleToBox($source);
        } finally {
            imagedestroy($source);
        }

        try {
            return new ImagePart($this->encodePng($scaled));
        } finally {
            imagedestroy($scaled);
        }
    }

    private function load(string $imagePath): GdImage
    {
        if (!is_file($imagePath)) {
            throw new RuntimeException("Image not found: {$imagePath}");
        }

        $image = @imagecreatefromstring((string) @file_get_contents($imagePath));
        if (!$image instanceof GdImage) {
            throw new RuntimeException("Unsupported or corrupt image: {$imagePath}");
        }

        return $image;
    }

    /** `withoutEnlargement`: a small image is returned at its own size. */
    private function scaleToBox(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(self::MAX_IMAGE_EDGE / $width, self::MAX_IMAGE_EDGE / $height, 1.0);

        $scaled = imagescale($source, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        if (!$scaled instanceof GdImage) {
            throw new RuntimeException('Failed to resize image.');
        }

        return $scaled;
    }

    private function encodePng(GdImage $image): string
    {
        ob_start();
        $ok = imagepng($image);
        $bytes = (string) ob_get_clean();

        if (!$ok || $bytes === '') {
            throw new RuntimeException('Failed to encode image as PNG.');
        }

        return $bytes;
    }
}
