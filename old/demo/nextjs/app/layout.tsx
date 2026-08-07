import type { Metadata } from "next";
import { JetBrains_Mono, Manrope } from "next/font/google";
import { getLocale } from "next-intl/server";
import "./globals.css";

const displayFont = Manrope({
	subsets: ["latin"],
	variable: "--font-display",
});

const monoFont = JetBrains_Mono({
	subsets: ["latin"],
	variable: "--font-mono-ui",
});

export const metadata: Metadata = {
	title: "Photon",
	description:
		"Package-first website editing framework with live preview, content mode, builder mode and backend persistence.",
};

export default async function RootLayout({
	children,
}: Readonly<{
	children: React.ReactNode;
}>) {
	const locale = await getLocale();

	return (
		<html lang={locale} suppressHydrationWarning>
			<body
				className={`${displayFont.variable} ${monoFont.variable} antialiased`}
				style={{ fontWeight: 400 }}
			>
				{children}
			</body>
		</html>
	);
}
