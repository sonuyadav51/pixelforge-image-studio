<?php

namespace Database\Seeders;

use App\Billing\Ledger;
use App\Enums\LedgerType;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local development only: a demo user and an admin, both with password "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(Ledger $ledger): void
    {
        $demo = User::factory()->create([
            'name' => 'Demo User',
            'email' => 'asksonuaa+demo@gmail.com',
        ]);
        $ledger->addCredit($demo, 5_000_000_000, LedgerType::Welcome, 'Welcome credit');

        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'asksonuaa+admin@gmail.com',
            'is_admin' => true,
        ]);
        $ledger->addCredit($admin, 5_000_000_000, LedgerType::Welcome, 'Welcome credit');
    }
}
