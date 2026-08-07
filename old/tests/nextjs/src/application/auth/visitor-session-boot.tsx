"use client";

import { ensureVisitorSession } from "@init/auth";
import { useEffect } from "react";

export function VisitorSessionBoot() {
	useEffect(() => {
		ensureVisitorSession();
	}, []);

	return null;
}
