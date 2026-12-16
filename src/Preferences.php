<?php

namespace Superbraga\Notifications;

final class Preferences
{
    // Null represents an unreadable record. Never replace it with an empty map.
    public static function merge(?string $raw, array $changes, bool $overwrite): ?string
    {
        $map = json_decode($raw ?? '{}');
        if ($map === []) {
            $map = new \stdClass();
        }
        if (!is_object($map)) {
            return null;
        }
        $dirty = false;
        foreach ($changes as $key => $value) {
            if (property_exists($map, $key) && (!$overwrite || $map->$key === $value)) {
                continue;
            }
            $map->$key = $value;
            $dirty = true;
        }
        return $dirty ? json_encode($map, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION) : $raw ?? '{}';
    }
}
