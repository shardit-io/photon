import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { readSource } from "./support/source-paths";

const contractsDir = path.dirname(fileURLToPath(import.meta.url));

test("Photon core exposes package-owned interaction surface contracts", () => {
	const typesSource = readSource("pkg/npm/photon-foundation/photon/src/types.ts");
	const installableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/installable.ts",
	);
	const runtimeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/runtime.ts",
	);
	const helpersSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/interaction-surfaces.ts",
	);

	assert.match(typesSource, /PhotonInteractionSurfaceDefinition/);
	assert.match(typesSource, /PhotonInteractionSurfaceInstance/);
	assert.match(typesSource, /PhotonInteractionSurfaceTrigger/);
	assert.match(typesSource, /PhotonInteractionSurfaceIntentBinding/);
	assert.match(typesSource, /PhotonInteractionToastTemplate/);
	assert.match(typesSource, /interactionSurfaces\?: PhotonInteractionSurfaceDefinition/);
	assert.match(installableSource, /collectPhotonInteractionSurfaces/);
	assert.match(runtimeSource, /interactionSurfaces: collectPhotonInteractionSurfaces/);
	assert.match(helpersSource, /resolvePhotonInteractionSurfaceCatalog/);
	assert.match(helpersSource, /resolvePhotonInteractionSurfaceRequest/);
});

test("Photon core exposes action, guard and component library contracts", () => {
	const typesSource = readSource("pkg/npm/photon-foundation/photon/src/types.ts");
	const installableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/installable.ts",
	);
	const runtimeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/runtime.ts",
	);
	const interactionHelpersSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/interactions.ts",
	);
	const componentLibrarySource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/component-library.ts",
	);
	const systemSource = readSource("pkg/npm/photon-foundation/photon/src/modules/system.tsx");
	const publicSystemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system-public.tsx",
	);
	const publicSource = readSource("pkg/npm/photon-foundation/photon/src/public.tsx");

	assert.match(typesSource, /PhotonInteractionActionDefinition/);
	assert.match(typesSource, /PhotonInteractionActionInstance/);
	assert.match(typesSource, /PhotonInteractionTriggerSlot/);
	assert.match(typesSource, /PhotonInteractionTriggerBinding/);
	assert.match(typesSource, /PhotonInteractionGuardDefinition/);
	assert.match(typesSource, /PhotonInteractionGuardInstance/);
	assert.match(typesSource, /PhotonInteractionGuardEvaluatorMap/);
	assert.match(typesSource, /PhotonInteractionGuardEvaluationResult/);
	assert.match(typesSource, /PhotonInteractionExecutionResult/);
	assert.match(typesSource, /PhotonInteractionGuardMissingEvaluatorPolicy/);
	assert.match(typesSource, /PhotonInteractionActionExecutionHandlers/);
	assert.match(typesSource, /missingEvaluatorPolicy/);
	assert.match(typesSource, /allowedActionDefinitionIds/);
	assert.match(typesSource, /allowedGuardDefinitionIds/);
	assert.match(typesSource, /PhotonComponentLibraryItem/);
	assert.match(typesSource, /PhotonComponentReferenceProps/);
	assert.match(typesSource, /PhotonComponentLibraryUsageProvider/);
	assert.match(typesSource, /PhotonComponentLibraryEditorSelection/);
	assert.match(typesSource, /PhotonStudioUrlStatePatch/);
	assert.match(typesSource, /PhotonStudioInteractionTab/);
	assert.match(installableSource, /collectPhotonInteractionActions/);
	assert.match(installableSource, /collectPhotonInteractionGuards/);
	assert.match(installableSource, /collectPhotonInteractionGuardEvaluators/);
	assert.match(runtimeSource, /interactionActions: collectPhotonInteractionActions/);
	assert.match(runtimeSource, /interactionGuards: collectPhotonInteractionGuards/);
	assert.match(
		runtimeSource,
		/interactionGuardEvaluators: collectPhotonInteractionGuardEvaluators/,
	);
	assert.match(
		interactionHelpersSource,
		/executePhotonInteractionActionPresentation/,
	);
	assert.match(interactionHelpersSource, /createPhotonInteractionExecutionResult/);
	assert.match(interactionHelpersSource, /missing-evaluator/);
	assert.match(interactionHelpersSource, /evaluatePhotonInteractionGuards/);
	assert.match(interactionHelpersSource, /executePhotonInteractionTriggerSlot/);
	assert.match(interactionHelpersSource, /resolvePhotonInteractionActionCatalog/);
	assert.match(interactionHelpersSource, /resolvePhotonInteractionSlotAction/);
	assert.match(interactionHelpersSource, /resolvePhotonInteractionSlotGuards/);
	assert.match(componentLibrarySource, /resolvePhotonComponentReferenceBlocks/);
	assert.match(componentLibrarySource, /duplicatePhotonComponentLibraryItem/);
	assert.match(componentLibrarySource, /PHOTON_COMPONENT_REFERENCE_MAX_DEPTH/);
	assert.match(systemSource, /type:\s*"component-reference"/);
	assert.match(publicSystemSource, /type:\s*"component-reference"/);
	assert.match(publicSource, /resolvePhotonComponentReferenceBlocks/);
	assert.doesNotMatch(publicSource, /palette-panel|interaction-surfaces-surface/);
});

test("requestAuth compatibility API executes package-owned action before legacy fallbacks", () => {
	const publicContextSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-public-context.tsx",
	);
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	const authAppSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/app.ts",
	);

	for (const source of [publicContextSource, storeSource]) {
		assert.match(source, /requestAuthAction/);
		assert.match(source, /executePhotonInteractionActionPresentation/);
		assert.match(source, /requestAuthFallback|requestAuth/);
		assert.doesNotMatch(source, /auth:sign-in/);
		assert.doesNotMatch(source, /window\.location\.assign\("\/login"\)/);
	}

	assert.match(authAppSource, /requestAuthActions/);
	assert.match(authAppSource, /intent:\s*"auth:sign-in"/);
	assert.match(authAppSource, /fallbackHref:\s*options\.redirects\?\.signIn\s*\?\?\s*"\/login"/);
});

test("auth owns auth header rendering and dialog surface registration", () => {
	const authSdkSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/sdk.ts",
	);
	const authSurfaceSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/surfaces.ts",
	);
	const authModuleSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/module.tsx",
	);
	const authPublicModuleSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/public.tsx",
	);
	const adminHeaderSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-definition.tsx",
	);
	const publicHeaderSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-public-definition.tsx",
	);

	assert.match(authSdkSource, /component:\s*AuthHeaderAction/);
	assert.match(authSdkSource, /intent:\s*"auth:sign-in"/);
	assert.match(authSdkSource, /triggerSlot/);
	assert.match(authSurfaceSource, /id:\s*"auth\.dialog"/);
	assert.match(authSurfaceSource, /surfaceInstanceId:\s*"auth:default"/);
	assert.match(authSurfaceSource, /authInteractionActions/);
	assert.match(authSurfaceSource, /id:\s*"auth\.required"/);
	assert.match(authSurfaceSource, /missingEvaluatorPolicy:\s*"block"/);
	assert.match(authSurfaceSource, /authInteractionGuardEvaluators/);
	assert.match(authModuleSource, /interactionSurfaces:\s*authInteractionSurfaces/);
	assert.match(authModuleSource, /interactionActions:\s*authInteractionActions/);
	assert.match(authModuleSource, /interactionGuards:\s*authInteractionGuards/);
	assert.match(
		authModuleSource,
		/interactionGuardEvaluators:\s*authInteractionGuardEvaluators/,
	);
	assert.match(
		authPublicModuleSource,
		/interactionSurfaces:\s*authInteractionSurfaces/,
	);
	assert.match(
		authPublicModuleSource,
		/interactionActions:\s*authInteractionActions/,
	);
	assert.match(
		authPublicModuleSource,
		/interactionGuards:\s*authInteractionGuards/,
	);
	assert.match(
		authPublicModuleSource,
		/interactionGuardEvaluators:\s*authInteractionGuardEvaluators/,
	);

	for (const source of [adminHeaderSource, publicHeaderSource]) {
		assert.doesNotMatch(source, /\(action\.kind\s*\?\?\s*"link"\)\s*===\s*"auth"/);
		assert.doesNotMatch(source, /action\.kind\s*===\s*"auth"/);
		assert.doesNotMatch(source, /auth:sign-in/);
		assert.doesNotMatch(source, /isProtectedAccountHref/);
		assert.doesNotMatch(source, /hasAuthenticatedUser/);
		assert.doesNotMatch(source, /CircleUserRound/);
		assert.doesNotMatch(source, /search:site/);
		assert.doesNotMatch(source, /photon\.search-site/);
		assert.match(source, /executeInteractionTriggerSlot/);
	}
});

