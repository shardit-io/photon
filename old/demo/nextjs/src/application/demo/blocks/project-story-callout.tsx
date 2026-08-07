"use client";

import {
	createPhotonLocalizedDefault,
	definePhotonBlockDefinition,
	EditableText,
	EditableTextarea,
	type PhotonBlock,
	type PhotonBlockDefinition,
	usePhoton,
	usePhotonStore,
} from "@init/photon";
import { PROJECT_DEMO_BLOCK_VARIANT_KEY } from "../theme";

type ProjectStoryCalloutProps = {
	eyebrow: string;
	title: string;
	body: string;
	note: string;
	primaryCtaLabel: string;
	primaryCtaHref: string;
	tone: "ink" | "peach";
};

const resolveTone = (
	block: PhotonBlock<ProjectStoryCalloutProps>,
	componentVariants: Record<string, string> | undefined,
): "ink" | "peach" => {
	const siteVariant = componentVariants?.[PROJECT_DEMO_BLOCK_VARIANT_KEY];

	if (siteVariant === "ink" || siteVariant === "peach") {
		return siteVariant;
	}

	return block.props.tone;
};

const resolveComponentVariants = (
	design: unknown,
): Record<string, string> | undefined => {
	if (typeof design !== "object" || design === null) {
		return undefined;
	}

	const componentVariants = (design as { componentVariants?: unknown })
		.componentVariants;

	if (typeof componentVariants !== "object" || componentVariants === null) {
		return undefined;
	}

	return componentVariants as Record<string, string>;
};

export const ProjectStoryCalloutBlock = ({
	block,
}: {
	block: PhotonBlock<ProjectStoryCalloutProps>;
}) => {
	const { mode } = usePhoton();
	const componentVariants = usePhotonStore((state) =>
		resolveComponentVariants(state.site.settings.design),
	);
	const tone = resolveTone(block, componentVariants);
	const isInk = tone === "ink";

	return (
		<section
			className="rounded-[32px] border px-6 py-6 shadow-[0_26px_90px_-42px_rgba(42,27,22,0.28)] sm:px-8 sm:py-8"
			style={{
				borderColor: isInk ? "#2f241f" : "var(--photon-site-border)",
				background: isInk ? "#2a1b16" : "var(--photon-site-surface)",
				color: isInk ? "#fff8f1" : "var(--photon-site-text)",
			}}
			data-testid="project-demo-story-callout"
		>
			<div className="max-w-3xl">
				<EditableText
					blockId={block.id}
					path="eyebrow"
					className="text-[11px] uppercase tracking-[0.3em]"
					style={{
						color: isInk
							? "rgba(255,248,241,0.64)"
							: "var(--photon-site-muted-text)",
					}}
				/>
				<EditableText
					blockId={block.id}
					path="title"
					as="h2"
					className="mt-4 block text-balance text-3xl font-semibold tracking-[-0.04em] sm:text-4xl"
				/>
				<EditableTextarea
					blockId={block.id}
					path="body"
					className={`mt-4 max-w-2xl text-base leading-8 ${
						isInk ? "text-[#fff8f1]/85" : "text-[var(--photon-site-muted-text)]"
					}`}
				/>
			</div>

			<div className="mt-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
				<EditableText
					blockId={block.id}
					path="note"
					className="text-sm leading-7"
					style={{
						color: isInk
							? "rgba(255,248,241,0.68)"
							: "var(--photon-site-muted-text)",
					}}
				/>

				<a
					href={block.props.primaryCtaHref}
					onClick={(event) => {
						if (mode !== "preview") {
							event.preventDefault();
						}
					}}
					className="inline-flex items-center justify-center rounded-full px-5 py-3 text-sm font-semibold transition"
					style={{
						background: isInk ? "#fff8f1" : "var(--photon-site-accent)",
						color: isInk ? "#2a1b16" : "#fff8f1",
					}}
				>
					<EditableText
						blockId={block.id}
						path="primaryCtaLabel"
						className="pointer-events-none"
					/>
				</a>
			</div>
		</section>
	);
};

export const projectStoryCalloutDefinition: PhotonBlockDefinition<ProjectStoryCalloutProps> =
	definePhotonBlockDefinition<ProjectStoryCalloutProps>({
		type: "project-story-callout",
		label: "Project Story Callout",
		description:
			"Example app-level block that lives inside nextjs and does not need to be moved into pkg.",
		category: "Project demo",
		family: "standard",
		group: "hero",
		package: "nextjs-app",
		icon: "sparkles",
		component: ProjectStoryCalloutBlock,
		defaults: {
			eyebrow: createPhotonLocalizedDefault({
				en: "Project-owned block",
				ru: "Блок из проекта",
			}),
			title: createPhotonLocalizedDefault({
				en: "Project-specific sections can stay inside nextjs",
				ru: "Специфичные секции проекта могут жить прямо в nextjs",
			}),
			body: createPhotonLocalizedDefault({
				en: "Use pkg for reusable foundation pieces. Keep one-off business sections, launch surfaces and local experiments in the application layer.",
				ru: "Переиспользуемую основу держите в pkg. Разовые бизнес-секции, launch-поверхности и локальные эксперименты можно оставлять на уровне приложения.",
			}),
			note: createPhotonLocalizedDefault({
				en: "This block is registered by the app runtime, not by the shared base kit.",
				ru: "Этот блок регистрируется runtime самого приложения, а не shared base kit.",
			}),
			primaryCtaLabel: createPhotonLocalizedDefault({
				en: "Open local preset",
				ru: "Открыть локальный пресет",
			}),
			primaryCtaHref: "#project-demo",
			tone: "peach",
		},
		fields: [
			{
				path: "eyebrow",
				label: "Eyebrow",
				kind: "text",
				group: "content",
				localization: "localized",
			},
			{
				path: "title",
				label: "Title",
				kind: "text",
				group: "content",
				localization: "localized",
			},
			{
				path: "body",
				label: "Body",
				kind: "textarea",
				group: "content",
				localization: "localized",
			},
			{
				path: "note",
				label: "Note",
				kind: "textarea",
				group: "content",
				localization: "localized",
			},
			{
				path: "primaryCtaLabel",
				label: "Primary CTA label",
				kind: "text",
				group: "content",
				localization: "localized",
			},
			{
				path: "primaryCtaHref",
				label: "Primary CTA href",
				kind: "url",
				group: "content",
				localization: "shared",
			},
			{
				path: "tone",
				label: "Tone",
				kind: "select",
				group: "style",
				localization: "shared",
				options: [
					{ label: "Peach", value: "peach" },
					{ label: "Ink", value: "ink" },
				],
			},
		],
	});
