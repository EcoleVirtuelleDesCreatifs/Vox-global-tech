<?php

namespace Database\Seeders;

use RuntimeException;

class NewsExpansionSeeder extends NewsBatchSeeder
{
    protected function items(): array
    {
        $items = [];
        foreach (['talents', 'innovations', 'actualites', 'startups', 'decryptages', 'campus'] as $rubrique) {
            $path = database_path('data/news-expansion-'.$rubrique.'.json');
            if (! is_file($path)) throw new RuntimeException('Lot manquant : '.$rubrique);
            $batch = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (count($batch) !== 48 || array_unique(array_column($batch, 'rubrique')) !== [$rubrique]) {
                throw new RuntimeException('Le lot '.$rubrique.' doit contenir exactement 48 articles de cette rubrique.');
            }
            $items = array_merge($items, $batch);
        }

        return $items;
    }
}
