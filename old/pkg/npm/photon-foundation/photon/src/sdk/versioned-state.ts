import {
	collectPhotonVersionedState,
	type DefinePhotonVersionedState,
} from "../helpers/installable";
import type {
	PhotonRegistryEntry,
	PhotonVersionedStateCapabilities,
	PhotonVersionedStateCommandDescriptor,
	PhotonVersionedStateCommandDefinition,
	PhotonVersionedStateCommandKind,
	PhotonVersionedStateCommandRegistry,
	PhotonVersionedStateDefinition,
	PhotonVersionedStateDescriptor,
	PhotonVersionedStateDiffInput,
	PhotonVersionedStateDiffRenderer,
	PhotonVersionedStateEventDescriptor,
	PhotonVersionedStateLabelDefinition,
	PhotonVersionedStateLabelRegistry,
	PhotonVersionedStateLens,
	PhotonVersionedStateModuleDefinition,
	PhotonVersionedStatePermissionResolver,
	PhotonVersionedStatePermissionSet,
} from "../types";

export type {
	PhotonVersionedStateCapabilities,
	PhotonVersionedStateCommandDescriptor,
	PhotonVersionedStateCommandDefinition,
	PhotonVersionedStateCommandKind,
	PhotonVersionedStateCommandRegistry,
	PhotonVersionedStateDefinition,
	PhotonVersionedStateDescriptor,
	PhotonVersionedStateDiffInput,
	PhotonVersionedStateDiffRenderer,
	PhotonVersionedStateEventDescriptor,
	PhotonVersionedStateLabelDefinition,
	PhotonVersionedStateLabelRegistry,
	PhotonVersionedStateLens,
	PhotonVersionedStateModuleDefinition,
	PhotonVersionedStatePermissionResolver,
	PhotonVersionedStatePermissionSet,
} from "../types";

/**
 * Declares the versioned-state descriptor for a Photon kit or integration module.
 * Intended for kit authors — no real kit consumers yet; usage example pending.
 *
 * @example
 * // In your kit's photon.ts:
 * export const myKitVersionedState = definePhotonVersionedState({
 *   events: ['OrderPlaced', 'OrderShipped'],
 *   commands: ['PlaceOrder'],
 * });
 */
export const definePhotonVersionedState = <
	const Descriptor extends PhotonVersionedStateDefinition,
>(
	descriptor: Descriptor,
): Descriptor => descriptor;

export const definePhotonVersionedStateModule = <
	const Module extends PhotonVersionedStateModuleDefinition,
>(
	module: Module,
): Module => module;

export {
	collectPhotonVersionedState,
	type DefinePhotonVersionedState,
	type PhotonRegistryEntry,
};
