<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Documentation technique lue dans l'administration : API de l'application mobile (docs/API-mobile.md) et
 * fonctionnement de la plateforme (README.md). Toujours à jour : les fichiers du projet sont lus à chaque visite.
 * Chaque document est découpé en chapitres (titres « ## ») : sommaire à gauche, un chapitre à la fois, sans longue page.
 * Réservée aux comptes qui ont la permission « documentation.voir » (administrateur, technicien).
 */
class Documentation extends Page
{
    /** Onglet => [titre, fichier relatif à la racine du projet]. */
    public const DOCUMENTS = [
        'api' => ['API de l’application', 'docs/API-mobile.md'],
        'plateforme' => ['Plateforme', 'README.md'],
    ];

    protected static ?string $title = 'Documentation technique';

    protected static ?string $navigationLabel = 'Documentation technique';

    protected static ?string $slug = 'documentation';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.documentation';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('documentation.voir');
    }

    public function getSubheading(): ?string
    {
        return 'À transmettre au développeur de l’application Android. Le contenu suit les fichiers du projet.';
    }

    protected function getViewData(): array
    {
        $onglet = isset(self::DOCUMENTS[request()->query('doc')]) ? request()->query('doc') : 'api';
        [$titre, $fichier] = self::DOCUMENTS[$onglet];
        $chemin = base_path($fichier);
        $chapitres = self::chapitres(is_file($chemin) ? (string) file_get_contents($chemin) : "# Document introuvable\n");

        $index = max(0, (int) array_search((string) request()->query('chapitre'), array_column($chapitres, 'cle'), true));
        $chapitre = $chapitres[$index];

        // Ancres sur les sous-titres (###) pour le sommaire du chapitre ouvert
        $sousTitres = [];
        $html = preg_replace_callback('#<h3>(.*?)</h3>#s', function ($m) use (&$sousTitres) {
            $ancre = Str::slug(strip_tags($m[1])) ?: 'partie';
            while (isset($sousTitres[$ancre])) {
                $ancre .= '-2';
            }
            $sousTitres[$ancre] = html_entity_decode(strip_tags($m[1]));

            return '<h3 id="'.$ancre.'">'.$m[1].'</h3>';
        }, Str::markdown($chapitre['markdown'], ['html_input' => 'escape', 'allow_unsafe_links' => false]));

        return [
            'onglet' => $onglet,
            'documents' => self::DOCUMENTS,
            'titre' => $titre,
            'misAJour' => is_file($chemin) ? \Carbon\Carbon::createFromTimestamp(filemtime($chemin))->timezone(config('app.timezone')) : null,
            'chapitres' => $chapitres,
            'index' => $index,
            'chapitre' => $chapitre,
            'precedent' => $chapitres[$index - 1] ?? null,
            'suivant' => $chapitres[$index + 1] ?? null,
            // HTML du fichier écrit par l'équipe : les balises HTML brutes sont neutralisées (html_input escape)
            'html' => self::liensEntreDocuments($html),
            'sousTitres' => $sousTitres,
        ];
    }

    /**
     * Les liens Markdown vers un autre document du projet (README.md, docs/API-mobile.md) ouvrent son onglet ici,
     * au lieu d'une adresse inexistante de l'administration (/admin/docs/API-mobile.md).
     */
    public static function liensEntreDocuments(string $html): string
    {
        foreach (self::DOCUMENTS as $cle => [, $fichier]) {
            $html = preg_replace('#href="(?:\./|\.\./)*'.preg_quote($fichier, '#').'(?:\#[^"]*)?"#', 'href="'.e(static::getUrl(['doc' => $cle])).'"', $html);
        }

        return $html;
    }

    /** Lien vers un chapitre du document ouvert. */
    public static function lienChapitre(string $doc, string $chapitre): string
    {
        return static::getUrl(['doc' => $doc, 'chapitre' => $chapitre]);
    }

    /**
     * Découpe le Markdown en chapitres sur les titres « ## » (hors blocs de code).
     * Le texte avant le premier « ## » devient « Présentation » (titre « # » du document retiré).
     *
     * @return list<array{cle: string, titre: string, markdown: string, sous_titres: list<string>, recherche: string}>
     */
    public static function chapitres(string $markdown): array
    {
        $chapitres = [];
        $titre = 'Présentation';
        $lignes = [];
        $dansCode = false;

        $fermer = function () use (&$chapitres, &$titre, &$lignes) {
            $texte = trim(implode("\n", $lignes));
            if ($texte === '' && $titre === 'Présentation') {
                return;
            }
            // Pour le sommaire et l'adresse : sans la précision entre parenthèses ni la numérotation « 1. »
            $court = trim(preg_replace(['/\s*\(.*\)\s*$/u', '/^\d+\.\s*/'], '', $titre)) ?: $titre;
            $cle = Str::slug($court) ?: 'chapitre';
            while (in_array($cle, array_column($chapitres, 'cle'), true)) {
                $cle .= '-2';
            }
            preg_match_all('/^###\s+(.+)$/m', $texte, $sous);
            $chapitres[] = [
                'cle' => $cle,
                'titre' => $titre,
                'court' => $court,
                // La numérotation « 2. » du fichier ferait doublon avec « Chapitre 3 sur 9 »
                'markdown' => '## '.(preg_replace('/^\d+\.\s*/', '', $titre) ?: $titre)."\n\n".$texte,
                'sous_titres' => array_map(fn ($t) => trim(str_replace('`', '', $t)), $sous[1]),
                // Texte brut pour la recherche du sommaire
                'recherche' => Str::lower(Str::limit(preg_replace('/[`*#|>_\[\]()-]+/', ' ', $titre.' '.$texte), 6000, '')),
            ];
        };

        foreach (preg_split('/\R/', $markdown) as $ligne) {
            if (str_starts_with(ltrim($ligne), '```')) {
                $dansCode = ! $dansCode;
            }
            if (! $dansCode && preg_match('/^##\s+(.+)$/', $ligne, $m)) {
                $fermer();
                $titre = trim(str_replace('`', '', $m[1]));
                $lignes = [];

                continue;
            }
            if (! $dansCode && $titre === 'Présentation' && preg_match('/^#\s+/', $ligne)) {
                continue;   // le titre du document est déjà dans l'onglet
            }
            $lignes[] = $ligne;
        }
        $fermer();

        return $chapitres ?: [['cle' => 'presentation', 'titre' => 'Présentation', 'court' => 'Présentation', 'markdown' => '', 'sous_titres' => [], 'recherche' => '']];
    }
}
