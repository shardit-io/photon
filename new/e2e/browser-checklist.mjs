// =============================================================================
// Photon v2 — REAL-BROWSER checklist (headless Chromium via Playwright).
//
// This is the browser-level regression guard the curl/SSR `runtime-checklist.sh`
// structurally CANNOT provide: it drives an actual Chromium against the running
// prod-topology stack and asserts the four things a HUMAN hits in a browser that
// a server-side probe never sees —
//
//   Gate 1 (always) · public home loads with ZERO browser console/CORS errors,
//           ZERO failed /api requests and ZERO "Unknown block" cards in the DOM.
//   Gate 2 (KC)     · UI login through the real /login form (the CLIENT auth
//           transport, base = NEXT_PUBLIC_API_ENDPOINT) sets the `token` cookie
//           and the in-browser session authenticates (`/api/auth/v1/me` → the
//           admin). This is the primary bite for BUG 1 (auth off /api ⇒ 500) and
//           BUG 2 (cross-origin base ⇒ CORS block): either revert breaks the
//           login XHR and this gate goes red.
//   Gate 3 (KC)     · the authenticated studio builder loads, and an edit →
//           draft → page-publish → release-publish round-trip driven from the
//           browser's own same-origin `/api` origin (real in-page fetch, carrying
//           the cookie-issued admin token from Gate 2) is reflected on the public
//           home after reload — the studio WRITE path a human uses.
//   Gate 4 (always) · an unknown path returns a REAL HTTP 404 (BUG 4 soft-404
//           guard), not 200-with-a-not-found-body.
//   Gate 5 (always) · the seeded default nav is navigable (BUG 3): the seeded
//           /about,/services,/contacts pages resolve 200 and every internal href in
//           the resolved header+footer lands on a real page (no dead nav link).
//   Gate 6 (always) · same-origin transport (BUG 2): every browser `/api/*` XHR across
//           the whole run is same-origin (the Next `/api` rewrite), never a direct
//           cross-origin call to the backend — bites even though CORS would mask it.
//
// COVERAGE HONESTY: `run.sh` boots the backend under the `dev` Spring profile, whose HTTP
// security chain is `anyRequest().permitAll()`. So these live gates prove the END-TO-END browser
// path (auth base under /api, same-origin transport, cookie session, studio write reaching the
// public pixels) but do NOT exercise the prod chain's anonymous-vs-authenticated permit-list —
// that (login/register/restore/google permitted; /me, /logout, /complete-role authenticated) is
// covered by platform-security ProdSecurityFilterChainTest over the REAL prod FilterChainProxy.
// Writes stay deny-by-default in BOTH profiles via the command-gateway HostAuthorizationPolicy.
//
// It boots NOTHING — `run.sh --browser-check` brings the stack up, waits for the
// frontend, then runs this and tears down. Config is env-driven:
//
//   SITE_BASE    public site origin              (default http://localhost:3000)
//   STUDIO_BASE  studio origin+path              (default $SITE_BASE/photon-admin)
//   ADMIN_USER   dev-admin login EMAIL           (default dev-admin@photon.local)
//   ADMIN_PASS   dev-admin password              (default admin)
//   KC           "1" when Keycloak is up         (Gates 2-3 require it; else SKIP+warn)
//
// Exit code = number of FAILED gates (0 = all green), so it composes in CI and in
// `run.sh --browser-check`.
// =============================================================================

import { chromium } from "playwright";

const SITE_BASE = (process.env.SITE_BASE || "http://localhost:3000").replace(/\/+$/, "");
const STUDIO_BASE = (process.env.STUDIO_BASE || `${SITE_BASE}/photon-admin`).replace(/\/+$/, "");
const ADMIN_USER = process.env.ADMIN_USER || "dev-admin@photon.local";
const ADMIN_PASS = process.env.ADMIN_PASS || "admin";
const KC = process.env.KC === "1";

const AGGREGATE_TYPE = "content.document";

const c = {
	ok: "\x1b[1;32m",
	no: "\x1b[1;31m",
	dim: "\x1b[2m",
	hd: "\x1b[1;36m",
	z: "\x1b[0m",
};

