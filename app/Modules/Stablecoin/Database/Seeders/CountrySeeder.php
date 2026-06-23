<?php

namespace App\Modules\Stablecoin\Database\Seeders;

use App\Modules\Stablecoin\Models\Country;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $countries = [
            ['name' => 'Kenya',       'iso' => 'KE', 'currency' => 'KES', 'flag' => '🇰🇪', 'status' => 'active'],
            ['name' => 'Uganda',      'iso' => 'UG', 'currency' => 'UGX', 'flag' => '🇺🇬', 'status' => 'active'],
            ['name' => 'Tanzania',    'iso' => 'TZ', 'currency' => 'TZS', 'flag' => '🇹🇿', 'status' => 'active'],
            ['name' => 'S. Africa',   'iso' => 'ZA', 'currency' => 'ZAR', 'flag' => '🇿🇦', 'status' => 'active'],
            ['name' => 'Zambia',      'iso' => 'ZM', 'currency' => 'ZMW', 'flag' => '🇿🇲', 'status' => 'active'],
            ['name' => 'Cameroon',    'iso' => 'CM', 'currency' => 'XAF', 'flag' => '🇨🇲', 'status' => 'active'],
            ['name' => 'Senegal',     'iso' => 'SN', 'currency' => 'XOF', 'flag' => '🇸🇳', 'status' => 'active'],
            ['name' => 'Ivory Coast', 'iso' => 'CI', 'currency' => 'XOF', 'flag' => '🇨🇮', 'status' => 'active'],
            ['name' => 'Botswana',    'iso' => 'BW', 'currency' => 'BWP', 'flag' => '🇧🇼', 'status' => 'active'],
            ['name' => 'Malawi',      'iso' => 'MW', 'currency' => 'MWK', 'flag' => '🇲🇼', 'status' => 'active'],
            ['name' => 'DR Congo',    'iso' => 'CD', 'currency' => 'CDF', 'flag' => '🇨🇩', 'status' => 'active'],
            ['name' => 'Congo',       'iso' => 'CG', 'currency' => 'XAF', 'flag' => '🇨🇬', 'status' => 'active'],
            ['name' => 'Mali',        'iso' => 'ML', 'currency' => 'XOF', 'flag' => '🇲🇱', 'status' => 'active'],
            ['name' => 'Togo',        'iso' => 'TG', 'currency' => 'XOF', 'flag' => '🇹🇬', 'status' => 'active'],
            ['name' => 'B. Faso',     'iso' => 'BF', 'currency' => 'XOF', 'flag' => '🇧🇫', 'status' => 'active'],
            ['name' => 'Benin',       'iso' => 'BJ', 'currency' => 'XOF', 'flag' => '🇧🇯', 'status' => 'active'],
            ['name' => 'Gabon',       'iso' => 'GA', 'currency' => 'XAF', 'flag' => '🇬🇦', 'status' => 'active'],
            ['name' => 'Nigeria',     'iso' => 'NG', 'currency' => 'NGN', 'flag' => '🇳🇬', 'status' => 'active'],
            ['name' => 'Ghana',       'iso' => 'GH', 'currency' => 'GHS', 'flag' => '🇬🇭', 'status' => 'coming_soon'],
        ];

        foreach ($countries as $country) {
            Country::updateOrCreate(['iso' => $country['iso']], $country);
        }
    }
}
