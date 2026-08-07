"use client";

import { useEffect } from "react";

export const HtmlLocaleSync = ({ locale }: { locale: string }) => {
	useEffect(() => {
		document.documentElement.lang = locale;
		document.documentElement.dataset.locale = locale;
	}, [locale]);

	return null;
};
