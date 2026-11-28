<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Maintenance annoncée depuis l'admin. L'application l'affiche en
        // bandeau avant le début. Sans fin connue, ends_at reste vide.
        Schema::create('maintenance_windows', function (Blueprint $table) {
            $table->id();
            $table->string('message', 280);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index('starts_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_windows');
    }
};
