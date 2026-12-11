<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Domaines scolaires ajoutés depuis l'administration, sans déploiement.
 * Ils s'ajoutent à config/academic.php et aux listes de resources/academic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_domains', function (Blueprint $table) {
            $table->id();
            $table->string('pattern')->unique();
            $table->string('country', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_domains');
    }
};
