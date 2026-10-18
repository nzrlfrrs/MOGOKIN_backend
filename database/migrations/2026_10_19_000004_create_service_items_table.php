<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->string('item_name', 150);
            $table->decimal('item_price', 10, 2)->default(0);
            $table->integer('quantity')->default(1);
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_items ADD CONSTRAINT service_items_price_check CHECK (item_price >= 0)");
            DB::statement("ALTER TABLE service_items ADD CONSTRAINT service_items_quantity_check CHECK (quantity >= 1)");
            DB::statement("ALTER TABLE service_items ADD CONSTRAINT service_items_subtotal_check CHECK (subtotal >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_items');
    }
};
