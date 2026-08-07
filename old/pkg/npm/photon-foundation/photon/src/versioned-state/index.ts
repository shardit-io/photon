// Versioned-state primitives namespace for @init/photon.
// Concrete events, commands, aggregates, and the event store arrive in
// subsequent slices. This file exists so `pnpm build` emits the
// re-export surface and downstream slices can target it without
// further wiring of tsup entries or package.json exports.

export const VERSIONED_STATE_NAMESPACE = "@init/photon/versioned-state" as const;

export type VersionedStateNamespace = typeof VERSIONED_STATE_NAMESPACE;
