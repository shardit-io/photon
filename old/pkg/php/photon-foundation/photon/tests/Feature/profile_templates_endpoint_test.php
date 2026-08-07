<?php

use Init\Photon\Profiles\Models\ProfileColorScheme;
use Init\Photon\Profiles\Models\ProfileDesignPreset;
use Init\Photon\Profiles\Models\ProfileTemplate;
use Init\Photon\Profiles\Models\ProfileTemplateFamily;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;
use Init\Photon\Profiles\ProfileTemplates\Seeders\PhotonProfileTemplateSeeder;

beforeEach(function (): void {
    $this->seed(PhotonProfileTemplateSeeder::class);
});

it('lists profile templates with the pinned snake_case shape', function (): void {
    $response = $this->getJson('/api/photon-profiles/v1/profile-templates');

    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [
            ['slug', 'locale', 'family_slug', 'color_scheme_slug', 'design_preset_slug', 'name', 'summary', 'structure', 'position'],
        ],
    ]);

    $slugs = collect($response->json('data'))->pluck('slug')->unique()->values()->all();
    expect($slugs)->toContain('aurora-current-template', 'init-landing-template');
});

it('returns an empty array on an un-seeded database', function (): void {
    ProfileTemplate::query()->delete();

    expect($this->getJson('/api/photon-profiles/v1/profile-templates')->assertOk()->json())
        ->toBe(['data' => []]);
});

it('lists template families, color schemes, and design presets', function (): void {
    foreach (['template-families', 'color-schemes', 'design-presets'] as $segment) {
        $payload = $this->getJson("/api/photon-profiles/v1/{$segment}")->assertOk()->json('data');
        expect($payload)->not->toBeEmpty();
    }
});

it('shows a single template by slug and prefers the requested locale', function (): void {
    $en = $this->getJson('/api/photon-profiles/v1/profile-templates/aurora-current-template?locale=en')
        ->assertOk()->json('data');
    $ru = $this->getJson('/api/photon-profiles/v1/profile-templates/aurora-current-template?locale=ru')
        ->assertOk()->json('data');

    expect($en['name'])->toBe('Aurora Current Template');
    expect($ru['name'])->toBe('Шаблон Aurora Current');
});

it('returns 404 for an unknown template slug', function (): void {
    $this->getJson('/api/photon-profiles/v1/profile-templates/does-not-exist')
        ->assertNotFound();
});

it('falls back to wildcard rows for unsupported locales', function (): void {
    ProfileTemplate::query()->create([
        'slug' => 'global-template',
        'locale' => '*',
        'family_slug' => null,
        'color_scheme_slug' => null,
        'design_preset_slug' => null,
        'name' => 'Global Template',
        'summary' => null,
        'structure' => ['snapshotRef' => 'global'],
        'copy' => null,
        'meta' => null,
        'position' => 99,
    ]);

    $payload = $this->getJson('/api/photon-profiles/v1/profile-templates?locale=kz')
        ->assertOk()
        ->json('data');

    $slugs = collect($payload)->pluck('slug')->all();
    expect($slugs)->toContain('global-template');
});

it('exposes ordered, locale-filtered collections via the registry', function (): void {
    $registry = app(PhotonProfileTemplateRegistry::class);

    $familyPositions = $registry->families()->pluck('position')->all();
    expect($familyPositions)->toBe(collect($familyPositions)->sort()->values()->all());

    expect($registry->template('aurora-current-template', 'ru')?->name)
        ->toBe('Шаблон Aurora Current');

    expect($registry->templates('en')->every(fn (ProfileTemplate $t) => in_array($t->locale, ['en', '*'], true)))
        ->toBeTrue();
});

it('seeder is idempotent across repeated runs', function (): void {
    $beforeFamilies = ProfileTemplateFamily::query()->count();
    $beforeSchemes = ProfileColorScheme::query()->count();
    $beforePresets = ProfileDesignPreset::query()->count();
    $beforeTemplates = ProfileTemplate::query()->count();

    $this->seed(PhotonProfileTemplateSeeder::class);
    $this->seed(PhotonProfileTemplateSeeder::class);

    expect(ProfileTemplateFamily::query()->count())->toBe($beforeFamilies);
    expect(ProfileColorScheme::query()->count())->toBe($beforeSchemes);
    expect(ProfileDesignPreset::query()->count())->toBe($beforePresets);
    expect(ProfileTemplate::query()->count())->toBe($beforeTemplates);
});

it('seeder honours photon.profile_templates.seed_path overrides', function (): void {
    $overridePath = tempnam(sys_get_temp_dir(), 'photon-profile-templates-pkg-');
    file_put_contents(
        $overridePath,
        "<?php\nreturn ['families' => [['slug' => 'extension-family', 'name' => 'Extension Family', 'summary' => 'Custom', 'meta' => null, 'position' => 999]]];\n",
    );

    config()->set('photon.profile_templates.seed_path', $overridePath);

    $this->seed(PhotonProfileTemplateSeeder::class);

    expect(ProfileTemplateFamily::query()->where('slug', 'extension-family')->exists())->toBeTrue();

    @unlink($overridePath);
});
