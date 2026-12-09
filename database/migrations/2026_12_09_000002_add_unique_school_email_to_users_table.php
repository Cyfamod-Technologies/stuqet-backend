<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit before changing the schema; never silently choose an owner.
        $owners = [];
        $backfill = [];
        foreach (DB::table('shops')->join('users', 'users.id', '=', 'shops.user_id')->select('shops.id', 'shops.user_id', 'shops.business_info')->orderBy('shops.id')->cursor() as $shop) {
            $info = json_decode($shop->business_info ?? '{}', true) ?: [];
            if (!is_array($info)) continue;
            $email = strtolower(trim($info['school_email'] ?? ''));
            if ($email === '') continue;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Invalid legacy school email on shop '.$shop->id.'. Correct it before retrying this migration.');
            }
            if (isset($owners[$email]) && $owners[$email] !== $shop->user_id) {
                throw new RuntimeException('School email is shared by user IDs '.$owners[$email].' and '.$shop->user_id.'. Resolve ownership before retrying this migration.');
            }
            if (isset($backfill[$shop->user_id]) && $backfill[$shop->user_id]['school_email'] !== $email) {
                throw new RuntimeException('User '.$shop->user_id.' has different school emails on multiple shops. Resolve the account identity before retrying.');
            }
            $owners[$email] = $shop->user_id;
            $verified = empty($info['school_email_verified_at']) ? null : \Carbon\Carbon::parse($info['school_email_verified_at'])->format('Y-m-d H:i:s');
            $verified = $verified ?? ($backfill[$shop->user_id]['school_email_verified_at'] ?? null);
            $backfill[$shop->user_id] = ['school_email' => $email, 'school_email_verified_at' => $verified];
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('school_email', 255)->nullable()->unique();
            $table->timestamp('school_email_verified_at')->nullable();
        });
        foreach ($backfill as $userId => $attributes) {
            DB::table('users')->where('id', $userId)->update($attributes);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_school_email_unique');
            $table->dropColumn(['school_email', 'school_email_verified_at']);
        });
    }
};
