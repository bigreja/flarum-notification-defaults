<?php

namespace Superbraga\Notifications;

final class Preferences
{
    // Null represents an unreadable record. Never replace it with an empty map.
    public static function merge(?string $raw, array $changes, bool $overwrite): ?string
    {
        $source = $raw ?? '{}';
        $map = json_decode($source);
        // Re-encoding a very large integer as a float could damage unrelated settings.
        if (preg_match('/[0-9]{19}/', $source)
            && json_decode($source, true) !== json_decode($source, true, 512, JSON_BIGINT_AS_STRING)) {
            return null;
        }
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
        if (!$dirty) {
            return $source;
        }
        $json = json_encode($map, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false || strlen($json) > 65535 ? null : $json;
    }
}
