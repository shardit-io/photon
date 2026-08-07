<?php

use Init\Photon\Registry\PhotonDocumentRegistry;

it('searches registered static documents and returns exact occurrences per target', function () {
    $registry = app(PhotonDocumentRegistry::class);
    $registry->register('freight', [
        'id' => 'freight',
        'name' => 'Freight Operations',
        'route' => '/freight',
        'updatedAt' => '2026-04-02T12:00:00.000Z',
        'blocks' => [
            [
                'id' => 'hero',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'title' => 'Cargo search corridor',
                    'body' => '<p>Cargo search runs once. Cargo search runs twice.</p>',
                    'primaryHref' => '/contacts',
                ],
            ],
        ],
    ]);

    $response = $this->getJson('/api/photon/v1/search?query=Cargo%20search')
        ->assertOk();

    $results = $response->json('results');

    expect($results)->toHaveCount(3);
    expect($results[0]['route'])->toBe('/freight');
    expect($results[0]['targetId'])->toBe('hero::title');
    expect($results[1]['targetId'])->toBe('hero::body');
    expect($results[1]['occurrence'])->toBe(0);
    expect($results[2]['targetId'])->toBe('hero::body');
    expect($results[2]['occurrence'])->toBe(1);
});
