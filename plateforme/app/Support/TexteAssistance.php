<?php

namespace App\Support;

/**
 * Texte d'un message d'assistance en HTML sûr : tout est échappé, seules les adresses web deviennent des liens.
 * Une page du site s'affiche « voir la page » (au lieu de l'adresse complète), une autre adresse par son nom de domaine.
 */
class TexteAssistance
{
    public static function html(?string $texte): string
    {
        $sur = e((string) $texte);

        return (string) preg_replace_callback('~https?://[^\s<]+~u', function (array $m) {
            $url = rtrim($m[0], '.,;:!?)');
            $reste = substr($m[0], strlen($url));

            return '<a href="'.$url.'" target="_blank" rel="noopener">'.self::libelle(html_entity_decode($url)).'</a>'.$reste;
        }, $sur);
    }

    public static function libelle(string $url): string
    {
        $hote = (string) parse_url($url, PHP_URL_HOST);

        return $hote === parse_url((string) config('app.url'), PHP_URL_HOST) || $hote === request()->getHost()
            ? 'voir la page'
            : e(preg_replace('/^www\./', '', $hote));
    }
}
