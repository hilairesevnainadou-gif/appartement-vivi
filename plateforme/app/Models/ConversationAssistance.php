<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Conversation d'un client ou d'un propriétaire avec l'assistance VIVI (assistant automatique puis équipe). */
class ConversationAssistance extends Model
{
    protected $table = 'conversations_assistance';

    public const ASSISTANT = 'assistant';

    public const EQUIPE = 'equipe';

    public const RESOLUE = 'resolue';

    public const STATUTS = [
        self::ASSISTANT => 'Assistant automatique',
        self::EQUIPE => 'Attend l’équipe',
        self::RESOLUE => 'Résolue',
    ];

    protected $fillable = ['user_id', 'statut', 'profil', 'agent_id', 'dernier_message_le', 'equipe_demandee_le', 'lu_utilisateur_le', 'lu_equipe_le'];

    protected function casts(): array
    {
        return [
            'dernier_message_le' => 'datetime',
            'equipe_demandee_le' => 'datetime',
            'lu_utilisateur_le' => 'datetime',
            'lu_equipe_le' => 'datetime',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageAssistance::class, 'conversation_id')->orderBy('id');
    }

    public function dernierMessage(): HasOne
    {
        return $this->hasOne(MessageAssistance::class, 'conversation_id')->latestOfMany();
    }

    public function scopeAttendEquipe(Builder $q): Builder
    {
        return $q->where('statut', self::EQUIPE);
    }

    public function avecEquipe(): bool
    {
        return $this->statut === self::EQUIPE;
    }

    /** Messages de l'assistant ou de l'équipe pas encore lus par l'utilisateur. */
    public function nonLusUtilisateur(): int
    {
        return $this->messages()->where('auteur', '!=', MessageAssistance::UTILISATEUR)
            ->when($this->lu_utilisateur_le, fn ($q) => $q->where('created_at', '>', $this->lu_utilisateur_le))->count();
    }
}
