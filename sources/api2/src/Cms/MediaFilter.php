<?php

namespace App\Cms;

/** Critères de la liste des médias (PAGE_CMS.md § 4, ADM-CMS-28) : type, album, mot clé exact, recherche libre. */
final class MediaFilter
{
    public const IMAGE = 'image';
    public const DOCUMENT = 'document';
    private const MAX_WORDS = 8;

    public function __construct(
        public readonly ?string $type = null,
        public readonly ?int $albumId = null,
        public readonly ?string $keyword = null,
        public readonly string $query = '',
    ) {
    }

    /** @return list<string> mots de la recherche (les premiers seulement, au-delà la requête n'apporte plus rien) */
    public function words(): array
    {
        $words = preg_split('/\s+/u', trim($this->query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, self::MAX_WORDS);
    }
}
