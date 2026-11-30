<?php

declare(strict_types=1);

namespace Asignua\FilamentImageAnnotations\Support;

/**
 * Keys of host models (the annotated record, the user) are integers, UUIDs or ULIDs. A database can hand an
 * integer key back as "42", and PHP turns the array key "42" into 42, so keys are compared as strings and never
 * cast to int.
 */
final class Keys
{
    /**
     * Two keys name the same record.
     */
    public static function same(int|string|null $a, int|string|null $b): bool
    {
        return $a !== null && $b !== null && (string) $a === (string) $b;
    }

    /**
     * A key as read back from a column: an int for a whole positive number (so integer keys stay ints, as before),
     * a non-empty string (UUID / ULID) as is; null for anything else.
     */
    public static function normalize(mixed $id): int|string|null
    {
        if (is_int($id)) {
            return $id > 0 ? $id : null;
        }

        if (!is_string($id)) {
            return null;
        }

        $id = trim($id);

        if ($id === '') {
            return null;
        }

        if (ctype_digit($id)) {
            return (int) $id > 0 && strlen($id) < 19 ? (int) $id : $id;
        }

        return strlen($id) <= 64 ? $id : null;
    }

    /**
     * The key as it is written to a key column: a string, which fits an integer, a UUID / ULID and a string column
     * alike (PostgreSQL refuses to compare a varchar column with an integer).
     */
    public static function column(int|string|null $id): ?string
    {
        return $id === null ? null : (string) $id;
    }
}
