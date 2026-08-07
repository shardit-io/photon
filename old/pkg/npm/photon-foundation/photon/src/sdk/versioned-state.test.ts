import assert from "node:assert/strict";
import test from "node:test";
import { createPhotonKit } from "../helpers/installable";
import { createPhotonRuntime } from "../helpers/runtime";
import type {
	PhotonVersionedStateCommandDescriptor,
	PhotonVersionedStateDescriptor,
	PhotonVersionedStateEventDescriptor,
} from "../types";
import {
	collectPhotonVersionedState,
	definePhotonVersionedState,
	definePhotonVersionedStateModule,
} from "./versioned-state";

test("definePhotonVersionedState preserves descriptor shape for kit metadata", () => {
	const commands: PhotonVersionedStateCommandDescriptor[] = [
		"ProductCommand",
		{ phpClass: "Init\\Photon\\Generated\\Product\\ArchiveProduct" },
	];
	const events: PhotonVersionedStateEventDescriptor[] = [
		"ProductCreated",
		{
			phpClass: "Init\\Photon\\Generated\\Product\\Events\\ProductCorrected",
			schemaVersion: 2,
		},
	];

	const descriptor: PhotonVersionedStateDescriptor = definePhotonVersionedState({
		aggregateType: "product",
		phpAggregate: "Init\\Photon\\Generated\\Product\\ProductAggregate",
		commands,
		events,
	});

	assert.equal(descriptor.aggregateType, "product");
	assert.deepEqual(descriptor.commands, commands);
	assert.deepEqual(descriptor.events, events);
});

test("collectPhotonVersionedState reads only installable kit metadata", () => {
	const productState = definePhotonVersionedState({
		aggregateType: "product",
		phpAggregate: "Init\\Photon\\Generated\\Product\\ProductAggregate",
		commands: ["ProductCommand"],
		events: ["ProductCreated", "ProductUpdated"],
	});

	const catalogKit = createPhotonKit({
		key: "catalog",
		label: "Catalog",
		modules: [],
		versionedState: [productState],
	});

	const orphanModule = {
		module: "orphan",
		label: "Orphan",
		blocks: [],
	};

	assert.deepEqual(collectPhotonVersionedState([catalogKit, orphanModule]), [
		productState,
	]);
});

test("definePhotonVersionedStateModule preserves runtime module contracts", () => {
	const publicationState = definePhotonVersionedStateModule({
		aggregateType: "publication",
		label: "Publication",
		capabilities: {
			history: true,
			serverDraft: true,
			publish: true,
			release: true,
		},
		labels: {
			PublicationCreated: {
				label: "Created",
				icon: "plus",
			},
			PublicationPublished: {
				label: "Published",
				icon: "star",
				highlight: true,
			},
		},
		commands: {
			publish: {
				id: "publication.publish",
				kind: "publish",
				label: "Publish now",
				requiresConfirmation: true,
			},
		},
	});

	const kit = createPhotonKit({
		key: "publication",
		label: "Publication",
		modules: [],
		versionedState: [publicationState],
	});
	const runtime = createPhotonRuntime([kit]);

	assert.deepEqual(runtime.versionedState, [publicationState]);
	assert.equal(runtime.versionedState[0]?.aggregateType, "publication");
});
