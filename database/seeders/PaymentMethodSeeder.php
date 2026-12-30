<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $numbers = [
            'dana' => '081200001111',
            'gopay' => '081200002222',
            'shopeepay' => '081200003333',
            'bca' => '1234567890',
            'seabank' => '901234567890',
        ];

        foreach ($numbers as $code => $number) {
            DB::table('kos_promotion_methods')->where('code', $code)->update([
                'account_number' => $number,
                'account_name' => 'Raihan Alvian Nuryansyah',
                'is_active' => true,
            ]);
        }
    }
}
