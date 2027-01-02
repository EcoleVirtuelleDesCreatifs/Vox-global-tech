<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Facades\Storage;

/**
 * Visuels prêts à publier sur les réseaux sociaux, un gabarit par rubrique :
 * même charte VOX (fond nuit, logo, point rouge), une couleur repère par rubrique.
 */
class SocialCard
{
    /** Formats proposés : nom affiché, largeur, hauteur. */
    public const FORMATS = [
        'carre' => ['Carré · Instagram, Facebook', 1080, 1080],
        'portrait' => ['Portrait · Instagram, Facebook', 1080, 1350],
        'paysage' => ['Paysage · LinkedIn, Facebook, X', 1200, 630],
        'story' => ['Story · Instagram, Facebook, WhatsApp', 1080, 1920],
    ];

    /** Couleur repère de chaque rubrique (adresse de la rubrique => couleur). */
    public const COLORS = [
        'actualites' => '#D3141B',
        'decryptages' => '#F5B700',
        'innovations' => '#2E6BFF',
        'startups' => '#12A46F',
        'talents' => '#8B5CF6',
        'campus' => '#00A6C0',
    ];

    protected const NIGHT = [17, 18, 20];
    protected const PAPER = [246, 245, 242];
    protected const MUTED = [163, 163, 169];
    protected const RED = [211, 20, 27];

    public static function color(?string $slug): string
    {
        return self::COLORS[$slug] ?? '#D3141B';
    }

    /** Fichier JPG du visuel d'un article, refait quand le titre, la photo ou la rubrique changent. */
    public function forArticle(Article $a, string $format): string
    {
        abort_unless(isset(self::FORMATS[$format]), 404);
        $a->loadMissing(['cover', 'rubrique']);
        $v = substr(md5('s1|'.$a->title.'|'.$a->cover?->path.'|'.$a->rubrique?->slug.'|'.$a->label().'|'.$a->published_at), 0, 8);
        $disk = Storage::disk('public');
        $path = "social/{$a->id}-{$format}-{$v}.jpg";
        if (! $disk->exists($path)) {
            foreach (glob($disk->path("social/{$a->id}-{$format}-*.jpg")) ?: [] as $old) {
                @unlink($old);
            }
            $disk->put($path, $this->render($format, $a->rubrique?->slug, $a->rubrique?->name ?? 'VOX TECH GLOBAL', $a->title, $this->kicker($a), $this->photo($a)));
        }

        return $disk->path($path);
    }

    protected function kicker(Article $a): string
    {
        $date = $a->published_at?->locale('fr')->translatedFormat('j F Y');

        return mb_strtoupper(implode('  ·  ', array_filter([$a->label(), $date])));
    }

    protected function photo(Article $a): ?\GdImage
    {
        $disk = Storage::disk('public');
        $variants = $a->cover?->variants ?? [];
        foreach (array_filter([$a->cover?->path, $variants[960] ?? null]) as $file) {
            if ($disk->exists($file) && MediaUploader::fitsInMemory($disk->path($file)) && ($im = @imagecreatefromstring($disk->get($file)))) {
                return $im;
            }
        }

        return null;
    }

