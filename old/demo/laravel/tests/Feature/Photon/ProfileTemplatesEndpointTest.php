<?php

use Init\Photon\Profiles\Models\ProfileColorScheme;
use Init\Photon\Profiles\Models\ProfileDesignPreset;
use Init\Photon\Profiles\Models\ProfileTemplate;
use Init\Photon\Profiles\Models\ProfileTemplateFamily;
use Init\Photon\Profiles\ProfileTemplates\Seeders\PhotonProfileTemplateSeeder;

beforeEach(function (): void {
    $this->seed(PhotonProfileTemplateSeeder::class);
});

/**
 * Slugs in this expectation set MUST match the TS source-of-truth in
 * pkg/npm/photon-foundation/photon/src/modules/system/site/{site-color-schemes,site-design-presets}.ts
 * and pkg/npm/photon-foundation/photon-base-kit/src/documents.ts (marketingDemoDesignTemplateCatalog).
 */
const TS_COLOR_SCHEME_SLUGS = ['midnight-aqua', 'ember-noir', 'neon-orchid', 'citrus-punch', 'mint-ledger'];
const TS_DESIGN_PRESET_SLUGS = ['aurora-current', 'init-landing'];
const TS_TEMPLATE_SLUGS = ['aurora-current-template', 'init-landing-template'];

it('lists seeded profile templates', function (): void {
    $response = $this->getJson('/api/photon-profiles/v1/profile-templates');

    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [
            ['slug', 'locale', 'family_slug', 'color_scheme_slug', 'design_preset_slug', 'name', 'structure'],
        ],
    ]);

    expect($response->json('data'))->not->toBeEmpty();
});

it('lists template families, color schemes, and design presets', function (): void {
    expect($this->getJson('/api/photon-profiles/v1/template-families')->assertOk()->json('data'))->not->toBeEmpty();
    expect($this->getJson('/api/photon-profiles/v1/color-schemes')->assertOk()->json('data'))->not->toBeEmpty();
    expect($this->getJson('/api/photon-profiles/v1/design-presets')->assertOk()->json('data'))->not->toBeEmpty();
});

it('shows a single template by slug', function (): void {
    $response = $this->getJson('/api/photon-profiles/v1/profile-templates/aurora-current-template');

    $response->assertOk();
    expect($response->json('data.slug'))->toBe('aurora-current-template');
});

it('returns 404 for unknown template slug', function (): void {
    $this->getJson('/api/photon-profiles/v1/profile-templates/does-not-exist')->assertNotFound();
});

it('seeder is idempotent', function (): void {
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

it('color-scheme catalog matches TS source-of-truth (photonSiteColorSchemes)', function (): void {
    $slugs = ProfileColorScheme::query()->orderBy('position')->pluck('slug')->all();

    expect($slugs)->toBe(TS_COLOR_SCHEME_SLUGS);
});

it('design-preset catalog matches TS source-of-truth (photonSiteDesignPresets)', function (): void {
    $slugs = ProfileDesignPreset::query()->orderBy('position')->pluck('slug')->all();

    expect($slugs)->toBe(TS_DESIGN_PRESET_SLUGS);
});

it('template catalog matches TS source-of-truth (marketingDemoDesignTemplateCatalog)', function (): void {
    $slugs = ProfileTemplate::query()
        ->orderBy('position')
        ->pluck('slug')
        ->unique()
        ->values()
        ->all();

    expect($slugs)->toBe(TS_TEMPLATE_SLUGS);
});

it('templates carry both en and ru locale rows', function (): void {
    $auroraEn = ProfileTemplate::query()->where(['slug' => 'aurora-current-template', 'locale' => 'en'])->first();
    $auroraRu = ProfileTemplate::query()->where(['slug' => 'aurora-current-template', 'locale' => 'ru'])->first();

    expect($auroraEn)->not->toBeNull();
    expect($auroraRu)->not->toBeNull();
    expect($auroraEn->name)->toBe('Aurora Current Template');
    expect($auroraRu->name)->toBe('Шаблон Aurora Current');
});

it('aurora-current preset binds its recommended midnight-aqua color scheme', function (): void {
    $preset = ProfileDesignPreset::query()->where('slug', 'aurora-current')->firstOrFail();

    expect(data_get($preset->tokens, 'recommendedColorSchemeId'))->toBe('midnight-aqua');
    expect(data_get($preset->tokens, 'designTokens.radius'))->toBe('24px');
    expect(data_get($preset->tokens, 'componentVariants.siteShell'))->toBe('aurora');
});

it('midnight-aqua color scheme exposes the canonical token palette', function (): void {
    $scheme = ProfileColorScheme::query()->where('slug', 'midnight-aqua')->firstOrFail();

    expect(data_get($scheme->tokens, 'colorTokens.accentColor'))->toBe('#14b8a6');
    expect(data_get($scheme->tokens, 'colorTokens.backgroundColor'))->toBe('#081321');
});

it('seeder honours photon.profile_templates.seed_path overrides', function (): void {
    $overridePath = tempnam(sys_get_temp_dir(), 'photon-profile-templates-');
    file_put_contents($overridePath, "<?php\nreturn ['families' => [['slug' => 'extension-family', 'name' => 'Extension Family', 'summary' => 'Custom', 'meta' => null, 'position' => 999]]];\n");

    config()->set('photon.profile_templates.seed_path', $overridePath);

    $this->seed(PhotonProfileTemplateSeeder::class);

    $extension = ProfileTemplateFamily::query()->where('slug', 'extension-family')->first();
    expect($extension)->not->toBeNull();

    @unlink($overridePath);
});