test("system search and toast surfaces are registered by the system kit", () => {
	const systemSurfaceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-interaction-surfaces.ts",
	);
	const systemKitSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system.tsx",
	);
	const publicSystemKitSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system-public.tsx",
	);
	const searchSource = readSource(
		"pkg/npm/photon-foundation/photon/src/search/photon-site-search.tsx",
	);

	assert.match(systemSurfaceSource, /id:\s*"photon\.site-search"/);
	assert.match(systemSurfaceSource, /createPhotonSiteSearchTriggerSlot/);
	assert.match(systemSurfaceSource, /allowedActionDefinitionIds:\s*\["photon\.search-site"\]/);
	assert.match(systemSurfaceSource, /photonSystemInteractionActions/);
	assert.match(systemSurfaceSource, /intent:\s*"search:site"/);
	assert.match(systemSurfaceSource, /path:\s*"title"/);
	assert.match(systemSurfaceSource, /path:\s*"description"/);
	assert.match(systemSurfaceSource, /path:\s*"hint"/);
	assert.match(systemSurfaceSource, /path:\s*"loading"/);
	assert.match(systemSurfaceSource, /path:\s*"empty"/);
	assert.match(systemSurfaceSource, /id:\s*"photon\.toast"/);
	assert.match(systemKitSource, /interactionSurfaces:\s*photonSystemInteractionSurfaces/);
	assert.match(systemKitSource, /interactionActions:\s*photonSystemInteractionActions/);
	assert.match(
		publicSystemKitSource,
		/interactionSurfaces:\s*photonSystemInteractionSurfaces/,
	);
	assert.match(
		publicSystemKitSource,
		/interactionActions:\s*photonSystemInteractionActions/,
	);
	assert.match(searchSource, /PhotonSiteSearchSurfaceRenderer/);
	assert.match(searchSource, /executeInteractionTriggerSlot/);
	assert.match(searchSource, /createPhotonSiteSearchTriggerSlot/);
	assert.match(searchSource, /previewMode === "builder-inline"/);
	assert.match(searchSource, /surfaceTitle/);
	assert.match(searchSource, /surfaceDescription/);
	assert.match(searchSource, /surfaceHint/);
	assert.match(searchSource, /surfaceLoading/);
	assert.match(searchSource, /surfaceEmpty/);
});

test("builder surfaces mode manages site-owned instances without public graph ownership leaks", () => {
	const surfaceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/interaction-surfaces-surface.tsx",
	);
	const publicSource = readSource("pkg/npm/photon-foundation/photon/src/public.tsx");

	assert.match(surfaceSource, /createInstance/);
	assert.match(surfaceSource, /activeTab === "actions"/);
	assert.match(surfaceSource, /activeTab === "guards"/);
	assert.match(surfaceSource, /activeTab === "surfaces"/);
	assert.match(surfaceSource, /activeTab === "toasts"/);
	assert.match(surfaceSource, /duplicateInstance/);
	assert.match(surfaceSource, /deleteSiteOwnedInstance/);
	assert.match(surfaceSource, /selectedInstanceDeleteBlocked/);
	assert.match(surfaceSource, /restoreInstance/);
	assert.match(surfaceSource, /readPhotonInteractionSurfaceSettings/);
	assert.doesNotMatch(publicSource, /interaction-surfaces-surface/);
});

test("builder interactions URL state preserves tabs and selected entities without router reloads", () => {
	const urlStateSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/studio-url-state.ts",
	);
	const studioInnerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/photon-studio/photon-studio-inner.tsx",
	);
	const toggleSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-surface-mode-toggle.tsx",
	);

	assert.match(urlStateSource, /normalizePhotonStudioSurfaceMode/);
	assert.match(urlStateSource, /normalizeInteractionTab/);
	assert.match(urlStateSource, /value === "surfaces"/);
	assert.match(urlStateSource, /return "interactions"/);
	assert.match(urlStateSource, /write\("interactionTab"\)/);
	assert.match(urlStateSource, /write\("action"\)/);
	assert.match(urlStateSource, /write\("guard"\)/);
	assert.match(urlStateSource, /write\("scenario"\)/);
	assert.match(urlStateSource, /value === null/);
	assert.match(studioInnerSource, /window\.history\.pushState/);
	assert.match(studioInnerSource, /window\.history\.replaceState/);
	assert.match(studioInnerSource, /popstate/);
	assert.match(toggleSource, /key:\s*"interactions"/);
	assert.doesNotMatch(toggleSource, /key:\s*"surfaces"/);
});

test("trigger settings split: visual editing on canvas, action+policies in inspector", () => {
	const triggerTabSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-trigger-tab.tsx",
	);
	const stageSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-trigger-stage.tsx",
	);
	const blockItemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-block-item.tsx",
	);

	// Inspector trigger tab keeps action picker + policies + reset.
	assert.match(triggerTabSource, /allowedActionDefinitionIds/);
	assert.match(triggerTabSource, /policiesForAction/);
	assert.match(triggerTabSource, /useInspectorTriggerSlots/);
	assert.match(triggerTabSource, /Reset overrides/);
	// But never the canvas-only concerns.
	assert.doesNotMatch(triggerTabSource, /Guard chain/);
	assert.doesNotMatch(triggerTabSource, /SurfaceRenderer/);
	assert.doesNotMatch(triggerTabSource, /previewScenarios/);

	// Canvas trigger stage owns the visual editing path.
	assert.match(stageSource, /PHOTON_INTERACTIONS_SITE_SETTING_KEY/);
	assert.match(stageSource, /triggerBindings/);
	assert.match(stageSource, /persistOverride/);
	assert.match(stageSource, /previewMode="builder-canvas-stage"/);
	assert.match(stageSource, /editableField/);

	assert.doesNotMatch(blockItemSource, /CanvasBlockInteractions/);
	assert.doesNotMatch(
		blockItemSource,
		/canvas-block-interactions/,
	);
});

test("builder library supports source lifecycle and optional workspace usage provider", () => {
	const paletteSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/palette-panel/palette-panel.tsx",
	);
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	const studioTypesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/types.ts",
	);

	assert.match(studioTypesSource, /componentLibraryUsageProvider/);
	assert.match(paletteSource, /componentLibraryUsageProvider/);
	assert.match(paletteSource, /selectComponentLibrarySource/);
	assert.match(paletteSource, /duplicateComponentLibraryItem/);
	assert.match(paletteSource, /deleteComponentLibraryItem/);
	assert.match(paletteSource, /detachComponentReference/);
	assert.match(paletteSource, /DialogContent/);
	assert.match(paletteSource, /detachUsages/);
	assert.doesNotMatch(paletteSource, /window\.confirm/);
	assert.match(storeSource, /selectComponentLibrarySource/);
	assert.match(storeSource, /selectedComponentLibrarySource/);
	assert.match(storeSource, /duplicateComponentLibraryItem/);
	assert.match(storeSource, /deleteComponentLibraryItem/);
	assert.match(storeSource, /detachUsages/);
	assert.match(storeSource, /collectPhotonComponentLibraryUsages/);
});


test("Next adapter uses surface renderers instead of a hardwired public auth popup", () => {
	const clientAppSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx",
	);
	const publicPageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-public-next-page.tsx",
	);
	const studioSurfaceSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-studio-surface.tsx",
	);

	assert.match(clientAppSource, /"auth\.dialog"/);
	assert.match(clientAppSource, /resolveAuthDialogSurfaceConfig/);
	assert.match(
		clientAppSource,
		/previewMode\s*&&\s*previewMode\s*!==\s*"runtime"/,
		"host runtime renderer must short-circuit when builder mode is requested",
	);
	assert.match(clientAppSource, /interactionGuardEvaluators/);
	assert.doesNotMatch(clientAppSource, /authDialogOpen/);
	assert.match(publicPageSource, /interactionSurfaces/);
	assert.match(publicPageSource, /interactionSurfaceRenderers/);
	assert.match(publicPageSource, /interactionGuardEvaluators/);
	assert.match(studioSurfaceSource, /PhotonSiteSearchSurfaceRenderer/);
	assert.match(studioSurfaceSource, /interactionGuardEvaluators/);
	assert.match(studioSurfaceSource, /componentLibraryUsageProvider/);
	assert.match(studioSurfaceSource, /collectPhotonComponentLibraryUsages/);
});

