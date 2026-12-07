<?php

namespace Opencast\Models;

/** Uploaded previews are stored as validated raster data URLs in room_scenes. */
class RoomSceneImage
{
    const MAX_BYTES = 1048576;
    const MAX_CONFIG_BYTES = 8388608;

    public static function decode($image)
    {
        if (!is_string($image) || strlen($image) > 4 * ceil(self::MAX_BYTES / 3) + 64
            || !preg_match('~^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$~D', $image, $matches)) {
            throw new \InvalidArgumentException('Bitte ein PNG-, JPEG- oder WebP-Bild mit höchstens 1 MiB hochladen.');
        }
        $data = base64_decode($matches[2], true);
        $size = $data === false ? false : @getimagesizefromstring($data);
        if ($data === false || strlen($data) > self::MAX_BYTES || !$size
            || $size['mime'] !== $matches[1] || $size[0] > 4096 || $size[1] > 4096) {
            throw new \InvalidArgumentException('Ungültiges Vorschaubild (maximal 4096 × 4096 Pixel und 1 MiB).');
        }
        return ['mime' => $matches[1], 'data' => $data];
    }
}
