<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // « Mon réglage » : des conventions réutilisables, d'un document à l'autre.
        Schema::table('users', function (Blueprint $table) {
            $table->json('conventions_preset')->nullable();
        });

        // Conventions d'un devoir : { conventions: {...}, imposed: bool }.
        Schema::table('assignments', function (Blueprint $table) {
            $table->json('conventions_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('conventions_preset'));
        Schema::table('assignments', fn (Blueprint $table) => $table->dropColumn('conventions_settings'));
    }
};
