<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messages envoyés depuis le formulaire de contact du site, lus dans
        // l'admin. Ni adresse IP ni navigateur : seulement ce que la
        // personne a écrit. Supprimés au bout de 12 mois (ContactMessage).
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->nullable();
            $table->string('email', 254);
            $table->string('topic', 20);
            $table->text('message');
            $table->string('language', 2);
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['handled_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
