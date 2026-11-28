<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fichiers joints aux messages (assistance et messagerie interne).
 *  - rangés sur le disque privé « local » (storage/app/private), jamais servis directement par le serveur web ;
 *  - ouverts par un lien signé et limité dans le temps (site, administration et application, sans jeton) ;
 *  - types acceptés : images, PDF, Word, Excel, texte (pas de SVG ni de HTML, qui pourraient exécuter du code).
 * Colonnes du message : fichier_chemin, fichier_nom, fichier_type, fichier_taille.
 */
class PieceJointe
{
    public const DISQUE = 'local';

    public const TAILLE_MAX_KO = 10240;   // 10 Mo

    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'];

    public const VALIDITE_LIEN_MINUTES = 240;

    /** Texte d'aide affiché sous les champs. */
    public const AIDE = 'Photo, PDF, Word, Excel ou texte, 10 Mo au plus.';

    /** Règles de validation Laravel du champ fichier. */
    public static function regles(): array
    {
        return ['nullable', 'file', 'max:'.self::TAILLE_MAX_KO, 'mimes:'.implode(',', self::EXTENSIONS)];
    }

    /** Attribut « accept » des champs de fichier. */
    public static function accept(): string
    {
        return 'image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt';
    }

    /** Range le fichier et renvoie les colonnes à enregistrer sur le message. */
    public static function ranger(UploadedFile $fichier, string $dossier): array
    {
        $nom = Str::limit(trim(basename(str_replace('\\', '/', $fichier->getClientOriginalName()))) ?: 'fichier', 150, '');

        return [
            'fichier_chemin' => $fichier->store($dossier.'/'.now()->format('Y-m'), self::DISQUE),
            'fichier_nom' => $nom,
            'fichier_type' => $fichier->getMimeType() ?: 'application/octet-stream',
            'fichier_taille' => $fichier->getSize(),
        ];
    }

    public static function supprimer(?string $chemin): void
    {
        if ($chemin) {
            Storage::disk(self::DISQUE)->delete($chemin);
        }
    }

    public static function estImage(?string $type): bool
    {
        return str_starts_with((string) $type, 'image/');
    }

    public static function taille(?int $octets): string
    {
        $o = (int) $octets;

        return match (true) {
            $o >= 1048576 => number_format($o / 1048576, 1, ',', ' ').' Mo',
            $o >= 1024 => number_format($o / 1024, 0, ',', ' ').' Ko',
            default => $o.' o',
        };
    }

    /** Lien signé vers le fichier d'un message (route « fichiers.message »). */
    public static function lien(string $espace, Model $message): string
    {
        return URL::temporarySignedRoute('fichiers.message', now()->addMinutes(self::VALIDITE_LIEN_MINUTES), ['espace' => $espace, 'message' => $message->getKey()]);
    }

    /** Forme commune (JSON du site et de l'application), ou null sans fichier. */
    public static function enTableau(string $espace, Model $message): ?array
    {
        if (! $message->fichier_chemin) {
            return null;
        }

        return [
            'nom' => $message->fichier_nom,
            'type' => $message->fichier_type,
            'taille' => (int) $message->fichier_taille,
            'taille_libelle' => self::taille($message->fichier_taille),
            'image' => self::estImage($message->fichier_type),
            'url' => self::lien($espace, $message),
        ];
    }

    /** Réponse HTTP : images affichées dans la page, autres fichiers téléchargés. */
    public static function servir(Model $message): Response
    {
        abort_unless($message->fichier_chemin && Storage::disk(self::DISQUE)->exists($message->fichier_chemin), 404);
        $entetes = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600', 'Content-Type' => $message->fichier_type];

        return Storage::disk(self::DISQUE)->response($message->fichier_chemin, $message->fichier_nom, $entetes,
            self::estImage($message->fichier_type) ? 'inline' : 'attachment');
    }
}
