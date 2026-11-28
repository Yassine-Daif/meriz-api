<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rétention par vague d'inscription : combien de comptes inscrits une
        // semaine donnée reviennent 1, 4 et 8 semaines plus tard. Totaux
        // seulement, calculés chaque nuit tant que l'activité est gardée.
        Schema::create('cohort_retention', function (Blueprint $table) {
            $table->id();
            $table->date('cohort_week')->unique();
            $table->unsignedInteger('size')->default(0);
            $table->unsignedInteger('week_1')->nullable();
            $table->unsignedInteger('week_4')->nullable();
            $table->unsignedInteger('week_8')->nullable();
            $table->timestamps();
        });

        // Ouvertures d'un exercice de la banque, comptées par jour. Ni
        // compte, ni adresse, ni navigateur : un total par exercice.
        Schema::create('exercise_opens', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('exercise', 40);
            $table->string('mode', 10);
            $table->unsignedInteger('count')->default(0);

            $table->unique(['day', 'exercise', 'mode']);
        });

        // Adoption de la 2.0, relevée chaque nuit sur les documents.
        Schema::table('daily_stats', function (Blueprint $table) {
            $table->unsignedInteger('docs_inheritance')->nullable();
            $table->unsignedInteger('docs_relative')->nullable();
            $table->unsignedInteger('docs_cif')->nullable();
            $table->unsignedInteger('docs_reviewed')->nullable();
            $table->unsignedInteger('exams_started')->nullable();
            $table->unsignedInteger('exercises_opened')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('daily_stats', function (Blueprint $table) {
            $table->dropColumn(['docs_inheritance', 'docs_relative', 'docs_cif', 'docs_reviewed', 'exams_started', 'exercises_opened']);
        });
        Schema::dropIfExists('exercise_opens');
        Schema::dropIfExists('cohort_retention');
    }
};
