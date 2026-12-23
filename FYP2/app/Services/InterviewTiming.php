<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InterviewTiming
{
    public const DEFAULTS = ['interview_seconds' => 300, 'interview_grace_seconds' => 20];

    public static function current(): array
    {
        if (! Schema::hasTable('ai_model_settings')) {
            return self::DEFAULTS;
        }

        return DB::table('ai_model_settings')
            ->whereIn('settingKey', array_keys(self::DEFAULTS))
            ->pluck('settingValue', 'settingKey')
            ->map(fn ($value) => (int) $value)
            ->all() + self::DEFAULTS;
    }
}