let PASS = 0;
let FAIL = 0;
const section = (t) => console.log(`\n${c.hd}== ${t} ==${c.z}`);
const pass = (m) => {
	PASS += 1;
	console.log(`  ${c.ok}PASS${c.z} ${m}`);
};
const fail = (m, detail) => {
	FAIL += 1;
	console.log(`  ${c.no}FAIL${c.z} ${m}`);
	if (detail) console.log(`       ${c.dim}${String(detail).slice(0, 400)}${c.z}`);
};

/** A CORS/cross-origin block leaves a recognisable fingerprint in the console/network layer. */
const CORS_RE = /access-control-allow-origin|blocked by cors|cors policy|has been blocked|cross-origin/i;

/** Poll `fn` until it returns truthy or the deadline passes. Returns the last value. */
async function until(fn, { timeoutMs = 20000, stepMs = 1000 } = {}) {
	const deadline = Date.now() + timeoutMs;
	let last = await fn();
	while (!last && Date.now() < deadline) {
		await new Promise((r) => setTimeout(r, stepMs));
		last = await fn();
	}
	return last;
}

/**
 * A same-origin fetch executed INSIDE the page (real browser XHR against the Next
 * `/api` origin, subject to the browser's real CORS rules). The admin bearer is the
 * cookie-issued token from the UI login — exactly how the app authorises a write —
 * passed in from Node so it works whether or not the cookie is script-readable.
 */
async function pageFetch(page, { method, path, body, token }) {
	return page.evaluate(
		async ({ method, path, body, token }) => {
			const headers = {};
			if (token) headers.Authorization = `Bearer ${token}`;
			if (body !== undefined) headers["Content-Type"] = "application/json";
			const res = await fetch(path, {
				method,
				headers,
				body: body === undefined ? undefined : JSON.stringify(body),
				credentials: "include",
			});
			const text = await res.text();
			return { status: res.status, text };
		},
		{ method, path, body, token },
	);
}

const parse = (text) => {
	try {
		return JSON.parse(text);
	} catch {
		return null;
	}
};

