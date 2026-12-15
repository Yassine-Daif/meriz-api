<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // is_public : faux quand le donateur a choisi un don privé sur Ko-fi.
        // is_test : envoi d'essai (bouton « Send test » ou marqué à la main),
        // jamais compté pour le masquage des pubs. seen_at : vu dans l'admin.
        Schema::table('supporter_payments', function (Blueprint $table) {
            $table->boolean('is_public')->default(true)->after('is_subscription');
            $table->boolean('is_test')->default(false)->after('is_public');
            $table->timestamp('seen_at')->nullable()->after('paid_at');
        });

        // L'essai Ko-fi déjà reçu porte cet identifiant fixe.
        DB::table('supporter_payments')
            ->where('kofi_transaction_id', '00000000-1111-2222-3333-444444444444')
            ->update(['is_test' => true, 'seen_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('supporter_payments', function (Blueprint $table) {
            $table->dropColumn(['is_public', 'is_test', 'seen_at']);
        });
    }
};
