<?php

declare(strict_types=1);

namespace App\Helpers;

/** Splits text into search words. Used to index products and to read a search, so the two always match. */
final class SearchTerms
{
    /** product_terms.term's length */
    private const int MAX_LENGTH = 40;

    /** @return list<string> unique lower-case words of letters and digits (so never a LIKE wildcard) */
    public static function from(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_map(
            static fn(string $word): string => mb_substr($word, 0, self::MAX_LENGTH),
            $words === false ? [] : $words,
        )));
    }
}