test("Photon core exposes Action Policy foundation types", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const installableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/installable.ts",
	);
	const runtimeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/runtime.ts",
	);
	const policySource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/action-policy.ts",
	);

	assert.match(typesSource, /PhotonActionPolicy/);
	assert.match(typesSource, /PhotonConditionDefinition/);
	assert.match(typesSource, /PhotonConditionExpression/);
	assert.match(typesSource, /PhotonActionPlan/);
	assert.match(typesSource, /PhotonActionStateDefinition/);
	assert.match(typesSource, /PhotonActionPlanResult/);
	assert.match(typesSource, /PhotonConditionResolution/);

	assert.match(typesSource, /interactionPolicies\?: PhotonActionPolicy/);
	assert.match(typesSource, /conditionDefinitions\?: PhotonConditionDefinition/);
	assert.match(
		typesSource,
		/conditionEvaluators\?: PhotonConditionEvaluatorMap/,
	);

	assert.match(installableSource, /collectPhotonInteractionPolicies/);
	assert.match(installableSource, /collectPhotonConditionDefinitions/);
	assert.match(installableSource, /collectPhotonConditionEvaluators/);

	assert.match(
		runtimeSource,
		/interactionPolicies: collectPhotonInteractionPolicies/,
	);
	assert.match(
		runtimeSource,
		/conditionDefinitions: collectPhotonConditionDefinitions/,
	);
	assert.match(
		runtimeSource,
		/conditionEvaluators: collectPhotonConditionEvaluators/,
	);

	assert.match(policySource, /buildActionPlan/);
	assert.match(policySource, /evaluateConditionExpression/);
	assert.match(policySource, /mapGuardsToActionPolicies/);

	// Core does not hardcode domain identifiers in the policy engine.
	assert.doesNotMatch(policySource, /"auth\./);
	assert.doesNotMatch(policySource, /"commerce\./);
	assert.doesNotMatch(policySource, /"company\./);
	assert.doesNotMatch(policySource, /"publication\./);
});

test("Guards tab is removed from the builder UI", () => {
	const surfacesUiSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/interaction-surfaces-surface.tsx",
	);
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);

	assert.doesNotMatch(surfacesUiSource, /"guards" as const/);
	assert.doesNotMatch(surfacesUiSource, /Guards \(legacy\)/);
	assert.match(typesSource, /@deprecated[\s\S]{0,200}PhotonInteractionGuardDefinition/);
});

test("Auth package contributes conditions and policies declaratively", () => {
	const surfacesSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/surfaces.ts",
	);
	const moduleSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/module.tsx",
	);

	assert.match(surfacesSource, /authConditionDefinitions/);
	assert.match(surfacesSource, /authConditionEvaluators/);
	assert.match(surfacesSource, /authInteractionPolicies/);
	assert.match(surfacesSource, /"auth\.isGuest"/);
	assert.match(surfacesSource, /"auth\.isAuthenticated"/);
	assert.match(moduleSource, /interactionPolicies:\s*authInteractionPolicies/);
	assert.match(
		moduleSource,
		/conditionDefinitions:\s*authConditionDefinitions/,
	);
	assert.match(
		moduleSource,
		/conditionEvaluators:\s*authConditionEvaluators/,
	);
});

test("Override resolution helper is exported and domain-agnostic", () => {
	const overrideSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts",
	);
	assert.match(overrideSource, /resolvePolicyCascade/);
	assert.match(overrideSource, /dedupePoliciesById/);
	assert.doesNotMatch(overrideSource, /"auth\./);
	assert.doesNotMatch(overrideSource, /"commerce\./);
	assert.doesNotMatch(overrideSource, /"company\./);
	assert.doesNotMatch(overrideSource, /"publication\./);
});

test("Builder includes Policies tab and ActionChain visualizer", () => {
	const surfacesUiSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/interaction-surfaces-surface.tsx",
	);
	const policiesPanelSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/policies-panel.tsx",
	);
	const chainSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/action-chain.tsx",
	);

	assert.match(surfacesUiSource, /"policies" as const/);
	assert.match(surfacesUiSource, /label: "Policies"/);
	assert.match(surfacesUiSource, /<PoliciesPanel/);
	assert.match(policiesPanelSource, /policy\.targetActionId|targetActionId/);
	assert.match(policiesPanelSource, /actionInstances\./);
	assert.match(chainSource, /buildActionPlan/);
});

test("PhotonStudioUrlState includes policy selection", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const urlSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/studio-url-state.ts",
	);
	assert.match(typesSource, /policy\?: string/);
	assert.match(urlSource, /"policies"/);
	assert.match(urlSource, /write\("policy"\)/);
});

test("Resolved interaction catalog exposes policies", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const interactionsHelperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/interactions.ts",
	);
	assert.match(typesSource, /policies: PhotonActionPolicy\[\]/);
	assert.match(typesSource, /policiesById: Map<string, PhotonActionPolicy>/);
	assert.match(
		interactionsHelperSource,
		/dedupePoliciesById|resolvePolicyCascade/,
	);
});

test("Photon system contributes search conditions and policies", () => {
	const interactionSurfacesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-interaction-surfaces.ts",
	);
	const systemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system.tsx",
	);

	assert.match(interactionSurfacesSource, /photonSystemConditionDefinitions/);
	assert.match(interactionSurfacesSource, /photonSystemConditionEvaluators/);
	assert.match(interactionSurfacesSource, /photonSystemInteractionPolicies/);
	assert.match(interactionSurfacesSource, /"search\.queryIsEmpty"/);
	assert.match(interactionSurfacesSource, /"search\.hasResults"/);
	assert.match(interactionSurfacesSource, /"search\.providerUnavailable"/);
	assert.match(
		systemSource,
		/interactionPolicies:\s*photonSystemInteractionPolicies/,
	);
	assert.match(
		systemSource,
		/conditionDefinitions:\s*photonSystemConditionDefinitions/,
	);
	assert.match(
		systemSource,
		/conditionEvaluators:\s*photonSystemConditionEvaluators/,
	);
});

test("Auth and search actions declare states", () => {
	const authSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/surfaces.ts",
	);
	const interactionSurfacesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-interaction-surfaces.ts",
	);

	assert.match(authSource, /states:\s*\[/);
	assert.match(authSource, /id:\s*"guest"/);
	assert.match(authSource, /id:\s*"authenticated"/);

	assert.match(interactionSurfacesSource, /states:\s*\[/);
	assert.match(interactionSurfacesSource, /id:\s*"idle"/);
	assert.match(interactionSurfacesSource, /id:\s*"results"/);
});

test("Builder renders ActionStateCards and site-level override controls", () => {
	const cardsSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/action-state-cards.tsx",
	);
	const policiesPanelSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/policies-panel.tsx",
	);
	const surfaceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/interaction-surfaces-surface.tsx",
	);

	assert.match(cardsSource, /onSelectScenario/);
	assert.match(surfaceSource, /<ActionStateCards/);
	assert.match(policiesPanelSource, /photon-policy-create-override/);
	assert.match(policiesPanelSource, /photon-policy-reset-override/);
	assert.match(policiesPanelSource, /isSitePolicyOverride/);
	assert.match(policiesPanelSource, /createSitePolicyOverride/);
});

test("Site policy overrides helper is exported and domain-agnostic", () => {
	const overridesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/site-policy-overrides.ts",
	);
	assert.match(overridesSource, /createSitePolicyOverride/);
	assert.match(overridesSource, /isSitePolicyOverride/);
	assert.match(overridesSource, /sitePolicyPath/);
	assert.doesNotMatch(overridesSource, /"auth\./);
	assert.doesNotMatch(overridesSource, /"commerce\./);
	assert.doesNotMatch(overridesSource, /"search\./);
});

test("Photon system contributes brand/contacts/socials site data schemas", () => {
	const schemasSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-data-schemas.ts",
	);
	const systemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system.tsx",
	);

	assert.match(schemasSource, /id:\s*"brand"/);
	assert.match(schemasSource, /id:\s*"contacts"/);
	assert.match(schemasSource, /id:\s*"socials"/);
	assert.match(schemasSource, /path:\s*"name"/);
	assert.match(schemasSource, /path:\s*"phone"/);
	assert.match(systemSource, /siteDataSchemas:\s*photonSystemSiteDataSchemas/);
});

test("Site data helper exposes resolution and binding APIs", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/site-data.ts",
	);
	assert.match(helperSource, /resolvePhotonSiteData/);
	assert.match(helperSource, /resolvePhotonSiteDataBinding/);
	assert.match(helperSource, /extractPhotonSiteDataBindings/);
	assert.match(helperSource, /PHOTON_SITE_DATA_SETTING_KEY/);
	assert.doesNotMatch(helperSource, /"auth\./);
	assert.doesNotMatch(helperSource, /"commerce\./);
});

