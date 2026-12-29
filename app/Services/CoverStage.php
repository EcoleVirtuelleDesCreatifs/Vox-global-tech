<?php

namespace App\Services;

use App\Models\Publication;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Scène d'une publication : la couleur de sa couverture habille tout le bloc qui la présente. */
class CoverStage
{
    private const FLAT = ['ink' => [17, 18, 20], 'red' => [200, 16, 26], 'stone' => [230, 226, 216]];

    /** @return array{bg:string, light:bool, blend:bool} couleur de fond, fond clair ou non, image à fondre dans le fond */
    public static function of(Publication $p): array
    {
        $path = $p->cover?->path;
        $edge = $path ? Cache::rememberForever('vox.stage.'.sha1($path), fn () => self::edge($path) ?? []) : [];
        $rgb = $edge['rgb'] ?? self::FLAT[$p->color] ?? self::FLAT['ink'];
        $lum = (0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2]) / 255;
        // Contour uni et coloré : c'est une mise en scène du livre, son décor se prolonge. Sinon, c'est la couverture seule, posée sur le fond
        $blend = ($edge['even'] ?? false) && $lum < .88;
        if ($edge && ! $blend) {
            $rgb = $lum > .7 ? array_map(fn ($c) => (int) round($c * .9), $rgb) : array_map(fn ($c) => (int) round($c * .55), $rgb);
            $lum = $lum > .7 ? $lum * .9 : $lum * .55;
        }

        return ['bg' => vsprintf('#%02x%02x%02x', $rgb), 'light' => $lum > .5, 'blend' => $blend];
    }

    /** Couleur médiane du contour, et régularité de ce contour. */
    private static function edge(string $path): ?array
    {
        try {
            $file = Storage::disk('public')->path($path);
            if (! is_file($file) || ! function_exists('imagecreatefromstring') || ! MediaUploader::fitsInMemory($file) || ! $im = @imagecreatefromstring(file_get_contents($file))) {
                return null;
            }
            $s = imagecreatetruecolor(30, 40);
            imagecopyresampled($s, $im, 0, 0, 0, 0, 30, 40, imagesx($im), imagesy($im));
            $px = [];
            for ($x = 0; $x < 30; $x++) {
                for ($y = 0; $y < 40; $y++) {
                    if ($x < 2 || $x > 27 || $y < 2 || $y > 37) {
                        $c = imagecolorat($s, $x, $y);
                        $px[] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
                    }
                }
            }
            $rgb = array_map(function ($k) use ($px) {
                $v = array_column($px, $k);
                sort($v);

                return $v[intdiv(count($v), 2)];
            }, [0, 1, 2]);
            $near = count(array_filter($px, fn ($c) => abs($c[0] - $rgb[0]) + abs($c[1] - $rgb[1]) + abs($c[2] - $rgb[2]) < 75));

            return ['rgb' => $rgb, 'even' => $near / count($px) > .85];
        } catch (Throwable) {
            return null;
        }
    }
}
