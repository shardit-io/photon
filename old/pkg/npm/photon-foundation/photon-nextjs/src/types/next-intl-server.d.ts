declare module "next-intl/server" {
	export const getLocale: () => Promise<string>;
	export const getMessages: (input?: {
		locale?: string;
	}) => Promise<Record<string, unknown>>;
}
