<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Map;

/** The map part of both radar payloads; image paths in the database are relative to public/, the payload gives URL paths. */
final class RadarMap
{
    /** @return array{name: string, image: ?string, lowerImage: ?string} */
    public static function payload(Map $map): array
    {
        return [
            'name' => $map->name,
            'image' => self::urlPath($map->radarImagePath),
            'lowerImage' => self::urlPath($map->lowerRadarImagePath),
        ];
    }

    private static function urlPath(?string $path): ?string
    {
        return $path === null ? null : '/' . $path;
    }
}
