<?php

namespace App\Support;

use App\Models\Article;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Pages « La tech par pays » : une page par pays d'Afrique réellement couvert par le média. */
class Countries
{
    /** Au-dessous, la page reste lisible mais n'est pas proposée à Google : trop peu de contenu. */
    public const MIN = 3;

    /** adresse => [nom, « au Sénégal »] */
    private const LIST = [
        'afrique-du-sud' => ['Afrique du Sud', 'en Afrique du Sud'], 'algerie' => ['Algérie', 'en Algérie'], 'angola' => ['Angola', 'en Angola'],
        'benin' => ['Bénin', 'au Bénin'], 'botswana' => ['Botswana', 'au Botswana'], 'burkina-faso' => ['Burkina Faso', 'au Burkina Faso'], 'burundi' => ['Burundi', 'au Burundi'],
        'cameroun' => ['Cameroun', 'au Cameroun'], 'cap-vert' => ['Cap-Vert', 'au Cap-Vert'], 'centrafrique' => ['Centrafrique', 'en Centrafrique'], 'comores' => ['Comores', 'aux Comores'],
        'congo' => ['Congo', 'au Congo'], 'cote-d-ivoire' => ['Côte d’Ivoire', 'en Côte d’Ivoire'], 'djibouti' => ['Djibouti', 'à Djibouti'], 'egypte' => ['Égypte', 'en Égypte'],
        'erythree' => ['Érythrée', 'en Érythrée'], 'eswatini' => ['Eswatini', 'en Eswatini'], 'ethiopie' => ['Éthiopie', 'en Éthiopie'], 'gabon' => ['Gabon', 'au Gabon'], 'gambie' => ['Gambie', 'en Gambie'],
        'ghana' => ['Ghana', 'au Ghana'], 'guinee' => ['Guinée', 'en Guinée'], 'guinee-bissau' => ['Guinée-Bissau', 'en Guinée-Bissau'], 'guinee-equatoriale' => ['Guinée équatoriale', 'en Guinée équatoriale'],
        'kenya' => ['Kenya', 'au Kenya'], 'lesotho' => ['Lesotho', 'au Lesotho'], 'liberia' => ['Libéria', 'au Libéria'], 'libye' => ['Libye', 'en Libye'], 'madagascar' => ['Madagascar', 'à Madagascar'],
        'malawi' => ['Malawi', 'au Malawi'], 'mali' => ['Mali', 'au Mali'], 'maroc' => ['Maroc', 'au Maroc'], 'maurice' => ['Maurice', 'à Maurice'], 'mauritanie' => ['Mauritanie', 'en Mauritanie'],
        'mozambique' => ['Mozambique', 'au Mozambique'], 'namibie' => ['Namibie', 'en Namibie'], 'niger' => ['Niger', 'au Niger'], 'nigeria' => ['Nigéria', 'au Nigéria'], 'ouganda' => ['Ouganda', 'en Ouganda'],
        'rd-congo' => ['RD Congo', 'en RD Congo'], 'rwanda' => ['Rwanda', 'au Rwanda'], 'sao-tome-et-principe' => ['Sao Tomé-et-Principe', 'à Sao Tomé-et-Principe'], 'senegal' => ['Sénégal', 'au Sénégal'],
        'seychelles' => ['Seychelles', 'aux Seychelles'], 'sierra-leone' => ['Sierra Leone', 'en Sierra Leone'], 'somalie' => ['Somalie', 'en Somalie'], 'soudan' => ['Soudan', 'au Soudan'], 'soudan-du-sud' => ['Soudan du Sud', 'au Soudan du Sud'],
        'tanzanie' => ['Tanzanie', 'en Tanzanie'], 'tchad' => ['Tchad', 'au Tchad'], 'togo' => ['Togo', 'au Togo'], 'tunisie' => ['Tunisie', 'en Tunisie'], 'zambie' => ['Zambie', 'en Zambie'], 'zimbabwe' => ['Zimbabwe', 'au Zimbabwe'],
    ];

    private const ALIASES = ['cote-divoire' => 'cote-d-ivoire', 'cote-ivoire' => 'cote-d-ivoire', 'rdc' => 'rd-congo', 'republique-democratique-du-congo' => 'rd-congo', 'congo-kinshasa' => 'rd-congo', 'rd-du-congo' => 'rd-congo',
        'republique-du-congo' => 'congo', 'congo-brazzaville' => 'congo', 'ile-maurice' => 'maurice', 'republique-centrafricaine' => 'centrafrique'];

    public static function name(string $slug): ?string { return self::LIST[$slug][0] ?? null; }

    /** « au Sénégal », « en Côte d'Ivoire »… */
    public static function in(string $slug): string { return self::LIST[$slug][1]; }

    public static function url(string $slug): string { return route('pays', $slug); }

    /** Un champ « pays » peut en citer plusieurs. @return string[] adresses */
    public static function slugs(?string $raw): array
    {
        $out = [];
        foreach (preg_split('~\s*[,;/]\s*~u', (string) $raw) as $part) {
            foreach (array_unique([$part, ...preg_split('/\s+et\s+/u', $part)]) as $p) { // « Sao Tomé et Principe » avant « Mali et Togo »
                $s = Str::slug($p);
                $s = self::ALIASES[$s] ?? $s;
                if (isset(self::LIST[$s])) {
                    $out[] = $s;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Pays couverts, du plus au moins traité. @return array<string,array{n:int,raw:string[],last:?string}> articles proposés à Google, écritures du nom, dernière mise à jour */
    public static function covered(): array
    {
        return Cache::remember('vox.countries', 600, function () {
            $out = [];
            foreach (Article::published()->whereNotNull('country')->selectRaw('country, SUM(CASE WHEN noindex = 0 THEN 1 ELSE 0 END) as n, MAX(updated_at) as m')->groupBy('country')->get() as $r) {
                foreach (self::slugs($r->country) as $s) {
                    $out[$s] = ['n' => ($out[$s]['n'] ?? 0) + (int) $r->n, 'raw' => [...($out[$s]['raw'] ?? []), $r->country], 'last' => max($out[$s]['last'] ?? '', (string) $r->m)];
                }
            }
            uasort($out, fn ($a, $b) => $b['n'] <=> $a['n']);

            return $out;
        });
    }

    /** Pays assez couverts pour une page proposée à Google. */
    public static function indexable(): array
    {
        return array_filter(self::covered(), fn ($c) => $c['n'] >= self::MIN);
    }

    public static function articles(string $slug): Builder
    {
        return Article::published()->whereIn('country', self::covered()[$slug]['raw'] ?? []);
    }
}
