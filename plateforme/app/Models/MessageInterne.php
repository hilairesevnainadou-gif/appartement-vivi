<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Support\PieceJointe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Message de la messagerie interne de l'équipe (d'un membre à un collègue). */
class MessageInterne extends Model
{
    protected $table = 'messages_internes';

    protected $fillable = ['expediteur_id', 'destinataire_id', 'texte', 'lu_le', 'fichier_chemin', 'fichier_nom', 'fichier_type', 'fichier_taille'];

    protected function casts(): array
    {
        return ['lu_le' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $m) => PieceJointe::supprimer($m->fichier_chemin));
    }

    public function expediteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expediteur_id');
    }

    public function destinataire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinataire_id');
    }

    /** Messages échangés entre deux membres, dans les deux sens. */
    public function scopeEntre(Builder $q, int $a, int $b): Builder
    {
        return $q->where(fn (Builder $q) => $q->where('expediteur_id', $a)->where('destinataire_id', $b))
            ->orWhere(fn (Builder $q) => $q->where('expediteur_id', $b)->where('destinataire_id', $a));
    }
}
