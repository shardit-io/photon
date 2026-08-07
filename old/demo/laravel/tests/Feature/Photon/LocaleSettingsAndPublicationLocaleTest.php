<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\Settings\Support\LocaleRegistry;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config()->set('media-library.disk_name', 'public');
    config()->set('photon.asset_disk', 'public');
});

it('persists photon locales through site settings and exposes them in resolves', function () {
    Sanctum::actingAs(makeLocaleSettingsAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Landing',
        'route' => 'landing',
        'site' => [
            'settings' => [
                'locales' => [
                    'items' => [
                        [
                            'code' => 'ru',
                            'label' => 'Russian',
                            'status' => LocaleRegistry::STATUS_ACTIVE,
                            'isDefault' => true,
                            'sortOrder' => 1,
                        ],
                        [
                            'code' => 'en',
                            'label' => 'English',
                            'status' => LocaleRegistry::STATUS_DRAFT,
                            'isDefault' => false,
                            'sortOrder' => 2,
                        ],
                        [
                            'code' => 'kk',
                            'label' => 'Kazakh',
                            'status' => LocaleRegistry::STATUS_INACTIVE,
                            'isDefault' => false,
                            'sortOrder' => 3,
                        ],
                    ],
                ],
            ],
        ],
    ])->assertCreated();

    $created
        ->assertJsonPath('site.settings.locales.items.0.code', 'ru')
        ->assertJsonPath('site.settings.locales.items.1.code', 'en')
        ->assertJsonPath('site.settings.locales.items.2.code', 'kk');

    $this->getJson('/api/photon/v1/pages/resolve?path=/landing')
        ->assertOk()
        ->assertJsonPath('site.settings.locales.items.0.code', 'ru')
        ->assertJsonPath('site.settings.locales.items.1.status', LocaleRegistry::STATUS_DRAFT)
        ->assertJsonPath('site.settings.locales.items.2.status', LocaleRegistry::STATUS_INACTIVE);
});

it('resolves and persists publication content in the requested locale', function () {
    Sanctum::actingAs(makeLocaleSettingsAdminUser());

    $publication = createLocaleAwarePublication([
        'entity_code' => 'news',
        'title' => 'Русский заголовок',
        'slug' => 'locale-aware-story',
        'excerpt' => 'Русский анонс',
        'content' => localeAwareRichTextDocument('Русский текст'),
    ]);

    $publication->translateOrNew('en')->title = 'English headline';
    $publication->translateOrNew('en')->excerpt = 'English excerpt';
    $publication->translateOrNew('en')->content = localeAwareRichTextDocument('English text');
    app(ProjectorContext::class)->applying(fn () => $publication->save());

    $resolved = $this
        ->withHeader('X-Locale', 'en')
        ->getJson('/api/photon/v1/pages/resolve?path=/news/locale-aware-story')
        ->assertOk()
        ->assertJsonPath('page.name', 'News Article Template')
        ->assertJsonPath('resources.publication.title', 'English headline')
        ->json();

    $document = $resolved['document'];
    $document['blocks'][0]['props']['backLabel'] = 'Back to newsroom';

    $saveResponse = $this
        ->withHeader('X-Locale', 'en')
        ->putJson('/api/photon/v1/pages/'.rawurlencode('publication:news:single'), [
            'path' => '/news/locale-aware-story',
            'document' => $document,
            'resources' => [
                'publication' => [
                    'title' => 'Updated English headline',
                    'excerpt' => 'Updated English excerpt',
                    'content' => localeAwareRichTextDocument('Updated English text'),
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('resources.publication.title', 'Updated English headline');

    $publication->refresh();

    expect($publication->translate('en')?->title)->toBe('Updated English headline');
    expect($publication->translate('en')?->excerpt)->toBe('Updated English excerpt');
    expect($publication->translate('en')?->content)->toEqual(localeAwareRichTextDocument('Updated English text'));
    expect($publication->translate('ru')?->title)->toBe('Русский заголовок');
    expect($publication->slug)->toBe('locale-aware-story');

    $saveResponse
        ->assertJsonPath('site.settings.locales.items.0.code', 'ru')
        ->assertJsonPath('site.settings.locales.items.1.code', 'en');

    $pages = collect(
        $this
            ->withHeader('X-Locale', 'en')
            ->getJson('/api/photon/v1/pages')
            ->assertOk()
            ->json('pages')
    );

    expect($pages->firstWhere('key', 'publication:blog:archive')['name'] ?? null)
        ->toBe('Blog Archive');
    expect($pages->firstWhere('key', 'publication:news:single')['name'] ?? null)
        ->toBe('News Article Template');
});

it('blocks inactive locales in the photon request context', function () {
    Sanctum::actingAs(makeLocaleSettingsAdminUser());

    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Landing',
        'route' => 'landing',
        'site' => [
            'settings' => [
                'locales' => [
                    'items' => [
                        [
                            'code' => 'ru',
                            'label' => 'Russian',
                            'status' => LocaleRegistry::STATUS_ACTIVE,
                            'isDefault' => true,
                            'sortOrder' => 1,
                        ],
                        [
                            'code' => 'kk',
                            'label' => 'Kazakh',
                            'status' => LocaleRegistry::STATUS_INACTIVE,
                            'isDefault' => false,
                            'sortOrder' => 2,
                        ],
                    ],
                ],
            ],
        ],
    ])->assertCreated();

    $this
        ->withHeader('X-Locale', 'kk')
        ->getJson('/api/photon/v1/pages/resolve?path=/landing')
        ->assertNotFound();
});

function makeLocaleSettingsAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createLocaleAwarePublication(array $attributes): Publication
{
    /** @var Publication $publication */
    $publication = app(ProjectorContext::class)->applying(fn () => Publication::query()->create([
        'id' => (string) Str::uuid(),
        'entity_code' => 'news',
        'title' => 'Publication',
        'slug' => (string) Str::uuid(),
        'excerpt' => null,
        'content' => localeAwareRichTextDocument('Body'),
        'status' => PublicationStatus::PUBLISHED,
        'published_at' => now(),
        'current_payload' => [],
        ...$attributes,
    ]));

    return $publication;
}

/**
 * @return array<string, mixed>
 */
function localeAwareRichTextDocument(string $text): array
{
    return [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $text,
                    ],
                ],
            ],
        ],
    ];
}
