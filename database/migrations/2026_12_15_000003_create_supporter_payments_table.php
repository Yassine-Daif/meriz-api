<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Soutiens reçus par Ko-fi (webhook). Un soutien rattaché à un compte
        // d'au moins 3 permet de masquer les publicités pendant 30 jours.
        Schema::create('supporter_payments', function (Blueprint $table) {
            $table->id();
            $table->string('kofi_transaction_id', 100)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 254)->nullable();
            $table->string('from_name', 120)->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3);
            $table->string('type', 30);
            $table->boolean('is_subscription')->default(false);
            $table->text('message')->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['user_id', 'paid_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('supporter_code', 12)->nullable()->unique();
            $table->boolean('hide_ads')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['supporter_code']);
            $table->dropColumn(['supporter_code', 'hide_ads']);
        });
        Schema::dropIfExists('supporter_payments');
    }
};
