<?php

namespace App\Support;

use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DateRange
{
    /** @return array{0:CarbonImmutable,1:CarbonImmutable} */
    public static function forBusiness(Request $request, Business $business): array
    {
        return self::forTimezone($request, $business->timezone);
    }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} */
    public static function forTimezone(Request $request, string $timezone): array
    {
        $request->validate(['range' => ['sometimes', 'in:day,month,year']]);
        $now = CarbonImmutable::now($timezone);
        $range = $request->query('range', 'day');
        $start = match ($range) {
            'month' => $now->startOfMonth()->startOfDay(),
            'year' => $now->startOfYear()->startOfDay(),
            default => $now->startOfDay(),
        };

        return [$start, $now];
    }
}
