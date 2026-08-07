const getErrorRecord = (error: unknown) =>
	typeof error === "object" && error !== null
		? (error as Record<string, unknown>)
		: null;

export const readHttpStatus = (error: unknown): null | number => {
	const errorRecord = getErrorRecord(error);

	if (!errorRecord) {
		return null;
	}

	if (typeof errorRecord.status === "number") {
		return errorRecord.status;
	}

	if (typeof errorRecord.statusCode === "number") {
		return errorRecord.statusCode;
	}

	const responseRecord = getErrorRecord(errorRecord.response);

	if (!responseRecord) {
		return null;
	}

	if (typeof responseRecord.status === "number") {
		return responseRecord.status;
	}

	if (typeof responseRecord.statusCode === "number") {
		return responseRecord.statusCode;
	}

	return null;
};

export const isPageResolverNotFoundError = (error: unknown) =>
	readHttpStatus(error) === 404;
