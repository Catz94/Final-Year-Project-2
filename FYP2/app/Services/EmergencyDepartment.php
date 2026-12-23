<?php

namespace App\Services;

final class EmergencyDepartment
{
    /** @param list<string> $availableNames */
    public static function destination(array $availableNames): ?string
    {
        // Both callers supply the hospital's staffed departments in name order.
        $firstEmergency = null;
        foreach ($availableNames as $name) {
            if (! preg_match('/\b(?:emergency|kecemasan)\b/iu', $name)) {
                continue;
            }
            $firstEmergency ??= $name;
            if (! preg_match('/\b(?:green|yellow|red|zone|zon|hijau|kuning|merah)\b/iu', $name)) {
                return $name;
            }
        }

        return $firstEmergency;
    }
}
