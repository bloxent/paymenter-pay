<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bxpay_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('gateway_id')->nullable()->constrained('extensions')->nullOnDelete();
            $table->string('way', 20);
            // Ours goes to the provider, theirs comes back.
            $table->string('ours', 40)->unique();
            $table->string('theirs', 191)->nullable()->index();
            $table->decimal('amount', 14, 2);
            $table->decimal('paid', 14, 2)->nullable();
            $table->string('currency', 3);
            $table->text('link')->nullable();
            $table->string('state', 10)->default('open')->index();
            $table->string('wrong', 300)->nullable();
            $table->text('extra')->nullable();
            $table->dateTime('until');
            $table->dateTime('looked_at')->nullable();
            $table->dateTime('booked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_bxpay_payments');
    }
};
