<?php

namespace App\Cms;

/**
 * Mots clés des médias (PAGE_CMS.md § 4, ADM-CMS-27) : étiquettes libres qui servent à retrouver un média, jamais
 * publiées. Ramenés en minuscules, espaces réduits, sans doublon ni vide.
 */
final class MediaKeywords
{
    public const MAX_LENGTH = 50;
    public const MAX_COUNT = 20;
    /** Liste de départ proposée à la saisie, même si aucun média ne les porte encore. */
    public const SUGGESTED = [
        'international', 'national', 'régional', 'jeunes', 'féminines', 'arbitres', 'coachs', 'bénévoles', 'gardiens',
        'situation de jeu', 'table de marque', 'supporters',
    ];

    /**
     * @param mixed $raw liste, ou chaîne séparée par des virgules (formulaire multipart)
     *
     * @return list<string> mots clés nettoyés, dans l'ordre alphabétique
     */
    public static function normalize(mixed $raw, string $field, ValidationErrors $errors): array
    {
        $values = match (true) {
            is_array($raw) => $raw,
            is_string($raw) => explode(',', $raw),
            default => [],
        };
        $keywords = [];
        foreach ($values as $value) {
            $keyword = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : '')));
            if ($keyword === '') {
                continue;
            }
            if (mb_strlen($keyword) > self::MAX_LENGTH) {
                $errors->add($field, 'too_long');
            }
            $keywords[$keyword] = true;
        }
        if (count($keywords) > self::MAX_COUNT) {
            $errors->add($field, 'too_many');
        }
        $sorted = array_map('strval', array_keys($keywords));
        (new \Collator('fr_FR'))->sort($sorted);

        return $sorted;
    }
}
