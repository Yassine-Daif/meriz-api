<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La plateforme et la version de l'application qui se sert du jeton,
        // relevées dans les entêtes X-Meriz-Platform et X-Meriz-Version, et
        // le dernier jour d'activité relevé : il évite de réécrire le même
        // jour à chaque appel (voir RecordActivity).
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('client_platform', 16)->nullable()->after('last_used_at');
            $table->string('client_version', 20)->nullable()->after('client_platform');
            $table->date('client_active_on')->nullable()->after('client_version');
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['client_platform', 'client_version', 'client_active_on']);
        });
    }
};
