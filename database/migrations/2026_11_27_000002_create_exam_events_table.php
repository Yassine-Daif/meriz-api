<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trace d'une séance d'examen. source vaut server quand le serveur a
        // constaté l'événement lui-même, client quand le navigateur l'a
        // signalé (indicatif, il peut manquer ou être falsifié).
        Schema::create('exam_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('source', 10);
            $table->json('details')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['assignment_id', 'occurred_at']);
            $table->index(['assignment_id', 'user_id', 'type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_events');
    }
};
