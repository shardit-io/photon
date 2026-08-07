<?php

use Init\Photon\Storage\PhotonDocumentStore;

it('resolves localized photon documents with fallback to the default locale', function () {
    config()->set('app.locale', 'ru');
    config()->set('app.fallback_locale', 'ru');

    $store = app(PhotonDocumentStore::class);

    $store->save('home', [
        'id' => 'home',
        'name' => 'Главная',
        'route' => '/',
        'updatedAt' => '2026-04-10T12:00:00.000Z',
        'blocks' => [
            [
                'id' => 'hero',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'title' => 'Русская версия',
                    'primaryCta' => [
                        'label' => 'Оставить заявку',
                        'href' => '#contact',
                    ],
                ],
            ],
        ],
    ], 'ru');

    $store->save('home', [
        'id' => 'home',
        'name' => 'Home',
        'route' => '/',
        'updatedAt' => '2026-04-10T12:00:00.000Z',
        'blocks' => [
            [
                'id' => 'hero',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'title' => 'English version',
                    'primaryCta' => [
                        'label' => 'Request a call',
                        'href' => '#contact',
                    ],
                ],
            ],
        ],
    ], 'en');

    expect($store->find('home', 'ru')?->blocks[0]?->props['title'] ?? null)->toBe('Русская версия')
        ->and($store->find('home', 'en')?->blocks[0]?->props['title'] ?? null)->toBe('English version')
        ->and($store->find('home', 'kk')?->blocks[0]?->props['title'] ?? null)->toBe('Русская версия')
        ->and($store->find('home', 'ru')?->blocks[0]?->props['primaryCta']['label'] ?? null)->toBe('Оставить заявку')
        ->and($store->find('home', 'en')?->blocks[0]?->props['primaryCta']['label'] ?? null)->toBe('Request a call')
        ->and($store->find('home', 'ru')?->blocks[0]?->props['primaryCta']['href'] ?? null)->toBe('#contact')
        ->and($store->find('home', 'en')?->blocks[0]?->props['primaryCta']['href'] ?? null)->toBe('#contact');
});