async function main() {
	const browser = await chromium.launch({ headless: true });
	const context = await browser.newContext({ ignoreHTTPSErrors: true });

	// Session-wide error taps: a CORS block or an uncaught error ANYWHERE in the run
	// (login XHR, studio boot, the write round-trip) is captured here and asserted per gate.
	const corsErrors = [];
	const pageErrors = [];
	const consoleErrors = [];
	const failedApiRequests = [];
	// Origins the browser hit for `/api/*`. The prod-faithful design (BUG 2) routes every
	// browser backend call through the SAME-ORIGIN Next `/api` rewrite — no direct cross-origin
	// call to the backend (:8080). Because the CORS fallback would let a cross-origin call
	// *function*, a same-origin assertion is the only thing that bites if the browser base
	// regresses back to the direct backend origin.
	const apiRequestOrigins = new Set();
	const record = (bucket, text) => {
		bucket.push(text);
		if (CORS_RE.test(text)) corsErrors.push(text);
	};
	context.on("console", (msg) => {
		if (msg.type() === "error") record(consoleErrors, msg.text());
	});
	context.on("request", (req) => {
		const url = req.url();
		if (/\/api\//.test(url)) {
			try {
				apiRequestOrigins.add(new URL(url).origin);
			} catch {
				apiRequestOrigins.add(url);
			}
		}
	});
	context.on("requestfailed", (req) => {
		const failure = req.failure()?.errorText ?? "failed";
		const url = req.url();
		const line = `${req.method()} ${url} — ${failure}`;
		if (CORS_RE.test(failure) || CORS_RE.test(line)) corsErrors.push(line);
		// Only a broken BACKEND call (an /api/* request) is a transport failure worth failing on;
		// a stray favicon/analytics 404 is browser noise, not a Photon regression.
		if (/\/api\//.test(url)) failedApiRequests.push(line);
	});

	const page = await context.newPage();
	// `page` also raises pageerror for uncaught exceptions in its own frame.
	page.on("pageerror", (err) => record(pageErrors, err.message));

	// A snapshot of the error buckets since the last checkpoint (per-gate scoping).
	const errSince = () => ({
		cors: corsErrors.length,
		perr: pageErrors.length,
		cerr: consoleErrors.length,
		api: failedApiRequests.length,
	});

	// -------------------------------------------------------------------------
	section("1 · public home renders clean in a real browser (no CORS/console errors, no Unknown-block)");
	// -------------------------------------------------------------------------
	const before1 = errSince();
	const resp1 = await page.goto(`${SITE_BASE}/`, { waitUntil: "load", timeout: 45000 }).catch((e) => {
		fail(`could not load public home ${SITE_BASE}/`, e.message);
		return null;
	});
	if (resp1) {
		if (resp1.status() === 200) pass(`GET / (HTTP ${resp1.status()})`);
		else fail(`GET / returned HTTP ${resp1.status()}, expected 200`);

		const html = await page.content();
		if (!html.includes("Unknown block:")) pass("rendered DOM has zero 'Unknown block:' fallbacks");
		else fail("rendered DOM contains an 'Unknown block:' fallback", html.match(/Unknown block:[^<"]+/)?.[0]);

		// CORS is the headline BUG-2 symptom: a single Access-Control-Allow-Origin block anywhere fails.
		if (corsErrors.length === before1.cors) pass("zero CORS/cross-origin errors on the public home");
		else fail(`${corsErrors.length - before1.cors} CORS error(s) on the public home`, corsErrors.at(-1));

		if (pageErrors.length === before1.perr) pass("zero uncaught page errors on the public home");
		else fail(`${pageErrors.length - before1.perr} uncaught error(s) on the public home`, pageErrors.at(-1));

		if (consoleErrors.length === before1.cerr) pass("zero console errors on the public home");
		else fail(`${consoleErrors.length - before1.cerr} console error(s) on the public home`, consoleErrors.at(-1));

		if (failedApiRequests.length === before1.api) pass("zero failed /api requests on the public home");
		else fail(`${failedApiRequests.length - before1.api} failed /api request(s) on the public home`, failedApiRequests.at(-1));
	}

	// -------------------------------------------------------------------------
	// Gates 2-3 need a real identity provider — skip (with a loud warning) on a bare boot.
	// -------------------------------------------------------------------------
	let adminToken = null;
	if (!KC) {
		console.log(
			`\n${c.no}KC unset — SKIPPING the UI-login + studio-write gates (2-3). Run with KEYCLOAK=1 for full coverage.${c.z}`,
		);
	} else {
		// ---------------------------------------------------------------------
		section("2 · UI login through the real /login form sets the session (BUG 1 + BUG 2 bite)");
		// ---------------------------------------------------------------------
		const before2 = errSince();
		await page.goto(`${SITE_BASE}/login`, { waitUntil: "load", timeout: 45000 }).catch(() => {});
		// The client bundle MUST hydrate before we interact: an un-hydrated form never wires
		// its onSubmit, so the click degrades to a native GET (credentials into the URL, no
		// login XHR) and the cookie never appears. That is the exact failure when the browser
		// origin is not an allowed Next dev origin (HMR websocket rejected → no hydration).
		// Waiting for React to attach a fiber to the submit button makes this gate deterministic
		// AND is the explicit browser-level guard for that regression.
		const hydrated = await page
			.waitForFunction(
				() => {
					const btn = document.querySelector('form:has(input[type="password"]) button[type="submit"]');
					return !!btn && Object.keys(btn).some((k) => k.startsWith("__reactFiber") || k.startsWith("__reactProps"));
				},
				{ timeout: 20000 },
			)
			.then(() => true)
			.catch(() => false);
		if (hydrated) pass("the /login form hydrated (client bundle wired the submit handler)");
		else fail("the /login form never hydrated — client bundle did not wire up (allowedDevOrigins / HMR regression?)");
		// Scope to the credentials form (the only form carrying a password input) so site-frame
		// chrome (search/newsletter) can never shadow the fields or the submit button.
		const loginForm = page.locator('form:has(input[type="password"])').first();
		const email = loginForm.locator('input[type="email"]').first();
		const password = loginForm.locator('input[type="password"]').first();
		if (await email.count().then((n) => n > 0).catch(() => false)) {
			await email.fill(ADMIN_USER);
			await password.fill(ADMIN_PASS);
			// Submit the credentials form (its onSubmit drives the CLIENT auth transport → /api/auth/v1/login).
			await loginForm.locator('button[type="submit"]').first().click().catch(() => {});

			// The login use-case stores the issued access token in the `token` cookie on success.
			const cookie = await until(
				async () => (await context.cookies()).find((k) => k.name === "token" && k.value),
				{ timeoutMs: 25000 },
			);
			if (cookie) {
				pass("login set the `token` session cookie");
				adminToken = cookie.value;
			} else {
				fail("login did NOT set the `token` cookie — the login XHR failed (auth path / CORS regression?)");
			}

			// Prove the SESSION authenticates in-browser against the moved /api/auth/v1 base.
			if (adminToken) {
				const me = await pageFetch(page, { method: "GET", path: "/api/auth/v1/me", token: adminToken });
				if (me.status === 200 && me.text.includes(ADMIN_USER)) {
					pass(`in-browser /api/auth/v1/me returns the admin (${ADMIN_USER})`);
				} else {
					fail(`in-browser /api/auth/v1/me did not return the admin (HTTP ${me.status})`, me.text);
				}

				// The CLIENT auth transport turns the `token` cookie into `Authorization: Bearer` by reading it
				// with js-cookie (`Cookies.get`) — which REQUIRES the cookie to be script-readable (NOT HttpOnly).
				// Playwright's cookie store above sees HttpOnly cookies too, so it cannot bite that regression;
				// this in-page `document.cookie` read can. If `token` were ever made HttpOnly, every client-side
				// studio write would silently 401 — assert the precondition directly here so that fails loud.
				const cookieReadable = await page.evaluate(
					(name) => document.cookie.split(";").some((c) => c.trim().startsWith(`${name}=`)),
					"token",
				);
				if (cookieReadable) pass("the `token` cookie is script-readable (the client cookie→Bearer transport precondition)");
				else fail("the `token` cookie is NOT script-readable in the browser — the client cookie→Bearer transport is broken");
			}

			if (corsErrors.length === before2.cors) pass("zero CORS errors during UI login");
			else fail(`${corsErrors.length - before2.cors} CORS error(s) during UI login`, corsErrors.at(-1));
		} else {
			fail("login form not found at /login (no email input) — cannot exercise UI login");
		}

		// ---------------------------------------------------------------------
		section("3 · authenticated studio edit → publish is reflected on the public home");
		// ---------------------------------------------------------------------
		const before3 = errSince();
		if (!adminToken) {
			fail("no admin session from Gate 2 — skipping the studio write round-trip");
		} else {
			const resp3 = await page
				.goto(STUDIO_BASE, { waitUntil: "load", timeout: 60000 })
				.catch((e) => {
					fail(`could not open the studio ${STUDIO_BASE}`, e.message);
					return null;
				});
			if (resp3) {
				// Give the builder a beat to hydrate its surface before snapshotting the DOM.
				await page
					.waitForSelector('[data-testid="photon-builder-theme-root"], [data-testid="photon-editor-save"]', {
						timeout: 15000,
					})
					.catch(() => {});
				const studioHtml = await page.content();
				if (studioHtml.includes("Access required")) {
					fail("studio rendered the access-denied page for the logged-in admin (session not applied)");
				} else if (studioHtml.includes('data-testid="photon-editor-save"') || studioHtml.includes('data-testid="photon-builder-theme-root"')) {
					pass("authenticated studio builder surface rendered");
				} else {
					fail("studio did not render a recognisable builder surface", studioHtml.slice(0, 200));
				}

				// Edit → draft → publish → release, driven from the browser's own same-origin /api origin.
				const marker = `browser-e2e-${Date.now()}`;
				const ok = await runStudioRoundTrip(page, adminToken, marker);
				if (ok) {
					// Reflected on the PUBLIC home after a real browser reload (release → SSR propagation).
					const reflected = await until(
						async () => {
							await page.goto(`${SITE_BASE}/`, { waitUntil: "load", timeout: 45000 }).catch(() => {});
							return (await page.content()).includes(marker);
						},
						{ timeoutMs: 30000, stepMs: 2000 },
					);
					if (reflected) pass("public home reflects the published studio edit (marker in the browser DOM)");
					else fail("public home never reflected the published edit (marker absent from the browser DOM)");
				}
			}

			if (corsErrors.length === before3.cors) pass("zero CORS errors during the studio write round-trip");
			else fail(`${corsErrors.length - before3.cors} CORS error(s) during the studio write round-trip`, corsErrors.at(-1));
		}
	}

	// -------------------------------------------------------------------------
	section("4 · unknown path returns a REAL 404 (BUG 4 soft-404 guard)");
	// -------------------------------------------------------------------------
	const unknown = `/does-not-exist-${Math.random().toString(36).slice(2)}`;
	const resp4 = await page.goto(`${SITE_BASE}${unknown}`, { waitUntil: "domcontentloaded", timeout: 45000 }).catch((e) => {
		fail(`could not load ${unknown}`, e.message);
		return null;
	});
	if (resp4) {
		if (resp4.status() === 404) pass(`GET ${unknown} → HTTP 404 (not a soft-404)`);
		else fail(`GET ${unknown} → HTTP ${resp4.status()}, expected 404 (soft-404 regression?)`);
	}

	// -------------------------------------------------------------------------
	section("5 · seeded default nav is navigable (BUG 3 — no header/footer link hits the not-found page)");
	// -------------------------------------------------------------------------
	// The Bug-3 fix seeds the standard nav pages so the default header/footer never link
	// into the void. Assert the seeded pages resolve, then that EVERY internal href in the
	// resolved header+footer lands on a real page — a broken link now hard-404s (BUG 4), so
	// this deterministically bites if the seed or the frame nav regresses to a dead route.
	for (const path of ["/about", "/services", "/contacts"]) {
		const r = await page.goto(`${SITE_BASE}${path}`, { waitUntil: "domcontentloaded", timeout: 45000 }).catch(() => null);
		if (r && r.status() === 200) pass(`seeded nav page ${path} → HTTP 200`);
		else fail(`seeded nav page ${path} → HTTP ${r?.status() ?? "error"}, expected 200`);
	}
	await page.goto(`${SITE_BASE}/`, { waitUntil: "load", timeout: 45000 }).catch(() => {});
	const navHrefs = await page.evaluate(() => {
		const links = [...document.querySelectorAll("header a[href], footer a[href]")];
		const internal = links
			.map((a) => a.getAttribute("href") ?? "")
			.filter((h) => h.startsWith("/") && !h.startsWith("//"));
		return [...new Set(internal)];
	});
	if (navHrefs.length === 0) {
		fail("no internal header/footer nav links found on the home frame (frame not rendered?)");
	} else {
		let broken = 0;
		for (const href of navHrefs) {
			// goto follows redirects (e.g. /account → /login), so a real route lands < 400.
			const r = await page.goto(`${SITE_BASE}${href}`, { waitUntil: "domcontentloaded", timeout: 45000 }).catch(() => null);
			const status = r?.status() ?? 0;
			if (status >= 400 || status === 0) {
				broken += 1;
				fail(`header/footer link ${href} → HTTP ${status || "error"} (dead nav link)`);
			}
		}
		if (broken === 0) pass(`all ${navHrefs.length} internal header/footer nav links resolve to real pages`);
	}

	// -------------------------------------------------------------------------
	section("6 · same-origin transport (BUG 2 — every browser /api XHR is same-origin, none direct to the backend)");
	// -------------------------------------------------------------------------
	// Aggregated across the whole run (home + login + studio write + nav). A direct
	// cross-origin call to the backend origin (e.g. :8080) means the browser base
	// regressed off the same-origin `/api` rewrite — this bites even though the CORS
	// fallback would keep such a call functional.
	const siteOrigin = new URL(SITE_BASE).origin;
	const foreignApiOrigins = [...apiRequestOrigins].filter((o) => o !== siteOrigin);
	if (apiRequestOrigins.size === 0) {
		fail("no browser /api requests were observed — cannot confirm same-origin transport");
	} else if (foreignApiOrigins.length === 0) {
		pass(`all browser /api XHRs are same-origin (${siteOrigin})`);
	} else {
		fail(`browser made cross-origin /api call(s) to ${foreignApiOrigins.join(", ")} — same-origin rewrite regressed`);
	}

	await browser.close();

	console.log(`\n${c.hd}========================================${c.z}`);
	if (FAIL === 0) console.log(`${c.ok}BROWSER CHECKLIST GREEN — ${PASS} checks passed.${c.z}`);
	else console.log(`${c.no}BROWSER CHECKLIST: ${PASS} passed, ${FAIL} FAILED.${c.z}`);
	return FAIL;
}

/**
 * The studio WRITE round-trip, executed as real in-page fetches from the studio origin:
 * discover the home document → capture its state → inject `marker` into the hero body →
 * save a draft → publish the page → cut & publish a release (recompiles the delivery artifact).
 * Mirrors the two-bounded-context flow the studio itself performs. Returns true on success.
 *
 * The admin Bearer is attached explicitly (from the cookie Playwright read in Gate 2) rather than
 * relying on the app's own cookie→Bearer transport: this gate proves the browser WRITE endpoints
 * end-to-end (same-origin XHR → command gateway → delivery recompile → public reflection). The
 * app transport's cookie→Bearer wiring is asserted separately — its precondition (a script-readable
 * `token` cookie) in Gate 2, and its live use by the authenticated studio surface rendering above.
 */
async function runStudioRoundTrip(page, token, marker) {
	const step = async (label, req, okStatuses = [200, 201, 202]) => {
		const res = await pageFetch(page, { ...req, token });
		if (!okStatuses.includes(res.status)) {
			fail(`${label} (HTTP ${res.status})`, res.text);
			return null;
		}
		return parse(res.text) ?? {};
	};

	const pages = await step("studio GET /pages", { method: "GET", path: "/api/photon/v1/pages" });
	if (!pages) return false;
	const list = Array.isArray(pages.pages) ? pages.pages : [];
	const home = list.find((p) => p.route === "/") ?? list[0];
	if (!home?.key || !home?.id) {
		fail("could not discover the home document (key/id) from /pages");
		return false;
	}
	const encKey = encodeURIComponent(home.key);

	const stateBody = await step("studio GET page state", {
		method: "GET",
		path: `/api/page-studio/v1/pages/${encKey}/state`,
	});
	if (!stateBody) return false;
	const doc = stateBody.document ?? {};
	const payload = doc.documentPayload ?? {};
	const blocks = Array.isArray(payload.blocks) ? payload.blocks : [];
	if (blocks.length === 0) {
		fail("home document has no blocks to edit");
		return false;
	}
	// Inject the marker into the hero BODY, deliberately NOT the hero TITLE. The runtime checklist
	// (runtime-checklist.sh) asserts the seeded hero `<h1>` title verbatim; mutating the title here
	// would flip that assertion red if `--browser-check` and `--check` run against the SAME reused
	// stack. The body still renders on the public home, so it proves the write reaches the pixels
	// just as well, without the cross-check coupling. (`--fresh` avoids reuse either way.)
	blocks[0].props = { ...(blocks[0].props ?? {}), body: marker };

	const draft = await step("studio POST draft (authenticated write)", {
		method: "POST",
		path: `/api/page-studio/v1/pages/${encKey}/draft`,
		body: { document: payload, expectedAggregateVersion: doc.aggregateVersion },
	});
	if (!draft) return false;
	pass("authenticated studio draft write accepted from the browser");

	const published = await step("studio POST publish", {
		method: "POST",
		path: `/api/page-studio/v1/pages/${encKey}/publish`,
		body: { expectedAggregateVersion: draft.aggregateVersion },
	});
	if (!published) return false;

	const releaseId = crypto.randomUUID();
	if (!(await step("create release", {
		method: "POST",
		path: "/api/photon/v1/versioned-state/releases",
		body: { id: releaseId, name: "browser-e2e round-trip" },
	}))) return false;
	if (!(await step("stage release content", {
		method: "POST",
		path: `/api/photon/v1/versioned-state/releases/${releaseId}/contents`,
		body: {
			contents: [{ aggregateType: AGGREGATE_TYPE, aggregateId: home.id, version: published.aggregateVersion }],
		},
	}))) return false;
	if (!(await step("publish release (recompile delivery artifact)", {
		method: "POST",
		path: `/api/photon/v1/versioned-state/releases/${releaseId}/publish`,
		body: {},
	}))) return false;
	pass("studio edit published through the browser (page + release)");
	return true;
}

main()
	.then((failures) => process.exit(failures))
	.catch((err) => {
		console.error(`${c.no}browser-checklist crashed:${c.z}`, err);
		process.exit(1);
	});
