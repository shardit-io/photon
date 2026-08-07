import {
	clonePhotonValue,
	type PhotonBlock,
	type PhotonDocument,
} from "@init/photon/server";
import {
	createBaseStarterProfileTree,
	type MarketingDemoLocale,
} from "@init/photon-base-kit/documents";
import type { PhotonSdkProfileStarterSource } from "@init/photon-nextjs/server";
import { PROJECT_DEMO_PRESET_ID, PROJECT_DEMO_TEMPLATE_ID } from "./catalog";
import { createProjectDemoSiteDesign } from "./theme";

type DemoProfileTree = ReturnType<typeof createBaseStarterProfileTree>;

const createProjectStoryCalloutBlock = (
	locale: MarketingDemoLocale,
): PhotonBlock => ({
	id: "project-story-callout",
	module: "project-demo",
	type: "project-story-callout",
	props: {
		eyebrow: locale === "ru" ? "Блок из проекта" : "Project-owned block",
		title:
			locale === "ru"
				? "Это app-level пример своего блока и своей темы"
				: "This is an app-level example of a custom block and custom theme",
		body:
			locale === "ru"
				? "Если блоку нет смысла жить в foundation package, его можно оставить прямо в nextjs и зарегистрировать в локальном runtime."
				: "If a block is specific to this product and does not belong in foundation, keep it inside nextjs and register it in the local runtime.",
		note:
			locale === "ru"
				? "Здесь же можно собрать свой стартовый профиль и свой site design без правок shared base kit."
				: "The same place can define a local starter profile and a local site design without editing the shared base kit.",
		primaryCtaLabel:
			locale === "ru" ? "Локальный app preset" : "Local app preset",
		primaryCtaHref: "#project-demo",
		tone: "peach",
	},
});

const createProjectDemoDocument = (
	locale: MarketingDemoLocale,
): PhotonDocument => {
	const baseTree = createBaseStarterProfileTree(locale, {
		type: "preset",
		sourceId: "init-landing",
	}) as DemoProfileTree;
	const baseDocument = clonePhotonValue(
		baseTree.pages.home.document,
	) as PhotonDocument;

	return {
		...baseDocument,
		name: locale === "ru" ? "Project Demo" : "Project Demo",
		updatedAt: "2026-04-15T00:00:00.000Z",
		blocks: [createProjectStoryCalloutBlock(locale), ...baseDocument.blocks],
	};
};

const createProjectDemoTree = (
	locale: MarketingDemoLocale,
): DemoProfileTree => {
	const baseTree = clonePhotonValue(
		createBaseStarterProfileTree(locale, {
			type: "preset",
			sourceId: "init-landing",
		}) as DemoProfileTree,
	) as DemoProfileTree;
	const document = createProjectDemoDocument(locale);

	baseTree.pages.home.document = document;
	baseTree.pages.home.settings.page.name = document.name;
	baseTree.site.settings = {
		...baseTree.site.settings,
		design: createProjectDemoSiteDesign(),
	};
	baseTree.seo.site.title = document.name;
	baseTree.meta = {
		...baseTree.meta,
		source: "nextjs-project-demo",
	};

	return baseTree;
};

// Adapter accepts the framework's wide locale type and coerces locally so
// the function is assignable to PhotonSdkStarterProfileTreeFactory. The
// upcoming locale-collapse sweep will replace this coercion with the
// shared coerceInterfaceLocale primitive.
const toMarketingDemoLocale = (locale: string): MarketingDemoLocale =>
	locale === "ru" ? "ru" : "en";

export const createProjectDemoStarterProfileTree = (
	locale: string,
	source: PhotonSdkProfileStarterSource,
) => {
	const resolvedLocale = toMarketingDemoLocale(locale);

	if (source.type === "preset" && source.sourceId === PROJECT_DEMO_PRESET_ID) {
		return createProjectDemoTree(resolvedLocale);
	}

	if (
		source.type === "template" &&
		source.sourceId === PROJECT_DEMO_TEMPLATE_ID
	) {
		return createProjectDemoTree(resolvedLocale);
	}

	return createBaseStarterProfileTree(resolvedLocale, source);
};
