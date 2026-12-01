<?php

declare(strict_types=1);

namespace App\Database;

final class MigrationPlan
{
    private const NAME_PATTERN = '/^\d{3}_[a-z0-9_]+\.sql$/';

    /**
     * @param list<string> $available file names found on disk
     * @param list<string> $applied   names recorded in schema_migrations
     * @return list<string> names still to run, in order
     */
    public static function pending(array $available, array $applied): array
    {
        foreach ($available as $name) {
            if (preg_match(self::NAME_PATTERN, $name) !== 1) {
                throw new \InvalidArgumentException('Invalid migration file name: ' . $name);
            }
        }

        $missing = array_diff($applied, $available);

        if ($missing !== []) {
            throw new \RuntimeException('Applied migration missing on disk: ' . implode(', ', $missing));
        }

        $pending = array_values(array_diff($available, $applied));
        sort($pending, SORT_STRING);

        return $pending;
    }
}