test("Builder includes Data surface mode and SiteDataSurface", () => {
	const toggleSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-surface-mode-toggle.tsx",
	);
	const surfaceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/site-data-surface/site-data-surface.tsx",
	);
	const stageSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/photon-studio/photon-stage.tsx",
	);
	const urlStateSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/studio-url-state.ts",
	);

	assert.match(toggleSource, /"data" as const/);
	assert.match(toggleSource, /label: "Data"/);
	assert.match(surfaceSource, /resolvePhotonSiteData/);
	assert.match(surfaceSource, /sitePath/);
	assert.match(stageSource, /<SiteDataSurface/);
	assert.match(urlStateSource, /value === "data"/);
	assert.match(urlStateSource, /write\("dataField"\)/);
});

test("Runtime catalog exposes siteDataSchemas", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const installableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/installable.ts",
	);
	const runtimeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/runtime.ts",
	);

	assert.match(typesSource, /siteDataSchemas: PhotonSiteDataSchema\[\]/);
	assert.match(typesSource, /siteDataSchemas\?: PhotonSiteDataSchema/);
	assert.match(installableSource, /collectPhotonSiteDataSchemas/);
	assert.match(runtimeSource, /siteDataSchemas: collectPhotonSiteDataSchemas/);
});

test("usePhotonSiteData hook is exported from photon context", () => {
	const contextSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-context.tsx",
	);
	assert.match(contextSource, /usePhotonSiteData/);
	assert.match(contextSource, /resolvePhotonSiteData/);
});

test("EditableText resolves site data bindings and shows builder indicator", () => {
	const sharedSource = readSource(
		"pkg/npm/photon-foundation/photon/src/components/editable/shared.ts",
	);
	const editableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/components/editable/editable-text.tsx",
	);
	assert.match(sharedSource, /resolvePhotonSiteDataBinding/);
	assert.match(sharedSource, /usePhotonSiteData/);
	assert.match(sharedSource, /useResolvedFieldValue/);
	assert.match(editableSource, /useResolvedFieldValue/);
	assert.match(editableSource, /extractPhotonSiteDataBindings/);
	assert.match(editableSource, /photon-binding-indicator/);
});

test("Inspector field editor includes site data binding picker", () => {
	const editorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/field-editor.tsx",
	);
	const pickerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/site-data-binding-picker.tsx",
	);
	assert.match(editorSource, /SiteDataBindingPicker/);
	assert.match(pickerSource, /usePhotonSiteData/);
	assert.match(pickerSource, /photon-bind-to-data-button/);
	assert.match(pickerSource, /photon-bind-to-data-dropdown/);
});

test("Site header brandLabel defaults to {{ brand.name }} binding", () => {
	const headerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-header-shell-definition.tsx",
	);
	assert.match(headerSource, /brandLabel: createPhotonLocalizedDefault/);
	assert.match(headerSource, /\{\{\s*brand\.name\s*\}\}/);
});

test("Route context primitive: types, helper, system contribution", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/route-context.ts",
	);
	const fieldsSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/route-context-fields.ts",
	);
	const systemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system.tsx",
	);

	assert.match(typesSource, /PhotonRouteContextField/);
	assert.match(typesSource, /routePatterns\?: string\[\]/);
	assert.match(helperSource, /matchRoutePattern/);
	assert.match(helperSource, /resolveRouteContext/);
	assert.match(helperSource, /PHOTON_ROUTE_CONTEXT_SCOPE = "route"/);
	assert.match(fieldsSource, /path:\s*"slug"/);
	assert.match(fieldsSource, /path:\s*"city"/);
	assert.match(fieldsSource, /defaultValue:\s*"almaty"/);
	assert.match(systemSource, /routeContextFields:\s*photonSystemRouteContextFields/);
});

test("Site data resolver supports route scope", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/site-data.ts",
	);
	assert.match(helperSource, /PHOTON_ROUTE_CONTEXT_SCOPE/);
	assert.match(helperSource, /routeContext\?: Record<string, unknown>/);
});

test("EditableText threads route context into binding resolver", () => {
	const sharedSource = readSource(
		"pkg/npm/photon-foundation/photon/src/components/editable/shared.ts",
	);
	const editableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/components/editable/editable-text.tsx",
	);
	assert.match(sharedSource, /usePhotonRouteContext/);
	assert.match(sharedSource, /routeContext/);
	assert.match(editableSource, /useResolvedFieldValue/);
});

test("Server matches packaged document by routePatterns", () => {
	const packagedSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/packaged-documents.ts",
	);
	assert.match(packagedSource, /matchRoutePattern/);
	assert.match(packagedSource, /routePatterns/);
});

test("Demo products document declares routePatterns with city + slug", () => {
	const docSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/products-document.ts",
	);
	assert.match(docSource, /\/products\/:slug/);
	assert.match(docSource, /\/:city\/products\/:slug/);
	assert.match(docSource, /\{\{\s*route\.city\s*\}\}/);
	assert.match(docSource, /\{\{\s*route\.slug\s*\}\}/);
});

test("SiteDataBindingPicker exposes route fields section", () => {
	const pickerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/site-data-binding-picker.tsx",
	);
	assert.match(pickerSource, /routeContextFields/);
	assert.match(pickerSource, /photon-bind-to-data-option-route-/);
});

test("Public PhotonPublicPage forwards routeContextFields and routeContextValues to PhotonProvider", () => {
	const publicSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	const contextSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-context.tsx",
	);
	assert.match(publicSource, /routeContextFields\?: PhotonRouteContextField/);
	assert.match(publicSource, /routeContextValues\?: Record<string, unknown>/);
	assert.match(publicSource, /routeContextFields=\{routeContextFields\}/);
	assert.match(publicSource, /routeContextValues=\{routeContextValues\}/);
	assert.match(contextSource, /routeContextFields\?: PhotonRouteContextField/);
});

test("photon-nextjs computes routeContextValues from current path and forwards to PhotonPublicNextPage", () => {
	const clientAppSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx",
	);
	const nextPageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-public-next-page.tsx",
	);
	assert.match(clientAppSource, /resolveRouteContext/);
	assert.match(
		clientAppSource,
		/publicRuntime\.routeContextFields/,
	);
	assert.match(nextPageSource, /routeContextFields\?: PhotonRouteContextField/);
	assert.match(nextPageSource, /routeContextValues=\{routeContextValues\}/);
});

test("EditableTextarea and EditableRichText resolve site data and route bindings", () => {
	const textareaSource = readSource(
		"pkg/npm/photon-foundation/photon/src/components/editable/editable-textarea.tsx",
	);
	const richTextSource = readSource(
		"pkg/npm/photon-foundation/photon/src/components/editable/editable-rich-text.tsx",
	);
	for (const source of [textareaSource, richTextSource]) {
		assert.match(source, /useResolvedFieldValue/);
	}
});

test("Site data resolver supports locale layer override", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/site-data.ts",
	);
	assert.match(helperSource, /PHOTON_SITE_DATA_BY_LOCALE_SETTING_KEY = "dataByLocale"/);
	assert.match(helperSource, /localeSitePath/);
	assert.match(helperSource, /options\?: \{ locale\?: string \| null \}/);
});

test("Photon system search condition evaluators read live runtime state", () => {
	const surfaceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/site-interaction-surfaces.ts",
	);
	assert.match(surfaceSource, /searchState\.query/);
	assert.match(surfaceSource, /searchState\.results/);
	assert.match(surfaceSource, /searchState\.isProviderAvailable/);
	assert.doesNotMatch(surfaceSource, /"search\.queryIsEmpty":\s*\(\)\s*=>\s*null/);
});

