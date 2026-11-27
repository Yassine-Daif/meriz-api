<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            // Mode examen : jamais actif par défaut, c'est le prof qui le pose
            // et le lève. Les outils rendus à l'élève pendant l'épreuve sont
            // dans exam_settings.
            $table->boolean('exam_mode')->default(false)->after('live_tracking_enabled_at');
            $table->timestamp('exam_mode_started_at')->nullable()->after('exam_mode');
            $table->json('exam_settings')->nullable()->after('exam_mode_started_at');
            $table->index('exam_mode');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropIndex(['exam_mode']);
            $table->dropColumn(['exam_mode', 'exam_mode_started_at', 'exam_settings']);
        });
    }
};
