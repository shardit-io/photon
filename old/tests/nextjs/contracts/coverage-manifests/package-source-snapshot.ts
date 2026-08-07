export type PackageSourceSnapshot = {
	name: string;
	source: string;
	sha256: string;
};

export type PhpRouteSourceSnapshot = PackageSourceSnapshot & {
	activeRoutes: boolean;
};

export const npmPackageSourceSnapshot: PackageSourceSnapshot[] = [
	{
		name: "@init/auth",
		source: "pkg/npm/auth-foundation/auth/package.json",
		sha256: "8adba2fade7b5f7fc91646ac2046075d242922f2579a79f6b00f28a2446416e6",
	},
	{
		name: "@init/auth-photon",
		source: "pkg/npm/auth-foundation/auth-photon/package.json",
		sha256: "5569a33cc844871e75440a8eaa8dff0f7d575d9f8f069d5c083b72bc083aeb74",
	},
	{
		name: "@init/auth-ui",
		source: "pkg/npm/auth-foundation/auth-ui/package.json",
		sha256: "af85cda5d7b4460553c6a7f68c5b83ba35d53b6b7c0f91000091157feafd7843",
	},
	{
		name: "@init/commerce",
		source: "pkg/npm/commerce-foundation/commerce/package.json",
		sha256: "6ad75391927253166c9c4dad0a72539b29cea4c5803a359c311342205695bbda",
	},
	{
		name: "@init/commerce-photon",
		source: "pkg/npm/commerce-foundation/commerce-photon/package.json",
		sha256: "9b824e23a81c2d38806771580ef3fed5213a008d0a88ee5f0378cbe957b6581e",
	},
	{
		name: "@init/commerce-profile-templates",
		source:
			"pkg/npm/commerce-foundation/commerce-profile-templates/package.json",
		sha256: "5eaf3c0d60517f03f88389267c9ae292492e9a50c9b2664913141f42648c36ab",
	},
	{
		name: "@init/next-data-flow",
		source: "pkg/npm/next-data-flow/package.json",
		sha256: "1f72f2a1a9f0755939dbaccb7ff19db7fc96816b536875625ea5c92b687dd400",
	},
	{
		name: "@init/photon",
		source: "pkg/npm/photon-foundation/photon/package.json",
		sha256: "242fbd074eda335cbe07cd1801cd3c61ab0b1490b33a782ee75804ca24638ace",
	},
	{
		name: "@init/photon-base-kit",
		source: "pkg/npm/photon-foundation/photon-base-kit/package.json",
		sha256: "411c2f6f4180ba28a2cf51570127208450e8f56222f1a5ccef64acbac4fd091c",
	},
	{
		name: "@init/photon-marketplaces-kit",
		source:
			"pkg/npm/marketplaces-foundation/photon-marketplaces-kit/package.json",
		sha256: "68743f8fdfae997d33f216db39f87e646841ced721076d83a75d50bf1ee36c3f",
	},
	{
		name: "@init/photon-nextjs",
		source: "pkg/npm/photon-foundation/photon-nextjs/package.json",
		sha256: "f4ac16eb9b59c93804fc0dfbe5c9536f1f0372de178a165d6286461895b6d4c1",
	},
	{
		name: "@init/publication",
		source: "pkg/npm/publication-foundation/publication/package.json",
		sha256: "066950c41347b35b75e62c2fc5f89d587e41042e6ba84df0c6ea35c0f7520995",
	},
	{
		name: "@init/publication-photon",
		source: "pkg/npm/publication-foundation/publication-photon/package.json",
		sha256: "d06d65421aee16594998393838a8420b220aadd722d51ff6950a158a464d1fac",
	},
	{
		name: "@init/seo",
		source: "pkg/npm/seo/package.json",
		sha256: "d415103abd4167446a9c8e85fa323b39355bc3adf60a8d6f6a14b4722ae188f2",
	},
	{
		name: "@init/seo-photon",
		source: "pkg/npm/seo-photon/package.json",
		sha256: "46390f5c7fa05c98c513563c880662085db91762e5d7b17334085c1f4bef53c7",
	},
	{
		name: "@init/settings-photon",
		source: "pkg/npm/settings-foundation/settings-photon/package.json",
		sha256: "9cd5007216b7c79a8b84917746041aa2ce07ab877c8e711800723386b7b821c9",
	},
	{
		name: "@init/ui",
		source: "pkg/npm/ui-foundation/ui/package.json",
		sha256: "3d30256923ccbc1fe5f035153f2702bb2783f2c532363e3a84b507ca9d31dc4d",
	},
];

