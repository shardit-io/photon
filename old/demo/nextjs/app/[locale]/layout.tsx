import { Toaster } from "@init/ui";
import { notFound } from "next/navigation";
import { NextIntlClientProvider } from "next-intl";
import { getMessages, setRequestLocale } from "next-intl/server";
import type { ReactNode } from "react";
import { AuthProvider, authRuntimeHooks } from "@/src/application/auth/client";
import { HtmlLocaleSync } from "@/src/i18n/html-locale-sync";
import { routing } from "@/src/i18n/routing";

type LocaleLayoutProps = {
	children: ReactNode;
	params: Promise<{ locale: string }>;
};

export default async function LocaleLayout({
	children,
	params,
}: LocaleLayoutProps) {
	const { locale } = await params;

	if (!routing.locales.includes(locale as (typeof routing.locales)[number])) {
		notFound();
	}

	setRequestLocale(locale);

	const messages = await getMessages();

	return (
		<NextIntlClientProvider key={locale} locale={locale} messages={messages}>
			<HtmlLocaleSync locale={locale} />
			<AuthProvider initialState={null} hooks={authRuntimeHooks}>
				{children}
				<Toaster />
			</AuthProvider>
		</NextIntlClientProvider>
	);
}
