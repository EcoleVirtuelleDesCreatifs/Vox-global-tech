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

    /** Le texte parle-t-il du continent, d'un pays ou d'une grande ville d'Afrique ? */
    public static function mentionsAfrica(?string $text): bool
    {
        $t = strtolower(\Illuminate\Support\Str::ascii((string) $text));

        return (bool) preg_match('/\b(afri[ckq]\w*|panafri\w*|maghreb|sahel|cedeao|ecowas|uemoa|cemac|alger\w*|angol\w*|benin\w*|botswana|burkin\w*|burundi\w*|camero\w*|cap[- ]vert|centrafri\w*|comor\w*|congo\w*|cote d.ivoire|ivoir\w*|ivory coast|djibouti\w*|egypt\w*|erythre\w*|eritrea\w*|eswatini|ethiop\w*|gabon\w*|gambi\w*|ghan\w*|guine\w*|kenya\w*|kenyan\w*|lesotho|liberi\w*|liby\w*|libya\w*|madagascar|malgache\w*|malawi\w*|mali|malien\w*|maroc\w*|morocc\w*|maurice|mauriti\w*|mauritan\w*|mozambi\w*|namibi\w*|niger|nigerien\w*|nigeria\w*|ougand\w*|ugand\w*|rwand\w*|senegal\w*|seychell\w*|sierra leone\w*|somali\w*|soudan\w*|sudan\w*|tanzani\w*|tchad\w*|chadian|togo\w*|tunisi\w*|zambi\w*|zimbabw\w*|abidjan|dakar|lagos|nairobi|kigali|accra|bamako|ouagadougou|lome|cotonou|douala|yaounde|libreville|kinshasa|casablanca|rabat|tunis|cairo|johannesburg|cape town|abuja|kampala|addis\w*)\b/', $t);
    }
}
