<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les réponses envoyées depuis l'administration, une ligne par envoi.
        Schema::create('contact_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('locale', 2);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        // new, replied ou handled. handled_at reste rempli pour les messages
        // traités : un message ancien garde son état.
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('status', 10)->default('new')->after('language')->index();
        });
        DB::table('contact_messages')->whereNotNull('handled_at')->update(['status' => 'handled']);
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });
        Schema::dropIfExists('contact_replies');
    }
};
