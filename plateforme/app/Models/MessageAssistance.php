<?php

namespace App\Models;

use App\Support\PieceJointe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Message d'une conversation d'assistance : écrit par l'utilisateur, l'assistant automatique ou un conseiller VIVI. */
class MessageAssistance extends Model
{
    protected $table = 'messages_assistance';

    public const UTILISATEUR = 'utilisateur';

    public const ASSISTANT = 'assistant';

    public const EQUIPE = 'equipe';

    protected $fillable = ['conversation_id', 'auteur', 'auteur_id', 'texte', 'suggestions', 'fichier_chemin', 'fichier_nom', 'fichier_type', 'fichier_taille'];

    protected function casts(): array
    {
        return ['suggestions' => 'array'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $m) => PieceJointe::supprimer($m->fichier_chemin));
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ConversationAssistance::class, 'conversation_id');
    }

    public function auteurCompte(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** Forme commune au site et à l'application. */
    public function enTableau(): array
    {
        return [
            'id' => $this->id,
            'auteur' => $this->auteur,
            'nom' => match ($this->auteur) {
                self::ASSISTANT => 'Assistant VIVI',
                self::EQUIPE => ($prenom = trim((string) strtok((string) $this->auteurCompte?->name, ' '))) !== '' ? $prenom.' · Équipe VIVI' : 'Équipe VIVI',
                default => 'Vous',
            },
            'texte' => $this->texte,
            'suggestions' => $this->suggestions ?? [],
            'fichier' => PieceJointe::enTableau('assistance', $this),
            'date' => $this->created_at?->toIso8601String(),
            'heure' => $this->created_at?->format('H:i'),
        ];
    }
}
