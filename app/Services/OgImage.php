<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Facades\Storage;

/** Images de partage social (1200×630) d'un article : photo de couverture en JPG, ou carte aux couleurs de la charte. */
class OgImage
{
    protected const W = 1200;
    protected const H = 630;

    /** WhatsApp ignore les images lourdes et LinkedIn lit mal le WebP : JPG de moins de 290 Ko. */
    public const MAX_BYTES = 290 * 1024;

    /** Adresse de l'image de partage. Elle change avec la couverture ou le titre, pour que les réseaux la relisent. */
    public static function shareUrl(Article $a): string
    {
        return route('og.share', ['article' => $a, 'v' => self::version($a)]);
    }

    protected static function version(Article $a): string
    {
        return substr(md5('v2|'.$a->cover?->path.'|'.$a->title.'|'.$a->rubrique?->name), 0, 8);
    }

    public function forShare(Article $a): string
    {
        $disk = Storage::disk('public');
        $path = 'og/partage-'.$a->id.'-'.self::version($a).'.jpg';
        if (! $disk->exists($path)) {
            $jpg = $this->fromCover($a) ?? $this->jpeg(imagecreatefromstring(file_get_contents($this->forArticle($a))));
            foreach (glob($disk->path('og/partage-'.$a->id.'-*.jpg')) ?: [] as $old) {
                @unlink($old);
            }
            $disk->put($path, $jpg);
        }

        return $disk->path($path);
    }

    /** Couverture recadrée en 1200×630, légèrement vers le haut pour garder les visages. */
    protected function fromCover(Article $a): ?string
    {
        $disk = Storage::disk('public');
        $variants = $a->cover?->variants ?? [];
        foreach (array_filter([$a->cover?->path, $variants[960] ?? null, $variants[480] ?? null]) as $file) {
            if (! $disk->exists($file) || ! MediaUploader::fitsInMemory($disk->path($file)) || ! ($src = @imagecreatefromstring($disk->get($file)))) {
                continue;
            }
            [$w, $h] = [imagesx($src), imagesy($src)];
            $scale = max(self::W / $w, self::H / $h);
            [$cw, $ch] = [(int) min($w, round(self::W / $scale)), (int) min($h, round(self::H / $scale))];
            $im = imagecreatetruecolor(self::W, self::H);
            imagefill($im, 0, 0, imagecolorallocate($im, 246, 245, 242)); // fond des images transparentes
            imagecopyresampled($im, $src, 0, 0, intdiv($w - $cw, 2), (int) (($h - $ch) * .1), self::W, self::H, $cw, $ch);
            imagedestroy($src);

            return $this->jpeg($im);
        }

        return null;
    }

    protected function jpeg(\GdImage $im): string
    {
        foreach ([84, 74, 62, 48, 34, 20] as $quality) {
            ob_start();
            imagejpeg($im, null, $quality);
            $jpg = ob_get_clean();
            if (strlen($jpg) <= self::MAX_BYTES) {
                break;
            }
        }
        imagedestroy($im);

        return $jpg;
    }

    public function forArticle(Article $a): string
    {
        $path = 'og/'.$a->id.'-'.substr(md5($a->title.$a->updated_at.$a->rubrique?->name), 0, 10).'.png';
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            $disk->put($path, $this->render($a->title, mb_strtoupper(($a->rubrique?->name ?? 'VOX TECH GLOBAL').' · '.$a->label()), $a->author?->name, $a->hue()));
        }

        return $disk->path($path);
    }

    public function render(string $title, string $kicker, ?string $byline = null, int $hue = 0): string
    {
        $im = imagecreatetruecolor(self::W, self::H);
        $bgs = [[17, 18, 20], [28, 29, 34], [24, 20, 22], [14, 15, 17]];
        [$r, $g, $b] = $bgs[$hue % 4];
        imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
        $red = imagecolorallocate($im, 211, 20, 27);
        $white = imagecolorallocate($im, 246, 245, 242);
        $muted = imagecolorallocate($im, 163, 163, 169);
        $ring = imagecolorallocate($im, (int) ($r + 50), (int) ($g + 10), (int) ($b + 12));
        imagesetthickness($im, 1);
        for ($t = 0; $t < 18; $t++) {
            imageellipse($im, 1010, 150, 540 + $t, 540 + $t, $ring);
        }
        $a = deg2rad(58);
        imagefilledellipse($im, (int) (1010 + 279 * cos($a)), (int) (150 + 279 * sin($a)), 58, 58, $red);
        imagefilledrectangle($im, 80, 96, 150, 104, $red);

        $font = resource_path('fonts/Outfit-SemiBold.ttf');
        $fontR = resource_path('fonts/Outfit-Regular.ttf');
        if (function_exists('imagettftext') && is_file($font)) {
            imagettftext($im, 20, 0, 80, 150, $muted, $fontR, $kicker);
            $size = mb_strlen($title) > 90 ? 44 : (mb_strlen($title) > 60 ? 52 : 60);
            $lines = $this->wrap($title, $font, $size, 980);
            $y = 240;
            foreach (array_slice($lines, 0, 4) as $line) {
                imagettftext($im, $size, 0, 80, $y, $white, $font, $line);
                $y += (int) ($size * 1.28);
            }
            $brand = imagettftext($im, 26, 0, 80, 570, $white, $font, 'VOX TECH GLOBAL');
            if ($byline) {
                imagettftext($im, 20, 0, $brand[2] + 28, 568, $muted, $fontR, '· Par '.$byline);
            }
        } else {
            imagestring($im, 5, 80, 200, mb_substr($title, 0, 90), $white);
        }
        ob_start();
        imagepng($im, null, 7);
        $png = ob_get_clean();
        imagedestroy($im);

        return $png;
    }

    protected function wrap(string $text, string $font, int $size, int $max): array
    {
        $words = preg_split('/\s+/u', $text);
        $lines = [];
        $line = '';
        foreach ($words as $w) {
            $try = trim($line.' '.$w);
            $box = imagettfbbox($size, 0, $font, $try);
            if ($box[2] - $box[0] > $max && $line !== '') {
                $lines[] = $line;
                $line = $w;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        if (count($lines) > 4) {
            $lines = array_slice($lines, 0, 4);
            $lines[3] = rtrim($lines[3], ' ,.;:').'…';
        }

        return $lines;
    }
}