test("auth-photon owns auth.dialog surface renderer factory (IoC inversion)", () => {
	const factorySource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/auth-dialog-renderer.tsx",
	);
	const publicSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/public.tsx",
	);
	const indexSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/index.ts",
	);
	const surfacesSource = readSource(
		"pkg/npm/auth-foundation/auth-photon/src/surfaces.ts",
	);
	const hostSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx",
	);

	assert.match(factorySource, /createAuthDialogSurfaceRenderer/);
	assert.match(factorySource, /AuthDialogCanvasStage/);
	assert.match(factorySource, /AuthDialogInlinePreview/);
	assert.match(factorySource, /builder-canvas-stage/);
	assert.match(factorySource, /builder-inline/);
	assert.match(factorySource, /editableField/);

	assert.match(publicSource, /createAuthDialogSurfaceRenderer/);
	assert.match(indexSource, /createAuthDialogSurfaceRenderer/);

	for (const path of [
		"googleButtonLabel",
		"dividerLabel",
		"emailLabel",
		"emailPlaceholder",
		"passwordLabel",
		"passwordPlaceholder",
		"submitLabel",
		"forgotPasswordLabel",
		"termsLabel",
		"registerPromptLabel",
		"registerLinkLabel",
		"authenticatedTitle",
		"accountMenuLabel",
		"signOutLabel",
	]) {
		assert.match(
			surfacesSource,
			new RegExp(`path:\\s*"${path}"`),
			`auth.dialog surface must declare editable field "${path}"`,
		);
	}

	assert.doesNotMatch(
		hostSource,
		/Continue with Google|or continue with email|email@example\.com/,
		"photon-nextjs must not hardcode auth-domain UI labels",
	);
	assert.doesNotMatch(
		hostSource,
		/renderAuthDialogCanvasStage|renderAuthDialogInlinePreview/,
		"photon-nextjs must not own auth dialog builder previews",
	);
	assert.match(
		hostSource,
		/adminInteractionSurfaceRenderers/,
		"photon-nextjs must accept host-provided surface renderer factories",
	);
	assert.match(
		hostSource,
		/publicInteractionSurfaceRenderers/,
		"photon-nextjs must accept host-provided surface renderer factories",
	);
});

test("Demo wires auth.dialog renderer through dependency injection", () => {
	const demoPath = path.resolve(
		contractsDir,
		"..",
		"..",
		"..",
		"demo",
		"nextjs",
		"src",
		"application",
		"photon",
		"runtime",
		"client-app.tsx",
	);
	if (!fs.existsSync(demoPath)) {
		// Demo may not be checked out in isolated test runs; skip silently.
		return;
	}
	const demoClientAppSource = fs.readFileSync(demoPath, "utf8");
	assert.match(
		demoClientAppSource,
		/createAuthDialogSurfaceRenderer/,
		"Demo client-app must compose auth-photon factory",
	);
	assert.match(
		demoClientAppSource,
		/adminInteractionSurfaceRenderers/,
	);
	assert.match(
		demoClientAppSource,
		/publicInteractionSurfaceRenderers/,
	);
});

test("Canvas trigger stage delegates to surface renderer in builder-canvas-stage mode", () => {
	const stageSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-trigger-stage.tsx",
	);
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);

	assert.match(stageSource, /previewMode="builder-canvas-stage"/);
	assert.match(stageSource, /editableField/);
	assert.match(stageSource, /usePhotonI18n/);
	assert.match(typesSource, /builder-canvas-stage/);
	assert.match(typesSource, /editableField\?:\s*PhotonInteractionSurfaceEditableFieldRenderer/);
	assert.match(
		typesSource,
		/MUST NOT open a real dialog/,
		"types.ts must document previewMode contract",
	);
});

test("Inspector trigger tab no longer duplicates canvas surface preview", () => {
	const tabSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-trigger-tab.tsx",
	);

	assert.doesNotMatch(
		tabSource,
		/SurfaceRenderer/,
		"Inspector tab must not render surface previews; canvas owns visual preview",
	);
	assert.doesNotMatch(
		tabSource,
		/previewScenarios|setSelectedScenarioId/,
		"Scenario picker belongs on canvas, not in inspector",
	);
	assert.doesNotMatch(
		tabSource,
		/PhotonFieldEditorList/,
		"Raw fields editor belongs in Block tab; inspector trigger tab keeps only action+policies",
	);
	assert.match(tabSource, /Action/);
	assert.match(
		tabSource,
		/<TriggerActionFlow|Raw policies \(debug\)/,
		"action+policies still surfaced via TriggerActionFlow chain view (with debug collapse)",
	);
});

test("Trigger overlay chip exposes settings icon to open inspector trigger tab", () => {
	const overlaySource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/trigger-overlay.tsx",
	);
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	const inspectorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-panel.tsx",
	);

	// Chip body (toggle) must call selectCanvasTriggerStage; settings icon must call selectInspectorTrigger.
	assert.match(overlaySource, /Settings2/);
	assert.match(overlaySource, /photon-trigger-overlay-toggle-/);
	assert.match(overlaySource, /photon-trigger-overlay-open-/);
	// toggle handler body: selectCanvasTriggerStage appears within its own callback (< 160 chars from onToggleStage)
	assert.match(overlaySource, /onToggleStage[\s\S]{0,160}selectCanvasTriggerStage/);
	// settings icon handler: selectInspectorTrigger appears within its own callback (< 100 chars from onOpenInspector)
	assert.match(overlaySource, /onOpenInspector[\s\S]{0,100}selectInspectorTrigger/);
	// toggle handler ends before selectInspectorTrigger (> 160 chars away — body fits in 160)
	assert.doesNotMatch(
		overlaySource,
		/onToggleStage[\s\S]{0,160}selectInspectorTrigger/,
		"toggle handler must not touch inspector trigger tab",
	);
	// settings icon handler ends before selectCanvasTriggerStage (> 60 chars away)
	assert.doesNotMatch(
		overlaySource,
		/onOpenInspector[\s\S]{0,60}selectCanvasTriggerStage/,
		"settings icon handler must not touch canvas stage",
	);

	// Store keeps the two IDs separate.
	assert.match(storeSource, /selectedInspectorTriggerId/);
	assert.match(storeSource, /selectInspectorTrigger:/);
	assert.match(storeSource, /selectedCanvasTriggerStageId/);
	assert.match(storeSource, /selectCanvasTriggerStage:/);

	// selectBlock resets both only when switching blocks — guard ensures same-block re-selection is a no-op reset.
	assert.match(
		storeSource,
		/selectedCanvasTriggerStageId:[\s\S]{0,200}selectedCanvasTriggerStageId[\s\S]{0,50}null/,
	);

	assert.match(inspectorSource, /useInspectorTriggerSlots/);
	// Trigger sub-tabs now live under the Surfaces top tab.
	assert.match(inspectorSource, /photon-inspector-surfaces-tab-/);
	assert.match(inspectorSource, /InspectorTriggerTab/);
});

test("Canvas stage overrides are stored in canvasStageOverrides, not inside triggerBindings shape", () => {
	const stageSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-trigger-stage.tsx",
	);
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const triggerTabSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-trigger-tab.tsx",
	);

	// Stage writes to the dedicated canvasStageOverrides setting key.
	assert.match(stageSource, /canvasStageOverrides/);
	assert.doesNotMatch(
		stageSource,
		/statesOverrides/,
		"canvas stage must not reference removed statesOverrides field",
	);

	// PhotonInteractionTriggerBinding must not have statesOverrides.
	assert.doesNotMatch(
		typesSource,
		/PhotonInteractionTriggerBinding[\s\S]{0,400}statesOverrides/,
		"statesOverrides must be removed from PhotonInteractionTriggerBinding",
	);
	// PhotonInteractionSettings carries canvasStageOverrides.
	assert.match(typesSource, /canvasStageOverrides\?:/);

	// guardInstanceIds carries a @deprecated annotation.
	assert.match(typesSource, /@deprecated[\s\S]{0,300}guardInstanceIds/);

	// Inspector reset clears canvasStageOverrides for the slot.
	assert.match(triggerTabSource, /canvasStageOverrides/);
	assert.doesNotMatch(
		triggerTabSource,
		/statesOverrides/,
		"inspector tab must not reference removed statesOverrides field",
	);
});

test("Inspector field editor exposes binding picker for rich-text fields", () => {
	const editorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/field-editor.tsx",
	);
	assert.match(
		editorSource,
		/field\.kind === "rich-text"[\s\S]*?SiteDataBindingPicker/,
	);
});

test("FormSchema primitive: type, collector, runtime field, system contribution", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const formsTypesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/forms/types.ts",
	);
	const installableSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/installable.ts",
	);
	const runtimeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/runtime.ts",
	);
	const schemasSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system/site/form-schemas.ts",
	);
	const systemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/modules/system.tsx",
	);

	assert.match(formsTypesSource, /PhotonFormSchemaDescriptor/);
	assert.match(typesSource, /formSchemas\?: PhotonFormSchemaDescriptor\[\]/);
	assert.match(typesSource, /formSchemas: PhotonFormSchemaDescriptor\[\]/);
	assert.match(installableSource, /collectPhotonFormSchemas/);
	assert.match(runtimeSource, /formSchemas: collectPhotonFormSchemas/);
	assert.match(schemasSource, /id:\s*"photon\.contact"/);
	assert.match(schemasSource, /id:\s*"photon\.newsletter"/);
	assert.match(systemSource, /formSchemas:\s*photonSystemFormSchemas/);
});

test("Form helpers expose schema-to-definition adapter and lookup", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/forms/helpers.ts",
	);
	assert.match(helperSource, /photonFormSchemaToDefinition/);
	assert.match(helperSource, /findPhotonFormSchema/);
});

