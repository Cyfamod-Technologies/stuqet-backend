<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        foreach (['users' => ['school_id' => 'unsignedBigInteger', 'food_interests' => 'json'], 'carts' => ['food_selection' => 'json'], 'order_details' => ['food_selection' => 'json'], 'orders' => ['delivery_option' => 'string', 'status_history' => 'json', 'cancel_reason' => 'text'], 'addresses' => ['label' => 'string']] as $name => $fields) {
            foreach ($fields as $field => $type) if (!Schema::hasColumn($name, $field)) Schema::table($name, fn (Blueprint $table) => $table->$type($field)->nullable());
        }
    }
    // Preserve school_id: existing installations may already own this shared column.
    public function down(): void {
        foreach (['users' => ['food_interests'], 'carts' => ['food_selection'], 'order_details' => ['food_selection'], 'orders' => ['delivery_option', 'status_history', 'cancel_reason'], 'addresses' => ['label']] as $name => $fields) Schema::table($name, fn (Blueprint $table) => $table->dropColumn($fields));
    }
};
