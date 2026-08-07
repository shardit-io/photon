import type { NextConfig } from "next";
import createNextIntlPlugin from "next-intl/plugin";
import packageJson from "./package.json";

const transpilePackages = Object.keys(packageJson.dependencies ?? {}).filter(
	(packageName) => packageName.startsWith("@init/"),
);

const nextConfig: NextConfig = {
	output: "standalone",
	experimental: {
		externalDir: true,
	},
	transpilePackages,
};

const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

export default withNextIntl(nextConfig);
