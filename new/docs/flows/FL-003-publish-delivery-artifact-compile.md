# FL-003: Publish Delivery Artifact Compile

**Serves:** [[UC-002]]  
**Constrained by:** [[D-003]]

## Summary
Execution flow compiling page block manifests into immutable delivery artifacts upon release publish.

## Files Touched
- [new/kotlin/modules/publishing/src/main/kotlin/com/photon/publishing/PublishingAutoConfiguration.kt](file:///home/user/ws/apps/photon/new/kotlin/modules/publishing/src/main/kotlin/com/photon/publishing/PublishingAutoConfiguration.kt)
- [new/kotlin/modules/public-delivery/src/main/kotlin/com/photon/delivery/web/DeliveryControllers.kt](file:///home/user/ws/apps/photon/new/kotlin/modules/public-delivery/src/main/kotlin/com/photon/delivery/web/DeliveryControllers.kt)

## Execution Steps
1. Release publish command is submitted to command gateway.
2. `PublishingAutoConfiguration.kt` verifies permissions and processes domain publish event.
3. Domain publisher gathers page definitions, component references, and global theme configurations.
4. Compiles blocks into an immutable JSON delivery artifact.
5. Persists delivery artifact into storage and updates site current-release pointer.