test("Trigger overlay renders compact action chain on selected blocks", () => {
	const overlaySource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/trigger-overlay.tsx",
	);
	const blockItemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-block-item.tsx",
	);
	assert.match(overlaySource, /buildActionPlan/);
	assert.match(overlaySource, /resolvePhotonBlockInteractionSlots/);
	assert.match(overlaySource, /photon-trigger-overlay-/);
	assert.match(blockItemSource, /<TriggerOverlay/);
});

test("Inspector ships Block / Surfaces / Layout / Page top tabs (no inner group tab strip)", () => {
	const inspectorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-panel.tsx",
	);
	assert.match(inspectorSource, /orderInspectorGroupKeys/);
	// Top-level tabs use stable testids so the tabstrip is contract-stable.
	assert.match(inspectorSource, /photon-inspector-tab-\$\{tab\.key\}/);
	// All four logical tab keys must be defined in the tab descriptor list.
	assert.match(inspectorSource, /key:\s*"block"\s+as const/);
	assert.match(inspectorSource, /key:\s*"surfaces"\s+as const/);
	assert.match(inspectorSource, /key:\s*"layout"\s+as const/);
	assert.match(inspectorSource, /key:\s*"page"\s+as const/);
	// Surfaces tab hosts the trigger sub-tabs that used to live at the top.
	assert.match(inspectorSource, /photon-inspector-surfaces-tab-/);
	// Layout tab renders the layout group as its own panel.
	assert.match(inspectorSource, /photon-inspector-layout-panel/);
	// The dedicated inner-group tab strip and the locale switch are gone.
	assert.doesNotMatch(inspectorSource, /photon-inspector-group-tabs/);
	assert.doesNotMatch(inspectorSource, /photon-inspector-group-tab-/);
	assert.doesNotMatch(inspectorSource, /editableLocales\.map/);
	assert.match(inspectorSource, /role="tab(?:list)?"/);
	assert.match(inspectorSource, /aria-selected/);
});

test("PhotonBlockDefinition declares previewScenarios and states for block-level state model", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	assert.match(
		typesSource,
		/PhotonBlockDefinition[\s\S]{0,1500}previewScenarios\?:[\s\S]{0,80}PhotonInteractionPreviewScenario/,
		"PhotonBlockDefinition must accept previewScenarios for builder canvas state-switcher",
	);
	assert.match(
		typesSource,
		/PhotonBlockDefinition[\s\S]{0,1500}states\?:[\s\S]{0,80}PhotonActionStateDefinition/,
		"PhotonBlockDefinition must accept states for condition-driven runtime state selection",
	);
});

test("resolvePhotonBlockActiveState helper exists and is exported via public.tsx", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/block-active-state.ts",
	);
	const publicSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	assert.match(helperSource, /export const resolvePhotonBlockActiveState/);
	assert.match(helperSource, /PhotonBlockActiveStateResolution/);
	assert.match(
		helperSource,
		/source: "preview" \| "condition" \| "default-server" \| "fallback" \| "none"/,
		"resolution must declare source for debugging",
	);
	assert.match(publicSource, /resolvePhotonBlockActiveState/);
	assert.match(publicSource, /usePhotonBlockActiveState/);
});

test("usePhotonBlockActiveState hook is exposed in both builder and public contexts", () => {
	const builderContext = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-context.tsx",
	);
	const publicContext = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-public-context.tsx",
	);
	assert.match(builderContext, /export const usePhotonBlockActiveState/);
	assert.match(publicContext, /export const usePhotonBlockActiveState/);
	assert.match(
		builderContext,
		/blockPreviewScenarios\[blockId\]/,
		"builder hook must read builder preview override from store",
	);
});

test("photon-store carries blockPreviewScenarios and setBlockPreviewScenario action", () => {
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	assert.match(storeSource, /blockPreviewScenarios: Record<string, string>/);
	assert.match(storeSource, /setBlockPreviewScenario:/);
	assert.match(
		storeSource,
		/blockPreviewScenarios: \{\}/,
		"store must initialise blockPreviewScenarios to empty record",
	);
});

test("BlockPreviewScenariosPicker is mounted in inspector block tab", () => {
	const inspectorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-panel.tsx",
	);
	const pickerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/block-preview-scenarios-picker.tsx",
	);
	assert.match(inspectorSource, /<BlockPreviewScenariosPicker/);
	assert.match(pickerSource, /photon-block-preview-scenarios-picker/);
	assert.match(
		pickerSource,
		/setBlockPreviewScenario\(block\.id, null\)/,
		"picker must offer Auto button to clear preview override",
	);
});

test("executePhotonInteractionTriggerSlot wires buildActionPlan after guard evaluation and surfaces prerequisite-required", () => {
	const interactionsSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/interactions.ts",
	);
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	assert.match(
		interactionsSource,
		/buildActionPlan|planPhotonInteractionTriggerSlot/,
		"executor must consult buildActionPlan",
	);
	assert.match(
		interactionsSource,
		/mapGuardsToActionPolicies/,
		"executor must bridge slot guards into the policy plan",
	);
	assert.match(
		interactionsSource,
		/status: "prerequisite-required"/,
		"executor must report prerequisite-required when a prereq step opened",
	);
	assert.match(
		typesSource,
		/PhotonInteractionExecutionStatus[\s\S]{0,200}prerequisite-required/,
		"prerequisite-required must be part of the execution status union",
	);
	assert.match(
		typesSource,
		/PhotonInteractionExecutionPlanMeta[\s\S]{0,300}previousStepCount/,
		"plan meta carries previousStepCount for re-evaluation",
	);
});

test("photon-store tracks pendingActionPlan and re-evaluates plan when interaction surface closes", () => {
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	assert.match(storeSource, /pendingActionPlan:/);
	assert.match(
		storeSource,
		/transitionInteractionSurface[\s\S]{0,2000}planPhotonInteractionTriggerSlot/,
		"transition helper must rebuild the plan to detect progress vs cancellation",
	);
	assert.match(
		storeSource,
		/refreshedPlan\.steps\.length === 0[\s\S]{0,200}executeInteractionAction\(pending\.targetAction\)/,
		"target action must execute when refreshed plan has no remaining prereqs",
	);
	assert.match(
		storeSource,
		/refreshedPlan\.steps\.length < pending\.previousStepCount/,
		"progress detection compares step count, not just first step id",
	);
});

test("Inspector trigger tab presents slot guards as bridge policies, not as a Guards section", () => {
	const triggerTabSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-trigger-tab.tsx",
	);
	assert.match(
		triggerTabSource,
		/mapGuardsToActionPolicies/,
		"trigger tab must adapt slot guards via the policy bridge",
	);
	assert.match(
		triggerTabSource,
		/bridge:guard:/,
		"PolicyRow must visually distinguish bridge policies as legacy guards",
	);
	assert.doesNotMatch(
		triggerTabSource,
		/[Gg]uards section|aria-label="Guards"/,
		"trigger tab must not render a standalone Guards UI section",
	);
});

