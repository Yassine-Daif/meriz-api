<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les totaux d'une journée, gardés sans limite de durée. Aucune
        // donnée individuelle : seulement des nombres. Les colonnes d'actifs
        // valent null pour les jours d'avant la mesure.
        Schema::create('daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            $table->unsignedInteger('signups')->default(0);
            $table->unsignedInteger('signups_student')->default(0);
            $table->unsignedInteger('signups_teacher')->default(0);
            $table->unsignedInteger('verified_signups')->default(0);
            $table->unsignedInteger('active_day')->nullable();
            $table->unsignedInteger('active_week')->nullable();
            $table->unsignedInteger('active_month')->nullable();
            $table->unsignedInteger('active_web')->nullable();
            $table->unsignedInteger('active_desktop')->nullable();
            $table->unsignedInteger('documents_created')->default(0);
            $table->unsignedInteger('submissions')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_stats');
    }
};
