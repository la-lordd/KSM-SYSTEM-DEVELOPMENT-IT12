<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $customers = [
            [
                'email' => 'walk-in@ksm-pos.test',
                'fname' => 'Walk-in',
                'lname' => 'Customer',
                'contact_number' => '09000000001',
            ],
            [
                'email' => 'demo-contractor@ksm-pos.test',
                'fname' => 'Demo',
                'lname' => 'Contractor',
                'contact_number' => '09000000002',
            ],
            [
                'email' => 'demo-customer@ksm-pos.test',
                'fname' => 'Demo',
                'lname' => 'Customer',
                'contact_number' => '09000000003',
            ],
        ];

        DB::transaction(function () use ($customers): void {
            foreach ($customers as $customer) {
                Customer::firstOrCreate(
                    ['email' => $customer['email']],
                    [
                        'fname' => $customer['fname'],
                        'lname' => $customer['lname'],
                        'birthdate' => '1990-01-01',
                        'contact_number' => $customer['contact_number'],
                        'city' => 'Manila',
                        'province' => 'Metro Manila',
                        'country' => 'Philippines',
                    ]
                );
            }
        });
    }
}
