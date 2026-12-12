<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $users = DB::table('users')->where('user_type', 'seller')->whereNotNull('phone')->lockForUpdate()->get(['id', 'phone']);
            $seen = [];
            foreach ($users as $user) {
                $phone = \App\Support\SellerPhone::normalize($user->phone);
                if ($phone === '') continue;
                if (isset($seen[$phone])) throw new \RuntimeException('Seller phone normalization has duplicate owners. Resolve duplicates before migrating.');
                $seen[$phone] = $user->id;
            }
            foreach ($users as $user) DB::table('users')->where('id', $user->id)->update(['phone' => \App\Support\SellerPhone::normalize($user->phone) ?: null]);
        });
    }
    public function down(): void { /* Formatting cannot be reconstructed; preserve normalized identity. */ }
};
