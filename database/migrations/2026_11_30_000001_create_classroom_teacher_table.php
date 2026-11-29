<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Co-profs d'une classe. Sans accepted_at, la ligne est une
        // invitation en attente et ne donne aucun accès.
        Schema::create('classroom_teacher', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('can_grade')->default(true);
            $table->boolean('can_assign')->default(true);
            $table->boolean('can_students')->default(true);
            $table->boolean('can_library')->default(true);
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['classroom_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_teacher');
    }
};
