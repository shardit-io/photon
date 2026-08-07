"use client";

import {
	createContext,
	type ReactNode,
	useCallback,
	useContext,
	useEffect,
	useMemo,
	useState,
} from "react";

type PhotonHostSearchParamsContextValue = {
	searchParams: URLSearchParams;
	setSearchParamsSnapshot: (nextSnapshot: string | URLSearchParams) => void;
};

const PhotonHostSearchParamsContext =
	createContext<PhotonHostSearchParamsContextValue | null>(null);

const normalizeSearchParamsSnapshot = (snapshot: string | URLSearchParams) => {
	const serialized =
		typeof snapshot === "string" ? snapshot : snapshot.toString();

	return serialized.startsWith("?") ? serialized.slice(1) : serialized;
};

export const usePhotonHostSearchParamsSnapshot = (
	initialSearchSnapshot = "",
) => {
	const [searchParamsSnapshot, setSearchParamsSnapshot] = useState(
		normalizeSearchParamsSnapshot(initialSearchSnapshot),
	);
	const updateSearchParamsSnapshot = useCallback(
		(nextSnapshot: string | URLSearchParams) => {
			setSearchParamsSnapshot(normalizeSearchParamsSnapshot(nextSnapshot));
		},
		[],
	);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		const syncSearchParamsSnapshot = () => {
			const nextSearch = window.location.search;
			setSearchParamsSnapshot(
				nextSearch.startsWith("?") ? nextSearch.slice(1) : nextSearch,
			);
		};

		window.addEventListener("popstate", syncSearchParamsSnapshot);

		return () => {
			window.removeEventListener("popstate", syncSearchParamsSnapshot);
		};
	}, []);

	const searchParams = useMemo(
		() => new URLSearchParams(searchParamsSnapshot),
		[searchParamsSnapshot],
	);

	return {
		searchParams,
		setSearchParamsSnapshot: updateSearchParamsSnapshot,
	};
};

export const PhotonHostSearchParamsProvider = ({
	children,
	value,
}: {
	children: ReactNode;
	value: PhotonHostSearchParamsContextValue;
}) => (
	<PhotonHostSearchParamsContext.Provider value={value}>
		{children}
	</PhotonHostSearchParamsContext.Provider>
);

export const usePhotonHostSearchParams = () =>
	useContext(PhotonHostSearchParamsContext);