test("photon-store exposes completeInteractionSurface that re-uses pending plan continuation logic", () => {
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	assert.match(storeSource, /completeInteractionSurface: \(\) => void/);
	assert.match(
		storeSource,
		/completeInteractionSurface:[\s\S]{0,200}transitionInteractionSurface\(\{[\s\S]{0,80}reason: 'success'/,
		"completeInteractionSurface must reuse the shared transition helper with reason 'success'",
	);
	assert.match(
		storeSource,
		/closeInteractionSurface:[\s\S]{0,200}transitionInteractionSurface\(\{[\s\S]{0,80}reason: 'cancel'/,
		"closeInteractionSurface must reuse the same helper with reason 'cancel'",
	);
});

test("photon-store carries selectedInteractionInstanceId for inspector ↔ surface navigation", () => {
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	assert.match(storeSource, /selectedInteractionInstanceId: string \| null/);
	assert.match(storeSource, /selectInteractionInstance:/);
	assert.match(
		storeSource,
		/selectedInteractionInstanceId: null/,
		"store must initialise selectedInteractionInstanceId to null",
	);
});

test("TriggerActionFlow renders a readable cascade and supports policy ↔ instance inline editing", () => {
	const flowSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/trigger-action-flow.tsx",
	);
	const triggerTabSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-trigger-tab.tsx",
	);
	assert.match(flowSource, /planPhotonInteractionTriggerSlot/);
	assert.match(
		flowSource,
		/instancePropPreview/,
		"flow must surface instance copy inline (title/description/label)",
	);
	assert.match(
		flowSource,
		/selectInteractionInstance/,
		"Open instance button wires through the store action",
	);
	assert.match(
		flowSource,
		/photon-trigger-action-flow-target/,
		"target row has a stable testid",
	);
	assert.match(
		flowSource,
		/photon-trigger-action-flow-step-/,
		"prerequisite rows have stable testids",
	);
	assert.match(triggerTabSource, /<TriggerActionFlow slot=\{slot\}/);
});

test("photon-studio-inner auto-switches builder to interactions when selectedInteractionInstanceId is set", () => {
	const innerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/photon-studio/photon-studio-inner.tsx",
	);
	assert.match(
		innerSource,
		/selectedInteractionInstanceId[\s\S]{0,400}setBuilderSurfaceMode\("interactions"\)/,
		"effect must switch builder surface to interactions",
	);
	assert.match(
		innerSource,
		/setSelectedInteractionSurfaceId\(selectedInteractionInstanceId\)/,
		"selected instance id mirrored into local surface selection",
	);
	assert.match(
		innerSource,
		/selectInteractionInstance\(null\)/,
		"store action consumed (cleared) after navigation applied to avoid loops",
	);
});

test("interaction-surfaces-surface scrolls into selected instance via data-instance-id attribute", () => {
	const surfaceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/interaction-surfaces-surface/interaction-surfaces-surface.tsx",
	);
	assert.match(surfaceSource, /data-instance-id=\{instance\.id\}/);
	assert.match(
		surfaceSource,
		/scrollIntoView\(\{ behavior: "smooth", block: "nearest" \}\)/,
	);
	assert.match(
		surfaceSource,
		/instanceListRef/,
		"ref attached to instance list container",
	);
});

test("TriggerActionFlow exposes inline editable instance props (text/number/boolean) and writes via updateSiteSettingValue", () => {
	const flowSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/trigger-action-flow.tsx",
	);
	assert.match(flowSource, /editableInstanceProps/);
	assert.match(
		flowSource,
		/handleUpdateInstanceProp[\s\S]{0,1000}updateSiteSettingValue\(/,
		"handler must persist via updateSiteSettingValue",
	);
	assert.match(
		flowSource,
		/PHOTON_INTERACTIONS_SITE_SETTING_KEY[\s\S]{0,400}actionInstances/,
		"writes target the actionInstances site settings path",
	);
	assert.match(flowSource, /photon-trigger-action-flow-prop-/);
});

test("photon-store exposes setFieldBinding writing PhotonFieldBinding objects to block.bindings", () => {
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	assert.match(
		storeSource,
		/setFieldBinding:[\s\S]{0,400}binding: PhotonFieldBinding \| null/,
	);
	assert.match(
		storeSource,
		/setFieldBinding: \(blockId, path, binding\) =>/,
	);
	assert.match(
		storeSource,
		/getPhotonFieldBinding\(state, blockId, path\)/,
		"identity check must compare against current binding before mutating",
	);
});

test("FieldEditor surfaces field-level binding controls (pill + Unbind, or picker when not bound)", () => {
	const editorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/field-editor.tsx",
	);
	assert.match(editorSource, /setFieldBinding/);
	assert.match(editorSource, /photon-field-binding-pill-/);
	assert.match(editorSource, /photon-field-binding-unbind-/);
	assert.match(
		editorSource,
		/<SiteDataBindingPicker[\s\S]{0,200}mode="field"/,
		"picker invoked in field-mode (object binding) when no binding exists",
	);
});

test("SiteDataBindingPicker supports both string and field modes via discriminated union", () => {
	const pickerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/site-data-binding-picker.tsx",
	);
	assert.match(pickerSource, /mode\?: "string"/);
	assert.match(pickerSource, /mode: "field"/);
	assert.match(
		pickerSource,
		/onPick: \(binding: PhotonFieldBinding\) => void/,
		"field mode emits PhotonFieldBinding object",
	);
	assert.match(pickerSource, /photon-bind-to-field-button/);
});

test("PhotonInteractionSurfaceRendererProps declares onComplete success signal", () => {
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const hostSource = readSource(
		"pkg/npm/photon-foundation/photon/src/interaction-surfaces/photon-interaction-surface-host.tsx",
	);
	const contextSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-context.tsx",
	);
	assert.match(
		typesSource,
		/PhotonInteractionSurfaceRendererProps[\s\S]{0,800}onComplete\?: \(\) => void/,
		"renderer contract must include optional onComplete callback",
	);
	assert.match(
		hostSource,
		/onComplete=\{onComplete\}/,
		"host forwards onComplete to renderer",
	);
	assert.match(
		contextSource,
		/onComplete=\{completeInteractionSurface\}/,
		"store host wires completeInteractionSurface as onComplete",
	);
});

test("photon-nextjs auth.dialog renderer wires onSuccess to onComplete (with onOpenChange fallback)", () => {
	const clientApp = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx",
	);
	assert.match(
		clientApp,
		/onComplete,?[\s\S]{0,80}\}: PhotonInteractionSurfaceRendererProps/,
		"renderer destructures onComplete from props",
	);
	assert.match(
		clientApp,
		/if \(onComplete\)[\s\S]{0,80}onComplete\(\)[\s\S]{0,80}else[\s\S]{0,80}onOpenChange\(false\)/,
		"success branch prefers onComplete, falls back to onOpenChange(false)",
	);
});

test("photon-store closeInteractionSurface is strict-clear (cancellation), completeInteractionSurface re-evaluates", () => {
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	// Cancel branch (strict-clear) must live inside the shared transition helper
	// and clear both activeInteractionSurface and pendingActionPlan in one set.
	assert.match(
		storeSource,
		/case 'cancel':[\s\S]{0,200}set\(\{\s*activeInteractionSurface: null,\s*pendingActionPlan: null,/,
		"cancel branch must clear activeInteractionSurface and pendingActionPlan in one set",
	);
	// Success branch must re-evaluate via planPhotonInteractionTriggerSlot.
	assert.match(
		storeSource,
		/case 'success':[\s\S]{0,2000}planPhotonInteractionTriggerSlot/,
		"success branch re-evaluates the pending plan",
	);
	// Public wrappers stay thin — close and complete delegate to the helper.
	assert.match(
		storeSource,
		/closeInteractionSurface: \(\) => \{\s*transitionInteractionSurface\(\{ get, set, reason: 'cancel' \}\);\s*\}/,
		"closeInteractionSurface is a thin wrapper over transitionInteractionSurface(cancel)",
	);
	assert.match(
		storeSource,
		/completeInteractionSurface: \(\) => \{\s*transitionInteractionSurface\(\{ get, set, reason: 'success' \}\);\s*\}/,
		"completeInteractionSurface is a thin wrapper over transitionInteractionSurface(success)",
	);
});

test("SiteDataBindingPicker offers adapter step in field mode when registry has bindingAdapters", () => {
	const pickerSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/site-data-binding-picker.tsx",
	);
	assert.match(pickerSource, /adapterKeys/);
	assert.match(pickerSource, /pendingPick/);
	assert.match(pickerSource, /photon-bind-to-field-adapter-picker/);
	assert.match(pickerSource, /photon-bind-to-field-adapter-none/);
	assert.match(
		pickerSource,
		/registry\.bindingAdapters\?\.keys\?\.\(\)/,
		"adapter list pulled from registry.bindingAdapters",
	);
});

test("FieldEditor shows binding pill with adapter suffix when adapter is set", () => {
	const editorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/field-editor.tsx",
	);
	assert.match(editorSource, /photon-field-binding-adapter-/);
	assert.match(
		editorSource,
		/fieldBinding\.adapter[\s\S]{0,400}\{fieldBinding\.adapter\}/,
		"pill renders the adapter id when adapter present",
	);
});

test("resolvePhotonDocumentForRoute helper exists and is exported via public.tsx", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/route-family.ts",
	);
	const publicSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	assert.match(helperSource, /export const resolvePhotonDocumentForRoute/);
	assert.match(
		helperSource,
		/source: "exact"[\s\S]{0,500}source: "pattern"/,
		"resolution must distinguish exact vs pattern source",
	);
	assert.match(publicSource, /resolvePhotonDocumentForRoute/);
});

test("RouteFamilyEditor + updateDocumentMetadata wired in inspector and store", () => {
	const editorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/route-family-editor.tsx",
	);
	const storeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/context/photon-store.ts",
	);
	const inspectorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-panel.tsx",
	);
	assert.match(editorSource, /photon-route-family-editor/);
	assert.match(editorSource, /updateDocumentMetadata/);
	assert.match(editorSource, /document\.routePatterns/);
	assert.match(storeSource, /updateDocumentMetadata: \(patch\) =>/);
	assert.match(inspectorSource, /<RouteFamilyEditor/);
});

