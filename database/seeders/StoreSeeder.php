<?php

namespace Database\Seeders;

use App\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        // Datos ficticios de la primera tienda
        $store = Store::updateOrCreate(
            ['code' => 'SEV01'],
            [
                'name' => 'carnes4you Sevilla',
                'legal_name' => 'Carnes4You Sevilla S.L.',
                'tax_id' => '841000001',
                'street' => 'Calle Feria 25',
                'postal_code' => '41003',
                'city' => 'Sevilla',
                'province' => 'Sevilla',
                'phone' => '955000000',
                'email' => 'sevilla@carnes4you.example',
                'timezone' => 'Europe/Madrid',
                'is_active' => true,
            ]
        );

        // Horario: lunes a viernes mañana y tarde, sábado solo mañana, domingo cerrado.
        // Se borra y se vuelve a crear para que el seeder sea repetible.
        DB::table('store_opening_hours')->where('store_id', $store->id)->delete();

        $now = now();
        $hours = [];

        foreach ([1,2,3,4,5] as $weekday) {
            $hours[] = ['store_id' => $store->id, 'weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '14:00', 'created_at' => $now, 'updated_at' => $now];
            $hours[] = ['store_id' => $store->id, 'weekday' => $weekday, 'opens_at' => '17:00', 'closes_at' => '20:30', 'created_at' => $now, 'updated_at' => $now];
        }

        $hours[] = ['store_id' => $store->id, 'weekday' => 6, 'opens_at' => '09:00', 'closes_at' => '14:00', 'created_at' => $now, 'updated_at' => $now];

        DB::table('store_opening_hours')->insert($hours);

        // Festivos que afectan a todas las tiendas (store_id nulo).
        $holidays = [
            '2027-01-01' => 'Año Nuevo',
            '2027-01-06' => 'Reyes Magos',
            '2027-12-25' => 'Navidad',
        ];

        DB::table('closed_dates')->whereNull('store_id')->whereIn('closed_on', array_keys($holidays))->delete();

        foreach ($holidays as $date => $reason) {
            DB::table('closed_dates')->insert([
                'store_id' => null,
                'closed_on' => $date,
                'reason' => $reason,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}