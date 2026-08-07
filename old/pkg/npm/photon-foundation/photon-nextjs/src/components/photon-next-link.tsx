"use client";

import {
	getPhotonAnchorRel,
	type PhotonLinkComponentProps,
	sanitizePhotonLinkHref,
} from "@init/photon/public";
import { usePathname, useSearchParams } from "next/navigation";
import type { ComponentType } from "react";
import {
	applyPhotonInternalPathPrefix,
	normalizePhotonInternalPathPrefix,
} from "../helpers/admin-link-prefix";
import { preservePhotonSearchParams } from "../helpers/preserve-search-params";

type CreatePhotonNextLinkComponentOptions = {
	internalPathPrefix?: string;
	adminPrefixes?: readonly string[];
	preserveHostSearchParams?: boolean;
};

export const resolvePhotonNextHref = ({
	href,
	locale,
	currentPathname,
	currentSearchParams,
	internalPathPrefix = "",
	adminPrefixes = [],
	preserveHostSearchParams = true,
}: {
	href: string;
	locale?: string | null;
	currentPathname?: string | null;
	currentSearchParams?: URLSearchParams | null;
} & CreatePhotonNextLinkComponentOptions) => {
	const normalizedHref = sanitizePhotonLinkHref(href);

	if (!normalizedHref.startsWith("/") || normalizedHref.startsWith("//")) {
		return normalizedHref;
	}

	const normalizedInternalPathPrefix =
		normalizePhotonInternalPathPrefix(internalPathPrefix);
	const targetUrl = new URL(normalizedHref, "https://photon.local");
	const targetPathname = applyPhotonInternalPathPrefix({
		pathname: targetUrl.pathname,
		explicitPrefix: normalizedInternalPathPrefix,
		currentPathname,
		locale,
		adminPrefixes,
	});
	const targetQuery = new URLSearchParams(targetUrl.search);

	if (preserveHostSearchParams && currentSearchParams) {
		const preservedQuery = preservePhotonSearchParams(
			currentSearchParams,
			targetUrl.pathname,
		);

		for (const [key, value] of preservedQuery.entries()) {
			if (!targetQuery.has(key)) {
				targetQuery.append(key, value);
			}
		}
	}

	const serializedQuery = targetQuery.toString();

	return `${targetPathname}${
		serializedQuery ? `?${serializedQuery}` : ""
	}${targetUrl.hash}`;
};

export const createPhotonNextLinkComponent = (
	RouterLink: ComponentType<any>,
	options: CreatePhotonNextLinkComponentOptions = {},
) => {
	const {
		internalPathPrefix = "",
		adminPrefixes = [],
		preserveHostSearchParams = true,
	} = options;
	const normalizedInternalPathPrefix =
		normalizePhotonInternalPathPrefix(internalPathPrefix);

	const PhotonNextLink = ({
		href,
		locale,
		children,
		...props
	}: PhotonLinkComponentProps) => {
		const appRouterPathname = usePathname();
		const appRouterSearchParams = useSearchParams();
		const normalizedHref = sanitizePhotonLinkHref(href);

		if (!normalizedHref.startsWith("/") || normalizedHref.startsWith("//")) {
			return (
				<a
					{...props}
					href={normalizedHref}
					rel={getPhotonAnchorRel(props.target, props.rel)}
				>
					{children}
				</a>
			);
		}

		const hrefWithCurrentQuery = resolvePhotonNextHref({
			href: normalizedHref,
			locale,
			currentPathname: appRouterPathname,
			currentSearchParams: new URLSearchParams(
				appRouterSearchParams.toString(),
			),
			internalPathPrefix: normalizedInternalPathPrefix,
			adminPrefixes,
			preserveHostSearchParams,
		});

		const targetUrl = new URL(hrefWithCurrentQuery, "https://photon.local");
		const targetPathname = targetUrl.pathname;
		const targetQuery = new URLSearchParams(targetUrl.search);
		const serializedQuery = targetQuery.toString();
		const resolvedHref = `${targetPathname}${
			serializedQuery ? `?${serializedQuery}` : ""
		}${targetUrl.hash}`;

		return (
			<RouterLink
				href={resolvedHref}
				{...(locale ? { locale } : {})}
				{...props}
			>
				{children}
			</RouterLink>
		);
	};

	PhotonNextLink.displayName = "PhotonNextLink";

	return PhotonNextLink;
};
