<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fresh-install setup only. Converting a live currency base requires a separate accounting review. */
class NairaBaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['products', 'orders', 'wallets'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                $this->command?->warn('Skipping NGN base setup: existing amounts require a currency audit.');
                return;
            }
        }
        DB::transaction(function () {
            DB::table('currencies')->updateOrInsert(['code' => 'NGN'], [
                'name' => 'Nigerian Naira', 'symbol' => '₦', 'exchange_rate' => 1, 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $id = DB::table('currencies')->where('code', 'NGN')->value('id');
            DB::table('currencies')->where('id', '!=', $id)->update(['status' => 0]);
            DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => (string) $id, 'updated_at' => now()]);
        });
        Cache::forget('business_settings'); Cache::forget('system_default_currency');
    }
}