export const phpPackageRouteSourceSnapshot: PhpRouteSourceSnapshot[] = [
	{
		name: "init/auth",
		source: "pkg/php/auth/routes/api.php",
		sha256: "a3ec0a555cc2d57321ef559160bfadb4353d50d410c7d4076174b1a4ad1f3966",
		activeRoutes: true,
	},
	{
		name: "init/auth",
		source: "pkg/php/auth/routes/web.php",
		sha256: "028aefc9e755af16934417e7a965d2f1ea218eccda431621c6d96f5181733377",
		activeRoutes: false,
	},
	{
		name: "init/commerce-cart",
		source: "pkg/php/commerce-foundation/commerce-cart/routes/api.php",
		sha256: "91e6e9ce1f674855e24186ee139d61de1c1eff3d1df83f015e566279ad129265",
		activeRoutes: true,
	},
	{
		name: "init/commerce-catalog",
		source: "pkg/php/commerce-foundation/commerce-catalog/routes/api.php",
		sha256: "8b4c7632cedcf08533ff319bd31af775c2308e23914b242f0ae6ae1669dea4fd",
		activeRoutes: true,
	},
	{
		name: "init/commerce-order",
		source: "pkg/php/commerce-foundation/commerce-order/routes/api.php",
		sha256: "62eea4215f0c94266abad11c5c617cbb6ced7ad10d4598ec04ea7f7a49365616",
		activeRoutes: true,
	},
	{
		name: "init/commerce-stock",
		source: "pkg/php/commerce-foundation/commerce-stock/routes/api.php",
		sha256: "0ca28c8ca67d6e9f8cd7155533e1d6c96f97059ba0153bc9b69882aefb146cb0",
		activeRoutes: true,
	},
	{
		name: "init/parties",
		source: "pkg/php/parties-foundation/parties/routes/api.php",
		sha256: "3b752a27db049613f6af8044ada487753e86e1f695fb808cf8fb9ff3f322cc6c",
		activeRoutes: true,
	},
	{
		name: "init/parties-listing",
		source: "pkg/php/parties-foundation/parties-listing/routes/api.php",
		sha256: "b8de2a3ec34b03a1db1602e6e58161ecaf184908a6457e5f0be2ad607e0698d0",
		activeRoutes: true,
	},
	{
		name: "init/parties-membership",
		source: "pkg/php/parties-foundation/parties-membership/routes/api.php",
		sha256: "93b6cf9b62ca06495a97fc2b3d735dc2a7d00c69852183fe0284c73b12aa55c0",
		activeRoutes: false,
	},
	{
		name: "init/photon",
		source: "pkg/php/photon-foundation/photon/routes/api.php",
		sha256: "6cdbc59f14586ca0dd9ed3c65031f1c5c598a2dd5fcd02ad061a3fe070d24d7a",
		activeRoutes: true,
	},
	{
		name: "init/photon",
		source: "pkg/php/photon-foundation/photon/routes/page-studio-api.php",
		sha256: "29dc1d9f7cb88c322b378293d3490a1caffaf9769602ee2b7575c02011f3a3ae",
		activeRoutes: true,
	},
	{
		name: "init/photon",
		source: "pkg/php/photon-foundation/photon/routes/profiles.php",
		sha256: "582e22461a5bf94d6e49ffa4f85ec5bfb8c1a430df9b5bfeb0d79bd92b937257",
		activeRoutes: true,
	},
	{
		name: "init/publication",
		source: "pkg/php/publication-foundation/publication/routes/api.php",
		sha256: "5775b9b17ab3078bed4318bb2b25a8d07a4daab3108b5c1fba53436384bf7431",
		activeRoutes: true,
	},
	{
		name: "init/publication",
		source: "pkg/php/publication-foundation/publication/routes/studio-api.php",
		sha256: "4bf677f9a421745b94bf54b260b5c73a694106a90596dfaba5fe2678bddae387",
		activeRoutes: true,
	},
	{
		name: "init/seo",
		source: "pkg/php/seo/routes/api.php",
		sha256: "52333a67dfaaabb9baf454c6bb4d07d12a22d0fdeff05b64de2dfcd32c058225",
		activeRoutes: true,
	},
	{
		name: "init/skeleton",
		source: "pkg/php/.skeleton/routes/api.php",
		sha256: "a115d95719e154d1161a5629e38996cb25b0cf1d7abde57fc581f36af9b19d2c",
		activeRoutes: true,
	},
	{
		name: "init/spatie-medialibrary-temporary-uploads",
		source:
			"pkg/php/infra/spatie-medialibrary-temporary-uploads/routes/api.php",
		sha256: "b2c65ed5cf4ef729154d7e1ec85eff87e922bd03984deb9c1ca281b595c88ef0",
		activeRoutes: true,
	},
	{
		name: "init/taxonomy",
		source: "pkg/php/taxonomy-foundation/taxonomy/routes/api.php",
		sha256: "1b28b01d10014ad44e78fb8a2d2e6b24fabc02f0180588c9f853f51ee795ba1e",
		activeRoutes: true,
	},
];
