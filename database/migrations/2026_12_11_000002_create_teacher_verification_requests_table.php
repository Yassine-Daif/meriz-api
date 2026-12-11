<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes de vérification prof, pour une adresse que la liste des
 * domaines scolaires ne reconnaît pas. Un administrateur valide ou refuse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('institution', 200);
            $table->text('message')->nullable();
            $table->string('locale', 5)->default('fr');
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_verification_requests');
    }
};