    /** Dessine un visuel. Sans photo, la carte typographique de la rubrique prend le relais. */
    public function render(string $format, ?string $slug, string $rubrique, string $title, string $kicker, ?\GdImage $photo = null): string
    {
        [, $W, $H] = self::FORMATS[$format];
        $u = $W / 1080; // unité : tout est dessiné pour 1080 px de large puis mis à l'échelle
        $accent = $this->rgb(self::color($slug));
        $im = imagecreatetruecolor($W, $H);
        imagealphablending($im, true);
        imagefill($im, 0, 0, $this->col($im, self::NIGHT));
        $landscape = $W > $H;
        $story = $format === 'story';
        $safeTop = $story ? 260 : 0; // zones couvertes par l'interface des stories

        if ($photo) {
            // Photo en haut (à droite en paysage), panneau nuit pour le texte, filet couleur à la jonction.
            if ($landscape) {
                $px = (int) round($W * .52);
                $this->cover($im, $photo, $px, 0, $W - $px, $H);
                imagefilledrectangle($im, $px - (int) (8 * $u), 0, $px - 1, $H, $this->col($im, $accent));
                $box = [(int) (64 * $u), (int) (64 * $u), $px - (int) (72 * $u), $H - (int) (56 * $u)];
                $this->pill($im, $rubrique, $box[0], $box[1], 30 * $u, $accent);
                $textTop = $box[1] + (int) (100 * $u);
            } else {
                $ph = (int) round($H * ($story ? .44 : ($format === 'portrait' ? .54 : .52)));
                $this->cover($im, $photo, 0, 0, $W, $ph);
                $this->shade($im, 0, $ph - (int) (220 * $u), $W, (int) (220 * $u));
                imagefilledrectangle($im, 0, $ph, $W, $ph + (int) (10 * $u), $this->col($im, $accent));
                $box = [(int) (72 * $u), $ph, $W - (int) (72 * $u), $H - (int) (($story ? 330 : 64) * $u)];
                $this->pill($im, $rubrique, $box[0], max($safeTop, (int) (64 * $u)), ($story ? 40 : 32) * $u, $accent);
                $textTop = $ph + (int) (78 * $u);
            }
            imagedestroy($photo);
        } else {
            // Carte typographique : grand anneau aux couleurs de la rubrique et point rouge, comme le « O » du logo.
            // Anneau dans le coin haut droit, au-dessus du titre pour ne jamais le traverser.
            $r = (int) (($landscape ? 200 : 300) * $u);
            $cx = $W - (int) (($landscape ? 110 : 60) * $u);
            $cy = $story ? $safeTop + (int) (40 * $u) : -(int) (($landscape ? 30 : 40) * $u);
            $this->ring($im, $cx, $cy, $r, (int) (26 * $u), $accent, 0);
            $a = deg2rad(125);
            $this->disc($im, (int) ($cx + $r * cos($a)), (int) ($cy + $r * sin($a)), (int) (40 * $u), self::RED);
            $box = [(int) (72 * $u), 0, $W - (int) (72 * $u), $H - (int) (($story ? 330 : 64) * $u)];
            $this->pill($im, $rubrique, $box[0], max($safeTop, (int) (72 * $u)), ($story ? 40 : 32) * $u, $accent);
            $textTop = $landscape ? (int) (200 * $u) : (int) ($H * ($story ? .36 : .34));
            $box[2] = $landscape ? $W - (int) (120 * $u) : $box[2];
        }

        // Surtitre (nature et date), titre, signature.
        $font = resource_path('fonts/Outfit-SemiBold.ttf');
        $fontR = resource_path('fonts/Outfit-Regular.ttf');
        $kSize = ($story ? 26 : 22) * $u;
        while ($kSize > 14 * $u && ($kb = imagettfbbox($kSize, 0, $font, $kicker))[2] - $kb[0] > $box[2] - $box[0]) {
            $kSize -= 1; // surtitre trop long : réduit pour rester dans la colonne
        }
        imagettftext($im, $kSize, 0, $box[0], (int) ($textTop + $kSize), $this->col($im, $accent), $font, $kicker);
        $logoH = (int) (($landscape ? 40 : 46) * $u);
        $titleTop = (int) ($textTop + $kSize + 34 * $u);
        $titleBottom = $box[3] - $logoH - (int) (48 * $u);
        $maxLines = $landscape ? ($photo ? 5 : 4) : ($story ? 7 : 5);
        $start = ($landscape ? ($photo ? 44 : 60) : ($story ? 92 : 70)) * $u;
        [$size, $lines] = $this->fit($title, $font, $start, 30 * $u, $box[2] - $box[0], $titleBottom - $titleTop, $maxLines);
        $y = $titleTop;
        foreach ($lines as $line) {
            $y += (int) ($size * 1.0);
            imagettftext($im, $size, 0, $box[0], $y, $this->col($im, self::PAPER), $font, $line);
            $y += (int) ($size * .28);
        }

        $this->logo($im, $box[0], $box[3] - $logoH, $logoH);
        $site = $landscape && $photo ? '' : 'voxtechglobal.com'; // colonne trop étroite en paysage avec photo
        $sSize = 21 * $u;
        if ($site !== '') {
            $bb = imagettfbbox($sSize, 0, $fontR, $site);
            imagettftext($im, $sSize, 0, $box[2] - ($bb[2] - $bb[0]), $box[3] - (int) (($logoH - $sSize) / 2), $this->col($im, self::MUTED), $fontR, $site);
        }

        ob_start();
        imagejpeg($im, null, 88);
        imagedestroy($im);

        return ob_get_clean();
    }

    /** Plus grande taille de titre qui tient dans la zone ; à défaut, coupe avec des points de suspension. */
    protected function fit(string $text, string $font, float $size, float $min, int $width, int $height, int $maxLines): array
    {
        for (; $size >= $min; $size -= 2) {
            $lines = $this->wrap($text, $font, $size, $width);
            if (count($lines) <= $maxLines && count($lines) * $size * 1.28 <= $height) {
                return [$size, $lines];
            }
        }
        $size = $min;
        $max = max(1, min($maxLines, (int) floor($height / ($size * 1.28))));
        $lines = $this->wrap($text, $font, $size, $width);
        if (count($lines) > $max) {
            $lines = array_slice($lines, 0, $max);
            $lines[$max - 1] = rtrim($lines[$max - 1], ' ,.;:–-').'…';
        }

        return [$size, $lines];
    }

