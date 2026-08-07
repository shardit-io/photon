<?php

namespace Init\Photon\Profiles\ProfileTemplates\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PhotonProfileTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $this->upsert('photon_profile_template_families', $this->families(), ['slug'], $now);
        $this->upsert('photon_profile_color_schemes', $this->colorSchemes(), ['slug'], $now);
        $this->upsert('photon_profile_design_presets', $this->designPresets(), ['slug'], $now);
        $this->upsert('photon_profile_templates', $this->templates(), ['slug', 'locale'], $now);

        $custom = (string) config('photon.profile_templates.seed_path');
        if ($custom !== '' && is_file($custom)) {
            $loaded = require $custom;
            if (is_array($loaded)) {
                $tableMap = [
                    'families' => ['photon_profile_template_families', ['slug']],
                    'color_schemes' => ['photon_profile_color_schemes', ['slug']],
                    'design_presets' => ['photon_profile_design_presets', ['slug']],
                    'templates' => ['photon_profile_templates', ['slug', 'locale']],
                ];

                foreach ($tableMap as $bucket => [$table, $unique]) {
                    if (! isset($loaded[$bucket]) || ! is_array($loaded[$bucket])) {
                        continue;
                    }
                    $this->upsert($table, $loaded[$bucket], $unique, $now);
                }
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $uniqueBy
     */
    private function upsert(string $table, array $rows, array $uniqueBy, Carbon $now): void
    {
        if ($rows === []) {
            return;
        }

        foreach ($rows as $row) {
            $row = $this->normalize($row, $now);

            $where = [];
            foreach ($uniqueBy as $key) {
                $where[$key] = $row[$key] ?? null;
            }

            $existing = DB::table($table)->where($where)->first();
            if ($existing !== null) {
                DB::table($table)->where($where)->update([
                    ...$row,
                    'updated_at' => $now,
                ]);

                continue;
            }

            DB::table($table)->insert([
                ...$row,
                'id' => (string) Str::uuid(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalize(array $row, Carbon $now): array
    {
        foreach (['meta', 'tokens', 'structure', 'copy'] as $jsonKey) {
            if (array_key_exists($jsonKey, $row) && ! is_string($row[$jsonKey])) {
                $row[$jsonKey] = $row[$jsonKey] === null
                    ? null
                    : json_encode($row[$jsonKey], JSON_UNESCAPED_UNICODE);
            }
        }

        $row['position'] = (int) ($row['position'] ?? 0);

        return $row;
    }

    /**
     * Families mirror the design-preset identities defined in
     * pkg/npm/photon-foundation/photon/src/modules/system/site/site-design-presets.ts —
     * each canonical site design preset is its own template family in the catalog.
     *
     * @return array<int, array<string, mixed>>
     */
    private function families(): array
    {
        return [
            [
                'slug' => 'aurora-current',
                'name' => 'Aurora Current',
                'summary' => 'The default Aurora glossy dark builder presentation family.',
                'meta' => ['appearance' => 'dark'],
                'position' => 10,
            ],
            [
                'slug' => 'init-landing',
                'name' => 'Init Landing',
                'summary' => 'Frameless warm commercial landing family matching the Init public site rhythm.',
                'meta' => ['appearance' => 'light'],
                'position' => 20,
            ],
        ];
    }

    /**
     * Verbatim port of `photonSiteColorSchemes` from
     * pkg/npm/photon-foundation/photon/src/modules/system/site/site-color-schemes.ts.
     * Five canonical color schemes; identifiers must match the TS source-of-truth ids
     * so that recommendedColorSchemeId references on the design-preset side resolve.
     *
     * @return array<int, array<string, mixed>>
     */
    private function colorSchemes(): array
    {
        return [
            [
                'slug' => 'midnight-aqua',
                'name' => 'Midnight Aqua',
                'tokens' => [
                    'appearance' => 'dark',
                    'description' => 'Deep navy surfaces with crisp white type and a bright aqua accent.',
                    'colorTokens' => [
                        'backgroundColor' => '#081321',
                        'surfaceColor' => '#0f1b2d',
                        'textColor' => '#f8fbff',
                        'mutedTextColor' => '#94a3b8',
                        'accentColor' => '#14b8a6',
                        'borderColor' => 'rgba(148, 163, 184, 0.18)',
                    ],
                ],
                'meta' => null,
                'position' => 10,
            ],
            [
                'slug' => 'ember-noir',
                'name' => 'Ember Noir',
                'tokens' => [
                    'appearance' => 'dark',
                    'description' => 'Warm charcoal foundations with copper accents for dramatic storytelling.',
                    'colorTokens' => [
                        'backgroundColor' => '#140d0b',
                        'surfaceColor' => '#211613',
                        'textColor' => '#fff7f2',
                        'mutedTextColor' => '#d6b5a2',
                        'accentColor' => '#f97316',
                        'borderColor' => 'rgba(249, 115, 22, 0.2)',
                    ],
                ],
                'meta' => null,
                'position' => 20,
            ],
            [
                'slug' => 'neon-orchid',
                'name' => 'Neon Orchid',
                'tokens' => [
                    'appearance' => 'dark',
                    'description' => 'Inky violet foundations with electric pink highlights and cool supporting text.',
                    'colorTokens' => [
                        'backgroundColor' => '#110a1d',
                        'surfaceColor' => '#1b102c',
                        'textColor' => '#f7f1ff',
                        'mutedTextColor' => '#b6a6d6',
                        'accentColor' => '#f472b6',
                        'borderColor' => 'rgba(167, 139, 250, 0.22)',
                    ],
                ],
                'meta' => null,
                'position' => 30,
            ],
            [
                'slug' => 'citrus-punch',
                'name' => 'Citrus Punch',
                'tokens' => [
                    'appearance' => 'light',
                    'description' => 'Sunlit neutrals with energetic coral accents for product-forward layouts.',
                    'colorTokens' => [
                        'backgroundColor' => '#fff9f2',
                        'surfaceColor' => '#fffdf8',
                        'textColor' => '#1f2937',
                        'mutedTextColor' => '#7c6f64',
                        'accentColor' => '#f97316',
                        'borderColor' => '#f3ddcb',
                    ],
                ],
                'meta' => null,
                'position' => 40,
            ],
            [
                'slug' => 'mint-ledger',
                'name' => 'Mint Ledger',
                'tokens' => [
                    'appearance' => 'light',
                    'description' => 'Soft mint highlights with grounded slate copy for calm, data-friendly surfaces.',
                    'colorTokens' => [
                        'backgroundColor' => '#f4fbf8',
                        'surfaceColor' => '#ffffff',
                        'textColor' => '#102a28',
                        'mutedTextColor' => '#5d7c78',
                        'accentColor' => '#0f766e',
                        'borderColor' => '#d2ebe5',
                    ],
                ],
                'meta' => null,
                'position' => 50,
            ],
        ];
    }

    /**
     * Verbatim port of `photonSiteDesignPresets` from
     * pkg/npm/photon-foundation/photon/src/modules/system/site/site-design-presets.ts.
     * Design tokens, component variants, and recommendedColorSchemeId match the TS
     * source-of-truth byte for byte (except where PHP cannot represent JS-only constructs,
     * in which case the JSON serialisation is faithful).
     *
     * @return array<int, array<string, mixed>>
     */
    private function designPresets(): array
    {
        $marketingDemoVariantsDefault = $this->createMarketingDemoComponentVariants('default');
        $marketingDemoVariantsAir = $this->createMarketingDemoComponentVariants('air');

        return [
            [
                'slug' => 'aurora-current',
                'name' => 'Aurora Current',
                'tokens' => [
                    'appearance' => 'dark',
                    'description' => 'The current shipped look: glossy dark surfaces, roomy spacing, and display-led typography.',
                    'recommendedColorSchemeId' => 'midnight-aqua',
                    'designTokens' => [
                        'bodyFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
                        'headingFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
                        'siteMaxWidth' => '1280px',
                        'pageGutter' => '24px',
                        'sectionGap' => '32px',
                        'radius' => '24px',
                        'headerOffset' => '0px',
                    ],
                    'componentVariants' => [
                        'siteShell' => 'aurora',
                        'hero' => 'aurora',
                        'featureGrid' => 'aurora',
                        'testimonials' => 'aurora',
                        'cta' => 'aurora',
                        ...$marketingDemoVariantsDefault,
                    ],
                ],
                'meta' => null,
                'position' => 10,
            ],
            [
                'slug' => 'init-landing',
                'name' => 'Init Landing',
                'tokens' => [
                    'appearance' => 'light',
                    'description' => 'A frameless warm landing layout matching the Init website hero, section rhythm, and neutral-first commercial presentation.',
                    'designTokens' => [
                        'bodyFontFamily' => "var(--font-body, 'Geist', ui-sans-serif), system-ui, sans-serif",
                        'headingFontFamily' => "var(--font-body, 'Geist', ui-sans-serif), system-ui, sans-serif",
                        'backgroundColor' => '#f8f3ed',
                        'surfaceColor' => '#fffdf9',
                        'textColor' => '#211916',
                        'mutedTextColor' => '#6b5f59',
                        'accentColor' => '#dc1f2f',
                        'borderColor' => '#e6ddd4',
                        'siteMaxWidth' => '1280px',
                        'pageGutter' => '24px',
                        'sectionGap' => '0px',
                        'radius' => '0px',
                        'headerOffset' => '0px',
                    ],
                    'componentVariants' => [
                        'siteShell' => 'editorial',
                        'hero' => 'editorial',
                        'featureGrid' => 'stacked',
                        'testimonials' => 'quotes',
                        'cta' => 'ribbon',
                        ...$marketingDemoVariantsAir,
                    ],
                ],
                'meta' => null,
                'position' => 20,
            ],
        ];
    }

    /**
     * Verbatim port of `marketingDemoDesignTemplateCatalog` from
     * pkg/npm/photon-foundation/photon-base-kit/src/documents.ts (line 779-808).
     * Each entry is materialised once for both en and ru locales because the
     * TS catalog supplies labelRu alongside the canonical English label.
     *
     * @return array<int, array<string, mixed>>
     */
    private function templates(): array
    {
        $entries = [
            [
                'slug' => 'aurora-current-template',
                'family_slug' => 'aurora-current',
                'color_scheme_slug' => 'midnight-aqua',
                'design_preset_slug' => 'aurora-current',
                'name' => 'Aurora Current Template',
                'name_ru' => 'Шаблон Aurora Current',
                'summary' => 'The default aurora showcase blueprint with the current glossy builder presentation.',
                'structure' => [
                    'snapshotRef' => 'marketing-demo-template/aurora-current',
                    'previewRoute' => '/template/aurora-current',
                    'starterRecipe' => ['type' => 'marketing-home-profile'],
                ],
                'position' => 10,
            ],
            [
                'slug' => 'init-landing-template',
                'family_slug' => 'init-landing',
                'color_scheme_slug' => null,
                'design_preset_slug' => 'init-landing',
                'name' => 'Init Landing Template',
                'name_ru' => 'Шаблон Init Landing',
                'summary' => 'A warm commercial landing blueprint matching the Init public landing shell and section rhythm.',
                'structure' => [
                    'snapshotRef' => 'marketing-demo-template/init-landing',
                    'previewRoute' => '/template/init-landing',
                    'starterRecipe' => ['type' => 'marketing-home-profile'],
                ],
                'position' => 20,
            ],
        ];

        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = [
                'slug' => $entry['slug'],
                'locale' => 'en',
                'family_slug' => $entry['family_slug'],
                'color_scheme_slug' => $entry['color_scheme_slug'],
                'design_preset_slug' => $entry['design_preset_slug'],
                'name' => $entry['name'],
                'summary' => $entry['summary'],
                'structure' => $entry['structure'],
                'copy' => null,
                'meta' => null,
                'position' => $entry['position'],
            ];
            $rows[] = [
                'slug' => $entry['slug'],
                'locale' => 'ru',
                'family_slug' => $entry['family_slug'],
                'color_scheme_slug' => $entry['color_scheme_slug'],
                'design_preset_slug' => $entry['design_preset_slug'],
                'name' => $entry['name_ru'],
                'summary' => $entry['summary'],
                'structure' => $entry['structure'],
                'copy' => null,
                'meta' => null,
                'position' => $entry['position'],
            ];
        }

        return $rows;
    }

    /**
     * Mirrors `createMarketingDemoComponentVariants` from
     * pkg/npm/photon-foundation/photon/src/modules/system/site/site-design-presets.ts.
     *
     * @return array<string, string>
     */
    private function createMarketingDemoComponentVariants(string $variant): array
    {
        $blocks = [
            'hero-spotlight',
            'proof-strip',
            'feature-grid',
            'media-frame',
            'media-gallery',
            'rich-text',
            'publication-spotlight',
            'command-center-cta',
            'marketing-demo/hero-spotlight',
            'marketing-demo/proof-strip',
            'marketing-demo/feature-grid',
            'marketing-demo/media-frame',
            'marketing-demo/media-gallery',
            'marketing-demo/rich-text',
            'marketing-demo/publication-spotlight',
            'marketing-demo/command-center-cta',
        ];

        return array_combine($blocks, array_fill(0, count($blocks), $variant));
    }
}
