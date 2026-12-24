<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payment_receptions', 'payment_installment_id')) {
            return;
        }

        Schema::table('payment_receptions', function (Blueprint $table) {
            $table->foreignId('payment_installment_id')
                ->nullable()
                ->after('service_order_id')
                ->constrained('payment_installments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_receptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_installment_id');
        });
    }
};
