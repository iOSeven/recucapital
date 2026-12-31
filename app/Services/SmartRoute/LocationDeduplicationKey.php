<?php

namespace App\Services\SmartRoute;

class LocationDeduplicationKey
{
    public function normalizePhone(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $phone = preg_replace('/[\s().-]/', '', ltrim(trim($phone), "'"));
        if (preg_match('/^\d{8,15}$/', $phone)) {
            $phone = '+'.$phone;
        }

        return $phone;
    }

    public function make(?string $phone, string|int|float $latitude, string|int|float $longitude): string
    {
        if (filled($phone)) {
            return hash('sha256', 'phone:'.preg_replace('/\D/', '', $phone));
        }

        $latitude = number_format((float) $latitude, 5, '.', '');
        $longitude = number_format((float) $longitude, 5, '.', '');

        return hash('sha256', "coordinates:{$latitude},{$longitude}");
    }
}
