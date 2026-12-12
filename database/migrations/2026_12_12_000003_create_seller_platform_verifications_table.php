<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('seller_platform_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('platform', 20);
            $table->string('email');
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['user_id', 'platform']);
        });
    }
    public function down(): void { Schema::dropIfExists('seller_platform_verifications'); }
};