test("override-resolution exposes full 10-scope cascade ladder per 6.md", () => {
	const cascadeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts",
	);
	const typesSource = readSource(
		"pkg/npm/photon-foundation/photon/src/types.ts",
	);
	const requiredScopes = [
		"package-default",
		"site",
		"locale",
		"route-family",
		"route-context",
		"page",
		"component",
		"action-flow",
		"workspace-draft",
		"user-session",
	];
	for (const scope of requiredScopes) {
		// Object keys can be quoted ("foo-bar") or unquoted (foo). Match either.
		const escaped = scope.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
		const keyPattern = new RegExp(`(["']${escaped}["']|\\b${escaped}\\b)`);
		assert.match(
			cascadeSource,
			keyPattern,
			`PHOTON_CASCADE_SCOPE_ORDER must define scope ${scope}`,
		);
		assert.match(
			typesSource,
			new RegExp(`["']${escaped}["']`),
			`PhotonActionPolicyScope union must include ${scope}`,
		);
	}
});

test("override-resolution exposes generic cascade helpers (sort/dedupe/conflict detection)", () => {
	const cascadeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts",
	);
	assert.match(cascadeSource, /export const sortPhotonCascade/);
	assert.match(cascadeSource, /export const dedupePhotonCascadeBy/);
	assert.match(cascadeSource, /export const detectPhotonCascadeConflicts/);
	assert.match(cascadeSource, /export const comparePhotonCascadable/);
	assert.match(
		cascadeSource,
		/PhotonCascadable[\s\S]{0,300}scope: PhotonActionPolicyScope/,
		"generic shape includes scope/priority/packageName",
	);
});

test("override-resolution priority direction: higher value wins (matches 6.md spirit)", () => {
	const cascadeSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/override-resolution.ts",
	);
	assert.match(
		cascadeSource,
		/\(b\.priority \?\? 0\) - \(a\.priority \?\? 0\)/,
		"comparator subtracts a from b so higher priority surfaces first",
	);
});

test("condition-resolution helper exists with SSR-aware evaluator + axis resolver", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/condition-resolution.ts",
	);
	const publicSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	assert.match(helperSource, /export const resolvePhotonConditionAxis/);
	assert.match(helperSource, /export const evaluatePhotonConditionForMode/);
	assert.match(helperSource, /export const resolvePhotonActionStateForMode/);
	assert.match(
		helperSource,
		/PhotonConditionResolutionMode = "server" \| "client" \| "any"/,
	);
	assert.match(publicSource, /resolvePhotonActionStateForMode/);
	assert.match(publicSource, /evaluatePhotonConditionForMode/);
	assert.match(publicSource, /resolvePhotonConditionAxis/);
});

test("resolvePhotonBlockActiveState SSR mode short-circuits client-only conditions and uses defaultServerPreviewState", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/block-active-state.ts",
	);
	assert.match(
		helperSource,
		/mode\?: PhotonConditionResolutionMode/,
		"input must accept resolution mode",
	);
	assert.match(
		helperSource,
		/conditionDefinitions\?: readonly PhotonConditionDefinition\[\]/,
		"input must accept condition definitions for SSR axis lookup",
	);
	assert.match(
		helperSource,
		/defaultServerPreviewStateId/,
		"resolver must honour defaultServerPreviewStateId pointer when no isDefaultServerState",
	);
	assert.match(
		helperSource,
		/evaluatePhotonConditionForMode/,
		"server-mode evaluation delegates to mode-aware evaluator",
	);
});

test("PhotonInspectorDensityProvider exposes a single compact token set", () => {
	const contextSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-density-context.tsx",
	);
	const inspectorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/inspector-panel.tsx",
	);
	assert.match(contextSource, /COMPACT_TOKENS/);
	assert.match(contextSource, /sectionPadding/);
	assert.match(contextSource, /labelGutterWidth/);
	assert.match(contextSource, /rowMinHeight/);
	assert.match(contextSource, /tabClass/);
	assert.match(contextSource, /inputClass/);
	assert.match(contextSource, /export const PhotonInspectorDensityProvider/);
	assert.match(contextSource, /export const usePhotonInspectorDensity/);
	// We retired the comfortable density set — UE-style compact is the
	// only configuration we ship.
	assert.doesNotMatch(
		contextSource,
		/COMFORTABLE_TOKENS/,
		"comfortable token set must be removed (single density)",
	);
	assert.match(
		inspectorSource,
		/<PhotonInspectorDensityProvider/,
		"InspectorPanel must wrap in density provider",
	);
});

test("collectPhotonProfileSeedSiteSettings helper builds canvasStageOverrides + surface instances from defaults", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/profile-seed.ts",
	);
	const publicSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	assert.match(
		helperSource,
		/export const collectPhotonProfileSeedSiteSettings/,
		"profile seed helper must be defined",
	);
	assert.match(
		helperSource,
		/canvasStageOverrides/,
		"seed populates canvasStageOverrides for default scenario",
	);
	assert.match(
		helperSource,
		/interactionSurfaces[\s\S]{0,200}instances/,
		"seed populates interactionSurfaces.instances",
	);
	assert.match(
		helperSource,
		/export const mergePhotonProfileSeedIntoSiteSettings/,
		"seed merge helper preserves caller overrides over defaults",
	);
	assert.match(
		publicSource,
		/collectPhotonProfileSeedSiteSettings/,
		"profile seed helper must be re-exported from public.tsx",
	);
});

test("FieldEditor inline kinds render as single-row label-gutter layout", () => {
	const editorSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/inspector-panel/field-editor.tsx",
	);
	assert.match(editorSource, /usePhotonInspectorDensity/);
	assert.match(
		editorSource,
		/INLINE_FIELD_KINDS/,
		"inline kinds whitelist drives single-row layout",
	);
	assert.match(
		editorSource,
		/tokens\.labelGutterWidth/,
		"inline rows reserve a fixed-width label gutter",
	);
	assert.match(
		editorSource,
		/tokens\.rowMinHeight/,
		"inline rows pin the min height token",
	);
	assert.match(
		editorSource,
		/tokens\.fieldLabelClass/,
		"label class pulled from density tokens",
	);
	assert.match(
		editorSource,
		/data-photon-density-row/,
		"density-aware row marked for downstream styling hooks",
	);
});

test("PhotonComponentDefinition adapter exists, bridges block + surface, and exposes via public.tsx", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/component-definition.ts",
	);
	const publicSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	assert.match(helperSource, /export type PhotonComponentDefinition/);
	assert.match(
		helperSource,
		/kind: "inline" \| "dialog" \| "panel" \| "toast"/,
		"unified kind union must include all mounting strategies",
	);
	assert.match(
		helperSource,
		/export const blockDefinitionAsPhotonComponentDefinition/,
	);
	assert.match(
		helperSource,
		/export const surfaceDefinitionAsPhotonComponentDefinition/,
	);
	assert.match(helperSource, /export const asPhotonComponentDefinition/);
	assert.match(
		helperSource,
		/source: PhotonComponentDefinitionSource/,
		"unified shape must carry source pointer for runtime fall-through",
	);
	assert.match(publicSource, /asPhotonComponentDefinition/);
	assert.match(publicSource, /PhotonComponentDefinition/);
});

test("getPhotonComponentInstanceLabel + collectPhotonComponentSwitchableOptions are generic helpers usable across block/surface", () => {
	const helperSource = readSource(
		"pkg/npm/photon-foundation/photon/src/helpers/component-definition.ts",
	);
	assert.match(helperSource, /export const getPhotonComponentInstanceLabel/);
	assert.match(
		helperSource,
		/export const collectPhotonComponentSwitchableOptions/,
	);
	assert.match(
		helperSource,
		/kind: "scenario" \| "state"/,
		"switchable options must distinguish scenarios from states",
	);
});

test("CanvasBlockStateOverlay renders state chips on selected blocks with previewScenarios or states", () => {
	const overlaySource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-block-state-overlay.tsx",
	);
	const blockItemSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/canvas/canvas-block-item.tsx",
	);
	assert.match(overlaySource, /photon-canvas-block-state-overlay-/);
	assert.match(
		overlaySource,
		/setBlockPreviewScenario\(block\.id, null\)/,
		"overlay offers Auto chip to clear builder preview override",
	);
	assert.match(
		overlaySource,
		/previewScenarios\.length === 0 && states\.length === 0/,
		"overlay must render nothing when block declares no scenarios or states",
	);
	assert.match(blockItemSource, /<CanvasBlockStateOverlay block=\{block\}/);
});
