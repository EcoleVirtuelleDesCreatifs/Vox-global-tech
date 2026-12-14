<?php

namespace Database\Seeders;

use App\Models\{Article, Media};
use App\Services\MediaUploader;
use App\Support\SiteCache;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class EditorialImageSeeder extends Seeder
{
    public function run(): void
    {
        $images = json_decode(file_get_contents(database_path('data/editorial-images.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($images as $image) {
            $article = Article::where('slug', $image['slug'])->first();
            if (! $article || $article->cover_id) continue;
            if (! preg_match('/^[A-Za-z0-9_-]{11}$/', $image['photo']) || ! preg_match('/^photo-[0-9]+-[a-f0-9]+$/', $image['file'])) throw new RuntimeException('Identifiant photo invalide.');
            $source = 'https://unsplash.com/photos/'.$image['photo'];
            $media = Media::where('source_url', $source)->first();
            if (! $media || ! $media->path || ! Storage::disk('public')->exists($media->path)) {
                $response = Http::timeout(60)->retry(2, 500)->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                    ->get('https://images.unsplash.com/'.$image['file'], ['fm' => 'jpg', 'w' => 1600, 'q' => 85])->throw();
                $bytes = $response->body();
                if (strlen($bytes) > 10 * 1024 * 1024 || ! @getimagesizefromstring($bytes)) throw new RuntimeException('Le téléchargement ne contient pas une image valide.');
                $temp = tmpfile();
                if ($temp === false) throw new RuntimeException('Impossible de créer le fichier temporaire.');
                try {
                    fwrite($temp, $bytes);
                    $file = new UploadedFile(stream_get_meta_data($temp)['uri'], $image['slug'].'.jpg', 'image/jpeg', null, true);
                    $media = app(MediaUploader::class)->store($file, null, $image['alt']);
                    $media->update(['credit' => $image['credit'], 'source_url' => $source,
                        'license' => 'Unsplash License', 'caption' => $image['caption']]);
                } finally {
                    fclose($temp);
                }
            }
            $article->update(['cover_id' => $media->id, 'seo_title' => $article->seo_title ?: $image['seo_title']]);
            SiteCache::flush();
            $this->command?->info($article->title.' : '.$media->width.' × '.$media->height.' px, '.$media->size.' Ko');
        }
    }
}
