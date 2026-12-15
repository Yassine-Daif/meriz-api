<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Détails d'une demande d'annonce (sujet « annonce ») : entreprise,
        // site, formule... Vide pour un message de contact ordinaire.
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->json('details')->nullable()->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn('details');
        });
    }
};
