<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('Password123!');

        User::query()->updateOrCreate(
            ['email' => 'admin@wallet.test'],
            [
                'name' => 'System Admin',
                'password' => $password,
                'role' => User::ROLE_ADMIN,
            ]
        );

        $customersData = [
            [
                'name' => 'Ali Khan',
                'email' => 'ali@wallet.test',
                'opening_balance' => '250000.00',
            ],
            [
                'name' => 'Sara Ahmed',
                'email' => 'sara@wallet.test',
                'opening_balance' => '120000.00',
            ],
            [
                'name' => 'Hamza Malik',
                'email' => 'hamza@wallet.test',
                'opening_balance' => '30000.00',
            ],
        ];

        $customers = [];

        foreach ($customersData as $data) {
            $user = User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => $password,
                    'role' => User::ROLE_CUSTOMER,
                ]
            );

            $wallet = Wallet::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'balance' => $data['opening_balance'],
                    'held_balance' => '0.00',
                    'currency' => config('wallet.currency', 'PKR'),
                ]
            );

            if ($wallet->wasRecentlyCreated) {
                WalletTransaction::query()->create([
                    'wallet_id' => $wallet->id,
                    'transfer_id' => null,
                    'type' => WalletTransaction::TYPE_OPENING,
                    'amount' => $data['opening_balance'],
                    'balance_before' => '0.00',
                    'balance_after' => $data['opening_balance'],
                    'description' => 'Opening wallet balance',
                ]);
            }

            $customers[$data['email']] = $user;
        }

        // Saved beneficiaries (M-M relation)
        $customers['ali@wallet.test']->beneficiaries()->syncWithoutDetaching([
            $customers['sara@wallet.test']->id => ['nickname' => 'Sara'],
            $customers['hamza@wallet.test']->id => ['nickname' => 'Hamza'],
        ]);

        $customers['sara@wallet.test']->beneficiaries()->syncWithoutDetaching([
            $customers['ali@wallet.test']->id => ['nickname' => 'Ali'],
            $customers['hamza@wallet.test']->id => ['nickname' => 'Hamza'],
        ]);

        $customers['hamza@wallet.test']->beneficiaries()->syncWithoutDetaching([
            $customers['ali@wallet.test']->id => ['nickname' => 'Ali'],
            $customers['sara@wallet.test']->id => ['nickname' => 'Sara'],
        ]);
    }
}
