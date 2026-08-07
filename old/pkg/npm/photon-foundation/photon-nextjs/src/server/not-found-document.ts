import type { PhotonBlock, PhotonDocument } from "@init/photon";

/**
 * Route used by the page resolver to look up the editable "Page not found"
 * page. Stable + private (double-underscore prefix) so it never clashes
 * with a legitimate site path. Admins still see the page in the page
 * browser; they just don't link to this URL directly.
 */
export const PHOTON_NOT_FOUND_ROUTE = "/__not_found";

export const PHOTON_NOT_FOUND_DOCUMENT_KEY = "notFound";

export interface CreatePhotonNotFoundDocumentInput {
	/**
	 * Display name shown in the admin page browser. Defaults to
	 * "Page not found" — override per app or per locale.
	 */
	name?: string;
	/**
	 * Body blocks rendered between the site header and footer. Defaults to
	 * an empty array; the page is then a blank canvas the admin can fill
	 * via the builder. The site shell (header / footer regions) is always
	 * applied by the normal render path.
	 */
	blocks?: PhotonBlock[];
}

/**
 * Default editable "Page not found" document. Stored as a packaged document
 * so it appears in the admin page browser and can be edited like any
 * other page. The public route flow falls back to this document whenever a
 * requested path resolves to nothing (or the locale is inactive). The site
 * shell (header / footer regions) is applied by the normal render path so
 * the 404 page keeps the brand layout.
 */
export const createPhotonNotFoundDocument = ({
	name = "Page not found",
	blocks = [],
}: CreatePhotonNotFoundDocumentInput = {}): PhotonDocument => ({
	id: "photon-not-found",
	name,
	route: PHOTON_NOT_FOUND_ROUTE,
	updatedAt: "1970-01-01T00:00:00.000Z",
	blocks,
});
