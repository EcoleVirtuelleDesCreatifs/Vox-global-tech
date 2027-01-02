<?php

namespace App\Services;

use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Téléversement dans la médiathèque : redimensionnement (2000 px max), conversion WebP, dimensions. */
class MediaUploader
{
    /**
     * Une photo décodée occupe environ 5 octets par pixel, plus une copie réduite : au-delà de la mémoire
     * autorisée, PHP s'arrête net (erreur 500). Dans ce cas l'image est gardée telle quelle.
     */
    public static function fitsInMemory(string $path): bool
    {
        $size = @getimagesize($path);
        if (! $size) {
            return false;
        }
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $need = fn () => (int) ($size[0] * $size[1] * 5 + 2000 * 2000 * 5 + filesize($path) * 2 + 16 * 1048576);
        if ($limit > 0 && $limit < 512 * 1048576 && memory_get_usage() + $need() > $limit) {
            @ini_set('memory_limit', '512M'); // refusé par certains hébergeurs
            $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        }

        return $limit <= 0 || memory_get_usage() + $need() < $limit;
    }

    /** Enregistre l'image sous 100 Ko si la qualité le permet (jamais en dessous de 60). */
    public static function encode(\GdImage $im, string $file, int $target = 100 * 1024): void
    {
        $webp = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'webp';
        foreach ([80, 74, 67, 60] as $quality) {
            $ok = $webp ? imagewebp($im, $file, $quality) : imagejpeg($im, $file, $quality);
            clearstatcache(true, $file);
            if (! $ok || ! @filesize($file)) {
                throw new \RuntimeException('fichier image vide');
            }
            if (filesize($file) <= $target) {
                break;
            }
        }
    }

    /** Les téléphones enregistrent la photo couchée, avec la consigne de la tourner : elle se perd à la conversion. */
    private static function upright(\GdImage $im, string $path): \GdImage
    {
        $turn = function_exists('exif_read_data') ? (int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1) : 1;
        if (in_array($turn, [2, 4, 5, 7], true)) {
            imageflip($im, $turn === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$turn] ?? 0;

        return $angle ? (imagerotate($im, $angle, 0) ?: $im) : $im;
    }

    /** Version allégée et miniatures. Si l'image résiste (format rare, fichier abîmé), null : l'original est gardé tel quel. */
    private function convert(UploadedFile $file, string $dir, string $base): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! self::fitsInMemory($file->getRealPath()) || ! ($src = @imagecreatefromstring(file_get_contents($file->getRealPath())))) {
            return null;
        }
        $written = $variants = [];
        try {
            imagepalettetotruecolor($src); // le WebP refuse les images à palette (logos PNG, GIF)
            $src = self::upright($src, $file->getRealPath());
            imagealphablending($src, false); imagesavealpha($src, true);
            [$w, $h] = [imagesx($src), imagesy($src)];
            $max = 1600; // plus grande largeur affichée sur le site
            if (max($w, $h) > $max) {
                $scale = $max / max($w, $h);
                $nw = max(1, (int) round($w * $scale));
                $nh = max(1, (int) round($h * $scale));
                $dst = imagecreatetruecolor($nw, $nh);
                imagealphablending($dst, false); imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($src); $src = $dst; [$w, $h] = [$nw, $nh];
            }
            $name = $base.'-'.Str::lower(Str::random(5)).(function_exists('imagewebp') ? '.webp' : '.jpg');
            $path = $dir.'/'.$name;
            $written[] = $path;
            \Storage::disk('public')->makeDirectory($dir);
            $full = \Storage::disk('public')->path($path);
            self::encode($src, $full);
            foreach ([480, 960] as $width) {
                if ($width >= $w) continue;
                $height = max(1, (int) round($h * $width / $w));
                $thumb = imagecreatetruecolor($width, $height);
                imagealphablending($thumb, false); imagesavealpha($thumb, true);
                imagecopyresampled($thumb, $src, 0, 0, 0, 0, $width, $height, $w, $h);
                $variant = $dir.'/'.pathinfo($name, PATHINFO_FILENAME).'-'.$width.'.'.pathinfo($name, PATHINFO_EXTENSION);
                $written[] = $variant;
                self::encode($thumb, \Storage::disk('public')->path($variant));
                imagedestroy($thumb);
                $variants[$width] = $variant;
            }
            imagedestroy($src);

            return [$name, $path, $w, $h, $variants, function_exists('imagewebp') ? 'image/webp' : 'image/jpeg'];
        } catch (Throwable $e) {
            Log::warning('Image gardée telle quelle, conversion impossible : '.$e->getMessage());
            \Storage::disk('public')->delete($written);

            return null;
        }
    }

    public function store(UploadedFile $file, ?User $user = null, ?string $alt = null): Media
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $base = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 60, '') ?: 'fichier';
        $dir = 'medias/'.now()->format('Y/m');
        $isImage = str_starts_with((string) $file->getMimeType(), 'image/') && $ext !== 'svg';
        $done = $isImage ? $this->convert($file, $dir, $base) : null;

        if ($done) {
            [$name, $path, $w, $h, $variants, $mime] = $done;
        } else {
            $name = $base.'-'.Str::lower(Str::random(5)).'.'.$ext;
            $path = $file->storeAs($dir, $name, 'public');
            if (! $path) {
                throw ValidationException::withMessages(['cover_file' => 'L’image n’a pas pu être enregistrée : le dossier des médias est plein ou protégé en écriture.']);
            }
            [$w, $h] = $isImage ? (@getimagesize($file->getRealPath()) ?: [0, 0]) : [0, 0];
            $variants = [];
            $mime = $file->getMimeType();
        }

        return Media::create([
            'name' => $name, 'path' => $path, 'type' => $isImage || $ext === 'svg' ? 'Image' : 'Document', 'mime' => $mime,
            'size' => (int) ceil(\Storage::disk('public')->size($path) / 1024), 'width' => $w, 'height' => $h,
            'alt' => $alt, 'variants' => $variants, 'tone' => random_int(0, 3), 'user_id' => $user?->id,
        ]);
    }
}
