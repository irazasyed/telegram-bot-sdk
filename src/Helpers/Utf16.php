<?php

namespace Telegram\Bot\Helpers;

/**
 * Telegram measures MessageEntity offsets and lengths in UTF-16 code units,
 * not bytes or code points, so text has to be cut in those units.
 */
final class Utf16
{
    /**
     * Substring of $text addressed in UTF-16 code units.
     */
    public static function substr(string $text, int $offset, ?int $length = null): string
    {
        $units = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');

        $slice = $length === null
            ? substr($units, $offset * 2)
            : substr($units, $offset * 2, $length * 2);

        return mb_convert_encoding($slice, 'UTF-8', 'UTF-16LE');
    }
}
