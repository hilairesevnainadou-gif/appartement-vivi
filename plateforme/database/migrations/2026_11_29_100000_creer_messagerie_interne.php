<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie interne de l'équipe VIVI (administration) : messages d'un membre à un collègue.
 * Écrire demande la permission « messagerie.ecrire » ; lire ses messages reçus est ouvert à toute l'équipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages_internes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expediteur_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('destinataire_id')->constrained('users')->cascadeOnDelete();
            $table->text('texte');
            $table->timestamp('lu_le')->nullable();
            $table->timestamps();
            $table->index(['expediteur_id', 'destinataire_id', 'id']);
            $table->index(['destinataire_id', 'lu_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_internes');
    }
};
