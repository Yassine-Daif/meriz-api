<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            // Objet du schéma auquel la bulle est accrochée, et son décalage.
            // La position absolue reste écrite : un ancien client la lit.
            $table->string('anchor_id', 64)->nullable();
            $table->double('anchor_dx')->nullable();
            $table->double('anchor_dy')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn(['anchor_id', 'anchor_dx', 'anchor_dy']);
        });
    }
};
