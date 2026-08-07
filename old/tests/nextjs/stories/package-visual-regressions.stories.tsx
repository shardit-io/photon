import {
	InitStatusPill,
	InitStatWidget,
	InitTestimonialCard,
} from "@init/photon-base-kit";
import {
	type MarketingDemoDesignPreset,
	marketingDemoDesignPresets,
} from "@init/photon-base-kit/themes";
import {
	Breadcrumbs,
	Counter,
	Tabs,
	TabsContent,
	TabsList,
	TabsTrigger,
} from "@init/ui";
import type { Meta, StoryObj } from "@storybook/nextjs-vite";
import type { CSSProperties } from "react";

type PhotonSurfaceStyle = CSSProperties &
	Record<`--photon-site-${string}`, string>;

const surfaceStyle = (
	preset: MarketingDemoDesignPreset,
): PhotonSurfaceStyle => ({
	"--photon-site-background":
		preset.appearance === "dark" ? "#081321" : "#f8f3ed",
	"--photon-site-surface": preset.appearance === "dark" ? "#0f1b2d" : "#fffdf9",
	"--photon-site-text": preset.appearance === "dark" ? "#f8fbff" : "#211916",
	"--photon-site-muted-text":
		preset.appearance === "dark" ? "#9fb2c7" : "#6b5f59",
	"--photon-site-accent": preset.appearance === "dark" ? "#67e8f9" : "#dc1f2f",
	"--photon-site-border": preset.appearance === "dark" ? "#1e3a4d" : "#e6ddd4",
	backgroundColor: "var(--photon-site-background)",
	color: "var(--photon-site-text)",
});

const PackageVisualMatrix = () => (
	<div className="grid gap-6 bg-slate-100 p-6">
		{marketingDemoDesignPresets.map((preset) => (
			<section
				key={preset.id}
				className="grid gap-5 rounded-lg border p-5"
				data-testid={`theme-${preset.id}`}
				style={surfaceStyle(preset)}
			>
				<div className="flex flex-wrap items-center justify-between gap-3">
					<div>
						<h2 className="text-xl font-semibold text-[var(--photon-site-text)]">
							{preset.label}
						</h2>
						<p className="text-sm text-[var(--photon-site-muted-text)]">
							{preset.description}
						</p>
					</div>
					<InitStatusPill>Theme ready</InitStatusPill>
				</div>

				<Breadcrumbs
					items={[
						{ label: "Workspace", href: "/en/photon-admin" },
						{ label: "Theme", href: "/en/photon-admin/theme" },
						{ label: preset.label, current: true },
					]}
				/>

				<div className="grid gap-4 md:grid-cols-[minmax(0,1fr)_220px]">
					<Tabs defaultValue="builder">
						<TabsList>
							<TabsTrigger value="builder">Builder</TabsTrigger>
							<TabsTrigger value="preview">Preview</TabsTrigger>
						</TabsList>
						<TabsContent value="builder">
							<InitTestimonialCard
								profile={
									<div className="text-sm font-medium text-[var(--photon-site-text)]">
										Photon QA - Regression Suite
									</div>
								}
								quote="The state layer, route contracts, and real browser checks cover the high-risk frontend paths."
							/>
						</TabsContent>
						<TabsContent value="preview">
							<InitTestimonialCard
								profile={
									<div className="text-sm font-medium text-[var(--photon-site-text)]">
										Public Runtime - Thin Bundle
									</div>
								}
								quote="Public pages keep admin-only code out of the client payload."
							/>
						</TabsContent>
					</Tabs>

					<div className="grid gap-3">
						<InitStatWidget
							atLeastLg={false}
							label="Covered APIs"
							value={31}
							suffix="+"
						/>
						<Counter
							defaultValue={2}
							min={0}
							max={8}
							decrementLabel="Decrease profiles"
							incrementLabel="Increase profiles"
							valueLabel="Profiles"
						/>
					</div>
				</div>
			</section>
		))}
	</div>
);

const meta = {
	title: "Test Stand/Package Visual Matrix",
	component: PackageVisualMatrix,
	parameters: {
		layout: "fullscreen",
	},
} satisfies Meta<typeof PackageVisualMatrix>;

export default meta;

type Story = StoryObj<typeof meta>;

export const Themes: Story = {};
