<?php

namespace Init\Publication\Database\Seeders;

use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Support\Str;

class DemoPublicationLocaleContentFactory
{
    /**
     * @var array<string, Generator>
     */
    protected array $fakers = [];

    /**
     * @param  array<string, mixed>  $entity
     * @return array{title: string, excerpt: string, paragraphs: array<int, string>}
     */
    public function make(string $locale, string $entityCode, array $entity, int $index): array
    {
        return match ($this->normalizeLocale($locale)) {
            'ru' => $this->makeRussianContent($entityCode, $entity, $index),
            'en' => $this->makeEnglishContent($entityCode, $entity, $index),
            'kk', 'kz' => $this->makeKazakhContent($entityCode, $entity, $index),
            default => $this->makeFallbackContent($locale, $entityCode, $index),
        };
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{title: string, excerpt: string, paragraphs: array<int, string>}
     */
    protected function makeRussianContent(string $entityCode, array $entity, int $index): array
    {
        $entityLabel = $this->russianEntityLabel($entityCode, $entity);
        $faker = $this->fakerFor('ru_RU');

        return [
            'title' => sprintf('%s: обзор выпуска %d', $entityLabel, $index),
            'excerpt' => sprintf(
                'Краткий разбор темы %d для раздела %s с акцентом на практику, детали и применимые выводы.',
                $index,
                Str::lower($entityLabel),
            ),
            'paragraphs' => [
                sprintf(
                    '%s %d собрана как рабочий материал: без воды, с понятной структурой и реальными акцентами на том, что важно команде в ежедневной работе.',
                    $entityLabel,
                    $index,
                ),
                sprintf(
                    'Внутри мы разбираем контекст, типовые решения и точки риска, чтобы публикацию можно было использовать как отправную точку для обсуждения, реализации и проверки результата.',
                ),
                $faker->paragraph(),
                $faker->paragraph(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{title: string, excerpt: string, paragraphs: array<int, string>}
     */
    protected function makeEnglishContent(string $entityCode, array $entity, int $index): array
    {
        $entityLabel = $this->englishEntityLabel($entityCode, $entity);
        $faker = $this->fakerFor('en_US');

        return [
            'title' => sprintf('%s brief %d', $entityLabel, $index),
            'excerpt' => sprintf(
                'A practical editorial draft for %s %d with clear framing, useful takeaways and production-ready structure.',
                Str::lower($entityLabel),
                $index,
            ),
            'paragraphs' => [
                sprintf(
                    '%s brief %d is written as an operational draft: concise, structured and focused on what the team needs to understand before moving to implementation.',
                    $entityLabel,
                    $index,
                ),
                'The narrative combines context, applied recommendations and a short list of follow-up questions so the material can be reused in product, content and review workflows.',
                $faker->paragraph(),
                $faker->paragraph(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{title: string, excerpt: string, paragraphs: array<int, string>}
     */
    protected function makeKazakhContent(string $entityCode, array $entity, int $index): array
    {
        $entityLabel = $this->kazakhEntityLabel($entityCode, $entity);
        $faker = $this->fakerFor('kk_KZ');

        return [
            'title' => sprintf('%s: материал %d', $entityLabel, $index),
            'excerpt' => sprintf(
                '%s бөліміне арналған %d-нөмірлі материал. Мұнда негізгі ой, қолданбалы қорытынды және іске асыруға қажет қысқа контекст берілген.',
                $entityLabel,
                $index,
            ),
            'paragraphs' => [
                sprintf(
                    '%s %d мәтіні командаға ыңғайлы болу үшін ықшам әрі түсінікті форматта дайындалды: мәселенің контексі, шешім логикасы және келесі қадамдар бір жерде жиналған.',
                    $entityLabel,
                    $index,
                ),
                'Материалды ішкі талқылауға да, жариялауға дейінгі редакторлық пысықтауға да қолдануға болады, өйткені құрылымы тұрақты және тез толықтырылады.',
                $faker->paragraph(),
                $faker->paragraph(),
            ],
        ];
    }

    /**
     * @return array{title: string, excerpt: string, paragraphs: array<int, string>}
     */
    protected function makeFallbackContent(string $locale, string $entityCode, int $index): array
    {
        $faker = $this->fakerFor('en_US');
        $headline = Str::headline($entityCode);
        $localeBadge = Str::upper($this->normalizeLocale($locale));

        return [
            'title' => sprintf('%s demo article %d (%s)', $headline, $index, $localeBadge),
            'excerpt' => $faker->sentence(14),
            'paragraphs' => $faker->paragraphs(4),
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    protected function russianEntityLabel(string $entityCode, array $entity): string
    {
        $candidate = trim((string) ($entity['singular_label'] ?? ''));

        if ($candidate !== '') {
            return $candidate;
        }

        return Str::headline($entityCode);
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    protected function englishEntityLabel(string $entityCode, array $entity): string
    {
        $configured = trim((string) ($entity['photon']['entity_label_en'] ?? ''));

        return $configured !== '' ? $configured : Str::headline($entityCode);
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    protected function kazakhEntityLabel(string $entityCode, array $entity): string
    {
        $configured = trim((string) ($entity['photon']['entity_label_kk'] ?? ''));

        return $configured !== '' ? $configured : Str::headline($entityCode);
    }

    protected function fakerFor(string $locale): Generator
    {
        return $this->fakers[$locale] ??= $this->createFaker($locale);
    }

    protected function createFaker(string $locale): Generator
    {
        try {
            return FakerFactory::create($locale);
        } catch (\Throwable) {
            return FakerFactory::create('en_US');
        }
    }

    protected function normalizeLocale(string $locale): string
    {
        return Str::of($locale)->trim()->lower()->value();
    }
}