    protected function wrap(string $text, string $font, float $size, int $max): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $w) {
            $try = trim($line.' '.$w);
            $box = imagettfbbox($size, 0, $font, $try);
            if ($box[2] - $box[0] > $max && $line !== '') {
                $lines[] = $line;
                $line = $w;
            } else {
                $line = $try;
            }
        }

        return $line === '' ? $lines : [...$lines, $line];
    }

    /** Étiquette de rubrique : pastille arrondie de la couleur repère. */
    protected function pill(\GdImage $im, string $label, int $x, int $y, float $size, array $bg): void
    {
        $font = resource_path('fonts/Outfit-SemiBold.ttf');
        $text = mb_strtoupper($label);
        $s = $size * .62;
        $bb = imagettfbbox($s, 0, $font, $text);
        $h = (int) round($size * 1.7);
        $padX = (int) round($size * .9);
        $w = ($bb[2] - $bb[0]) + 2 * $padX;
        $k = 3; // dessin 3× plus grand puis réduit, pour des bords lisses
        $tmp = $this->layer($w * $k, $h * $k);
        $c = imagecolorallocate($tmp, ...$bg);
        $r = $h * $k / 2;
        imagefilledellipse($tmp, (int) $r, (int) $r, (int) (2 * $r), (int) (2 * $r), $c);
        imagefilledellipse($tmp, (int) ($w * $k - $r), (int) $r, (int) (2 * $r), (int) (2 * $r), $c);
        imagefilledrectangle($tmp, (int) $r, 0, (int) ($w * $k - $r), $h * $k, $c);
        imagecopyresampled($im, $tmp, $x, $y, 0, 0, $w, $h, $w * $k, $h * $k);
        imagedestroy($tmp);
        $ink = $this->luma($bg) > 150 ? self::NIGHT : [255, 255, 255];
        imagettftext($im, $s, 0, $x + $padX - $bb[0], (int) ($y + ($h + $s) / 2 - 1), $this->col($im, $ink), $font, $text);
    }

    protected function ring(\GdImage $im, int $cx, int $cy, int $r, int $t, array $rgb, int $alpha): void
    {
        $k = 3;
        $d = 2 * ($r + $t);
        $tmp = $this->layer($d * $k, $d * $k);
        $c = imagecolorallocatealpha($tmp, ...[...$rgb, $alpha]);
        $clear = imagecolorallocatealpha($tmp, 0, 0, 0, 127);
        imagefilledellipse($tmp, (int) ($d * $k / 2), (int) ($d * $k / 2), ($r + $t / 2) * 2 * $k, ($r + $t / 2) * 2 * $k, $c);
        imagealphablending($tmp, false);
        imagefilledellipse($tmp, (int) ($d * $k / 2), (int) ($d * $k / 2), ($r - $t / 2) * 2 * $k, ($r - $t / 2) * 2 * $k, $clear);
        imagecopyresampled($im, $tmp, $cx - $d / 2, $cy - $d / 2, 0, 0, $d, $d, $d * $k, $d * $k);
        imagedestroy($tmp);
    }

    protected function disc(\GdImage $im, int $cx, int $cy, int $r, array $rgb): void
    {
        $k = 3;
        $tmp = $this->layer(2 * $r * $k, 2 * $r * $k);
        imagefilledellipse($tmp, $r * $k, $r * $k, 2 * $r * $k, 2 * $r * $k, imagecolorallocate($tmp, ...$rgb));
        imagecopyresampled($im, $tmp, $cx - $r, $cy - $r, 0, 0, 2 * $r, 2 * $r, 2 * $r * $k, 2 * $r * $k);
        imagedestroy($tmp);
    }

    protected function logo(\GdImage $im, int $x, int $y, int $h): void
    {
        $file = resource_path('images/logo-blanc.png');
        if (is_file($file) && ($logo = @imagecreatefrompng($file))) {
            $w = (int) round(imagesx($logo) * $h / imagesy($logo));
            imagecopyresampled($im, $logo, $x, $y, 0, 0, $w, $h, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        }
    }

    /** Photo recadrée pour remplir la zone, un peu vers le haut pour garder les visages. */
    protected function cover(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h): void
    {
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $scale = max($w / $sw, $h / $sh);
        [$cw, $ch] = [(int) min($sw, round($w / $scale)), (int) min($sh, round($h / $scale))];
        imagecopyresampled($im, $src, $x, $y, intdiv($sw - $cw, 2), (int) (($sh - $ch) * .3), $w, $h, $cw, $ch);
    }

    /** Dégradé vers le fond nuit au bas de la photo. */
    protected function shade(\GdImage $im, int $x, int $y, int $w, int $h): void
    {
        for ($i = 0; $i < $h; $i++) {
            $alpha = (int) round(127 - 70 * ($i / $h) ** 2);
            imageline($im, $x, $y + $i, $x + $w, $y + $i, imagecolorallocatealpha($im, ...[...self::NIGHT, $alpha]));
        }
    }

    protected function layer(int $w, int $h): \GdImage
    {
        $tmp = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        imagealphablending($tmp, true);

        return $tmp;
    }

    protected function col(\GdImage $im, array $rgb): int
    {
        return imagecolorallocate($im, ...$rgb);
    }

    protected function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    protected function luma(array $c): float
    {
        return .299 * $c[0] + .587 * $c[1] + .114 * $c[2];
    }
}
