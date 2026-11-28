<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assistance intégrée au site et à l'application (à la place de WhatsApp) :
 * une conversation par client ou propriétaire, l'assistant répond aux questions courantes,
 * puis l'équipe VIVI prend le relais depuis l'administration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations_assistance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // assistant : réponses automatiques ; equipe : en attente ou suivie par un conseiller ; resolue : terminée
            $table->string('statut', 12)->default('assistant');
            $table->string('profil', 20)->default('client');          // client, proprietaire (au moment de l'ouverture)
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();   // conseiller qui a répondu en dernier
            $table->timestamp('dernier_message_le')->nullable();
            $table->timestamp('equipe_demandee_le')->nullable();
            $table->timestamp('lu_utilisateur_le')->nullable();
            $table->timestamp('lu_equipe_le')->nullable();
            $table->timestamps();
            $table->index(['statut', 'dernier_message_le']);
        });

        Schema::create('messages_assistance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations_assistance')->cascadeOnDelete();
            $table->string('auteur', 12);                              // utilisateur, assistant, equipe
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('texte');
            $table->json('suggestions')->nullable();                   // réponses rapides proposées après un message de l'assistant
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_assistance');
        Schema::dropIfExists('conversations_assistance');
    }
};
