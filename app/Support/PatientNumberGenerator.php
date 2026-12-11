<?php

namespace App\Support;

use App\Models\PatientProfile;
use Illuminate\Support\Str;

class PatientNumberGenerator
{
    public static function generate(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = 'LS'.now()->format('Ymd').str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

            if (! PatientProfile::query()->where('patient_id', $number)->exists()) {
                return $number;
            }
        }

        return 'LS'.now()->format('YmdHis').Str::upper(Str::random(2));
    }
}
