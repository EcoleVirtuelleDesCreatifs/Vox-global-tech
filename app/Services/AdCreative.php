<?php

namespace App\Services;

use App\Models\AdSlot;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Visuels publicitaires : contrôle du rapport largeur/hauteur de l’emplacement,
 * images converties en WebP (2× la taille d’affichage au plus), GIF animés conservés tels quels.
 */
class AdCreative
{
    public const TOLERANCE = 0.2;

    /** @return array{path: string, width: int, height: int} */
    public function store(UploadedFile $file, AdSlot $slot, string $format, string $field, bool $checkRatio = true): array
    {
        [$w, $h] = @getimagesize($file->getRealPath()) ?: [0, 0];
        if (! $w || ! $h) throw ValidationException::withMessages([$field => 'Image illisible.']);

        if ($checkRatio && ($px = $slot->pixels())) {
            $expected = $px[0] / $px[1];
            if (abs($w / $h - $expected) / $expected > self::TOLERANCE) {
                throw ValidationException::withMessages([$field => sprintf('Proportions inadaptées : %d × %d px fourni, format attendu %s (par exemple %d × %d px).', $w, $h, $slot->size, $px[0] * 2, $px[1] * 2)]);
            }
        }

        $dir = 'pubs/'.now()->format('Y/m');
        $base = Str::slug($slot->code).'-'.Str::lower(Str::random(8));
        Storage::disk('public')->makeDirectory($dir);

        if ($format === 'gif') {
            $path = $file->storeAs($dir, $base.'.gif', 'public');

            return ['path' => $path, 'width' => $w, 'height' => $h];
        }

        $src = @imagecreatefromstring(file_get_contents($file->getRealPath()));
        if (! $src) throw ValidationException::withMessages([$field => 'Format d’image non pris en charge.']);
        $max = ($slot->pixels()[0] ?? 1000) * 2;
        if ($w > $max) {
            $nw = $max;
            $nh = max(1, (int) round($h * $max / $w));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            [$src, $w, $h] = [$dst, $nw, $nh];
        }
        imagepalettetotruecolor($src);
        if ($slot->code === 'newsletter') {
            // Les messageries (Outlook notamment) n’affichent pas le WebP : JPEG sur fond blanc.
            $flat = imagecreatetruecolor($w, $h);
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $src, 0, 0, 0, 0, $w, $h);
            imagedestroy($src);
            $path = $dir.'/'.$base.'.jpg';
            imagejpeg($flat, Storage::disk('public')->path($path), 86);
            imagedestroy($flat);

            return ['path' => $path, 'width' => $w, 'height' => $h];
        }
        imagesavealpha($src, true);
        $path = $dir.'/'.$base.'.webp';
        imagewebp($src, Storage::disk('public')->path($path), 85);
        imagedestroy($src);

        return ['path' => $path, 'width' => $w, 'height' => $h];
    }
}
