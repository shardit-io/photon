<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

it('persists static page and site frame documents per requested content locale', function () {
    Sanctum::actingAs(makeLocalizedDocumentsAdminUser());

    LocaleSetting::query()->delete();

    LocaleSetting::query()->create([
        'code' => 'ru',
        'label' => 'Russian',
        'status' => LocaleStatus::ACTIVE,
        'is_default' => true,
        'sort_order' => 0,
    ]);

    LocaleSetting::query()->create([
        'code' => 'en',
        'label' => 'English',
        'status' => LocaleStatus::DRAFT,
        'is_default' => false,
        'sort_order' => 1,
    ]);

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Localized content demo',
        'route' => '/localized-content-demo',
    ])->assertCreated();

    $russianDocument = [
        ...$created->json('document'),
        'blocks' => [
            [
                'id' => 'hero',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'title' => 'Публикации блога',
                    'body' => 'Русская версия архива.',
                ],
            ],
        ],
    ];

    $this->putJson('/api/photon/v1/pages/'.rawurlencode($created->json('page.key')), [
        'path' => '/localized-content-demo',
        'document' => $russianDocument,
        'resources' => [],
        'pageSettings' => [],
        'site' => [
            'regions' => [
                'header' => [
                    'document' => [
                        ...$created->json('site.regions.header.document'),
                        'blocks' => [
                            [
                                ...$created->json('site.regions.header.document.blocks.0'),
                                'props' => [
                                    ...$created->json('site.regions.header.document.blocks.0.props'),
                                    'brandLabel' => 'Русский бренд',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ])->assertOk();

    $englishDocument = [
        ...$created->json('document'),
        'blocks' => [
            [
                'id' => 'hero',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'title' => 'Blog archive',
                    'body' => 'English archive version.',
                ],
            ],
        ],
    ];

    $this->withHeader('X-Locale', 'en')
        ->putJson('/api/photon/v1/pages/'.rawurlencode($created->json('page.key')), [
            'path' => '/localized-content-demo',
            'document' => $englishDocument,
            'resources' => [],
            'pageSettings' => [],
            'site' => [
                'regions' => [
                    'header' => [
                        'document' => [
                            ...$created->json('site.regions.header.document'),
                            'blocks' => [
                                [
                                    ...$created->json('site.regions.header.document.blocks.0'),
                                    'props' => [
                                        ...$created->json('site.regions.header.document.blocks.0.props'),
                                        'brandLabel' => 'English brand',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('document.blocks.0.props.title', 'Blog archive')
        ->assertJsonPath('site.regions.header.document.blocks.0.props.brandLabel', 'English brand');

    $this->withoutHeader('X-Locale')
        ->getJson('/api/photon/v1/pages/resolve?path=/localized-content-demo')
        ->assertOk()
        ->assertJsonPath('site.regions.header.document.blocks.0.props.brandLabel', 'Русский бренд');

    $this->withHeader('X-Locale', 'en')
        ->getJson('/api/photon/v1/pages/resolve?path=/localized-content-demo')
        ->assertOk()
        ->assertJsonPath('site.regions.header.document.blocks.0.props.brandLabel', 'English brand');
});

it('saves init landing preset blocks with shared variant props', function () {
    Sanctum::actingAs(makeLocalizedDocumentsAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Init landing save demo',
        'route' => '/init-landing-save-demo',
    ])->assertCreated();

    $blockTypes = [
        'init-landing-header',
        'init-landing-hero',
        'init-landing-services',
        'init-landing-pricing',
        'init-landing-process',
        'init-landing-why-us',
        'init-landing-testimonials',
        'init-landing-cta',
        'init-landing-footer',
    ];
    $document = [
        ...$created->json('document'),
        'blocks' => array_map(
            static fn (string $type): array => [
                'id' => $type,
                'module' => 'marketing-demo',
                'type' => $type,
                'props' => [
                    'variant' => 'default',
                ],
            ],
            $blockTypes,
        ),
    ];

    $this->putJson('/api/photon/v1/pages/'.rawurlencode($created->json('page.key')), [
        'path' => '/init-landing-save-demo',
        'document' => $document,
        'resources' => [],
        'pageSettings' => [],
        'site' => $created->json('site'),
    ])
        ->assertOk()
        ->assertJsonCount(count($blockTypes), 'document.blocks')
        ->assertJsonPath('document.blocks.1.type', 'init-landing-hero')
        ->assertJsonPath('document.blocks.1.props.variant', 'default');
});

function makeLocalizedDocumentsAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}
