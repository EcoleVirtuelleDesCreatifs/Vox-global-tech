<?php

namespace App\Support;

/** Repère un texte écrit en anglais, à partir des petits mots les plus courants. */
class Language
{
    private const EN = ['the', 'of', 'and', 'to', 'in', 'for', 'is', 'with', 'that', 'its', 'it', 'by', 'from', 'are', 'was', 'will', 'has', 'have', 'this', 'at', 'how', 'why', 'what', 'their', 'they', 'says', 'said', 'must', 'can', 'into', 'over', 'after', 'up', 'selected', 'launches', 'raises', 'acquires', 'buys', 'makes'];
    private const FR = ['le', 'la', 'les', 'de', 'des', 'du', 'et', 'un', 'une', 'en', 'est', 'dans', 'pour', 'que', 'qui', 'par', 'sur', 'au', 'aux', 'avec', 'ce', 'cette', 'sont', 'son', 'sa', 'ses', 'ne', 'pas', 'plus', 'se', 'il', 'elle', 'ils', 'leur', 'ont', 'l', 'd', 'qu', 'n', 's', 'vers', 'selon', 'lance'];

    public static function isEnglish(?string $text): bool
    {
        $text = preg_replace(['/\]\([^)]*\)/', '/«[^»]*»/u'], [']', ' '], (string) $text);
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        $en = count(array_filter($words, fn ($w) => in_array($w, self::EN, true)));
        $fr = count(array_filter($words, fn ($w) => in_array($w, self::FR, true) || preg_match('/[éèêàùçœ]/u', $w)));

        return $en > $fr;
    }
}
