<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Annonces affichées sur meriz.fr et l'accueil de l'appli. Une seule
        // à la fois (exclusivité) : les périodes ne se chevauchent pas.
        Schema::create('sponsors', function (Blueprint $table) {
            $table->id();
            $table->string('advertiser', 120);
            $table->string('title', 60);
            $table->string('text', 140);
            $table->string('url', 500);
            $table->string('image_path')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        // Compteurs par jour : affichages et clics. Aucune donnée de visiteur.
        Schema::create('sponsor_stats', function (Blueprint $table) {
            $table->foreignId('sponsor_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);

            $table->primary(['sponsor_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsor_stats');
        Schema::dropIfExists('sponsors');
    }
};
