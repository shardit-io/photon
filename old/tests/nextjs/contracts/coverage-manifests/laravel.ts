import type { CoverageRow } from "./types";

export const laravelCoverageRows: CoverageRow[] = [
	{
		id: "laravel:api:photon-pages",
		kind: "laravel",
		source: "pkg/php/photon-foundation/photon/routes/api.php",
		test: "laravel/tests/Feature/Photon/PagesAndPublicationIntegrationTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:profile-workspace",
		kind: "laravel",
		source: "pkg/php/photon-foundation/photon/routes/profiles.php",
		test: "laravel/tests/Feature/Photon/ProfileWorkspaceApiTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:page-studio",
		kind: "laravel",
		source: "pkg/php/photon-foundation/photon/routes/page-studio-api.php",
		test: "laravel/tests/Feature/Photon/PageStudioApiTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:auth",
		kind: "laravel",
		source: "pkg/php/auth/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:catalog-search",
		kind: "laravel",
		source: "pkg/php/commerce-foundation/commerce-catalog/routes/api.php",
		test: "laravel/tests/Feature/Commerce/CatalogSearchTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:commerce-cart",
		kind: "laravel",
		source: "pkg/php/commerce-foundation/commerce-cart/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:commerce-order",
		kind: "laravel",
		source: "pkg/php/commerce-foundation/commerce-order/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:commerce-stock",
		kind: "laravel",
		source: "pkg/php/commerce-foundation/commerce-stock/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:temporary-uploads",
		kind: "laravel",
		source:
			"pkg/php/infra/spatie-medialibrary-temporary-uploads/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:parties",
		kind: "laravel",
		source: "pkg/php/parties-foundation/parties/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:publication",
		kind: "laravel",
		source: "pkg/php/publication-foundation/publication/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:publication-studio",
		kind: "laravel",
		source: "pkg/php/publication-foundation/publication/routes/studio-api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:seo",
		kind: "laravel",
		source: "pkg/php/seo/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:api:taxonomy",
		kind: "laravel",
		source: "pkg/php/taxonomy-foundation/taxonomy/routes/api.php",
		test: "laravel/tests/Feature/PackageApiRoutesTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:testing:reset-database",
		kind: "laravel",
		source: "laravel/routes/web.php",
		test: "laravel/tests/Feature/TestingEndpointsTest.php",
		mode: "real-flow",
	},
	{
		id: "laravel:testing:profile-merge-strategies",
		kind: "laravel",
		source: "laravel/routes/web.php",
		test: "tests-real/profile/profile-merge-strategies.integration.spec.ts",
		mode: "real-flow",
	},
];

export const laravelRouteExclusions = [
	{
		packageName: "init/skeleton",
		source: "pkg/php/.skeleton/routes/api.php",
		reason:
			"Skeleton is present as a path repository template for package authors, but composer.local.json does not require it and the Laravel test app does not mount /api/skeleton/test.",
	},
	{
		packageName: "init/parties-listing",
		source: "pkg/php/parties-foundation/parties-listing/routes/api.php",
		reason:
			"Path repository is available for local development, but composer.local.json does not require it in this Laravel test app; php artisan route:list does not mount /api/party-listings/v1.",
	},
] as const;
