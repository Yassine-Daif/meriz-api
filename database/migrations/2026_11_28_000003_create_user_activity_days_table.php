<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les jours où un compte s'est servi de l'API, et depuis quelle
        // plateforme. Rien d'autre : ni heure, ni adresse, ni action. Sert
        // seulement à compter les actifs distincts sur 7 et 30 jours, puis
        // part au bout de 35 jours (voir meriz:daily-stats).
        Schema::create('user_activity_days', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('platform', 16);

            $table->unique(['user_id', 'day', 'platform']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_days');
    }
};
