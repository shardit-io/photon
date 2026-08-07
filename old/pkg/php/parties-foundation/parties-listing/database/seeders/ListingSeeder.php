<?php

namespace Init\Parties\Listing\Database\Seeders;

use Illuminate\Database\Seeder;
use Init\Listing\Models\Listing;
use Init\Taxonomy\Models\TaxonomyTerm;
use Init\Location\Models\Country;
use Init\Location\Models\City;
use Illuminate\Support\Str;
use Faker\Factory as Faker;
use Illuminate\Support\Facades\Http;

class ListingSeeder extends Seeder
{
    public function run(): void
    {
        $faker = Faker::create('ru_RU');
        $terms = TaxonomyTerm::whereHas('taxonomy', fn($q) => $q->where('code', 'categories_listings'))->get();

        if ($terms->isEmpty()) {
            $this->command->error('No category terms found.');
            return;
        }

        $country = Country::where('code', 'KZ')->first();
        $city = $country ? City::where('country_id', $country->id)->where('name', 'Almaty')->first() : null;

        // --- ШАГ 1: Готовим пул картинок (Локальный кэш) ---
        // Картинки скачиваются в private storage 1 раз и используются повторно
        $this->command->info('Preparing image pool...');
        $seedImagesDir = storage_path('app/private/seed_images');
        if (!is_dir($seedImagesDir)) {
            mkdir($seedImagesDir, 0777, true);
        }

        $imageFiles = [];
        $missingIndices = [];

        // Проверяем наличие 10 картинок
        for ($i = 0; $i < 10; $i++) {
            $path = $seedImagesDir . "/img_$i.jpg";
            if (file_exists($path)) {
                $imageFiles[] = $path;
            } else {
                $missingIndices[] = $i;
            }
        }

        if (!empty($missingIndices)) {
            $this->command->info('Downloading missing images...');
            $responses = Http::pool(function ($pool) use ($missingIndices) {
                $requests = [];
                foreach ($missingIndices as $i) {
                    $requests[] = $pool->as($i)->get("https://picsum.photos/800/600?random=$i");
                }
                return $requests;
            });

            foreach ($responses as $id => $response) {
                if ($response->successful()) {
                    $path = $seedImagesDir . "/img_$id.jpg";
                    file_put_contents($path, $response->body());
                    $imageFiles[] = $path;
                }
            }
        } else {
            $this->command->info('Using cached images from private storage...');
        }

        // --- ШАГ 2: Массовое создание ---
        $this->command->info('Creating listings...');

        // Создаем папку для временных копий
        $tempWorkDir = storage_path('app/public/temp_seed_work');
        if (!is_dir($tempWorkDir)) {
            mkdir($tempWorkDir, 0777, true);
        }

        foreach ($terms as $term) {
            // ... (цикл по 2 объявления) ...
            for ($i = 1; $i <= 2; $i++) {
                $name = $term->name . ' - ' . $faker->realText(20);

                $listing = Listing::create([
                    'country_id' => $country->id ?? null,
                    'city_id' => $city->id ?? null,
                    'address' => $faker->address,
                    'name' => $faker->company('catchPhraseAdjective'),
                    'slug' => Str::slug($name) . '-' . uniqid(),
                    'description' => $faker->realText(500),
                    'phone' => $faker->phoneNumber,
                    'email' => $faker->safeEmail,
                    'website' => $faker->url,
                    'is_published' => true,
                    'is_premium' => $faker->boolean(20),
                ]);

                $listing->taxonomyTerms()->attach($term->id);

                // Привязка фото из кэша
                if (!empty($imageFiles)) {
                    try {
                        $randomSource = $imageFiles[array_rand($imageFiles)];

                        // 1. Создаем уникальное имя для файла
                        $fileName = 'listing_' . $listing->id . '_' . uniqid() . '.jpg';
                        $tempFilePath = $tempWorkDir . '/' . $fileName;

                        // 2. Копируем из кэша во временную рабочую папку
                        if (copy($randomSource, $tempFilePath)) {
                            // 3. Привязываем
                            $listing->addMedia($tempFilePath)
                                ->usingName($name)
                                ->usingFileName($fileName)
                                ->toMediaCollection('images');
                        } else {
                            // ignore
                        }
                    } catch (\Exception $e) {
                        // ignore
                    }
                }
            }
        }

        // Удаляем рабочую папку (файлы уже перемещены Spatie, но папка может остаться)
        @rmdir($tempWorkDir);
    }
}
