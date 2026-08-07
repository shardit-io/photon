# Qdrant Client TODO

Current package coverage is still narrow compared to the official Qdrant API Reference (`v1.17.x`):

- API Reference index: https://api.qdrant.tech/api-reference
- Collections sample: https://api.qdrant.tech/api-reference/collections/get-collections
- Points sample: https://api.qdrant.tech/api-reference/points/count-points
- Search sample: https://api.qdrant.tech/api-reference/search/query-points
- Search groups sample: https://api.qdrant.tech/api-reference/search/query-points-groups
- Indexes sample: https://api.qdrant.tech/api-reference/indexes/delete-field-index
- Aliases sample: https://api.qdrant.tech/api-reference/aliases/get-collections-aliases
- Snapshots sample: https://api.qdrant.tech/api-reference/snapshots/list-snapshots

Implemented right now:

- `checkCollectionExists()`
- `ensureCollection()`
- `createCollection()`
- `upsertPoints()`
- `deletePoints()`
- `scrollPoints()`
- `queryPoints()` / `query()`
- `queryBatchPoints()` / `batchQuery()`
- `createPayloadIndex()`
- `createPayloadIndexes()`

Below is the remaining backlog inferred from the current official reference and the endpoints already covered here.

## Collections

- `listCollections()` -> `GET /collections`
- `getCollection()` -> `GET /collections/:collection_name`
- `updateCollection()` -> `PATCH /collections/:collection_name`
- `deleteCollection()` -> `DELETE /collections/:collection_name`
- `getCollectionAliases()` or alias helpers via aliases API

## Points

- `getPoint()` / `getPoints()` -> retrieve one or many points
- `countPoints()` -> `POST /collections/:collection_name/points/count`
- `setPayload()`
- `overwritePayload()`
- `deletePayload()`
- `clearPayload()`
- `updateVectors()`
- `deleteVectors()`
- `recommendPoints()` if legacy recommend endpoints are still needed separately from universal query
- `discoverPoints()` if legacy discover endpoints are still needed separately from universal query

## Search

- `queryPointGroups()` -> `POST /collections/:collection_name/points/query/groups`
- `searchPointGroups()` if backward compatibility with older grouped search endpoint is desired
- `searchMatrixOffsets()` / `searchMatrixPairs()`
- typed request DTOs for query/search/filter bodies instead of raw arrays

## Indexes

- `deletePayloadIndex()` -> `DELETE /collections/:collection_name/index/:field_name`

## Aliases

- `listAliases()`
- `updateAliases()` / batch alias operations
- `getCollectionAliases()`

## Snapshots

- collection snapshots:
- `listCollectionSnapshots()`
- `createCollectionSnapshot()`
- `downloadCollectionSnapshot()`
- `deleteCollectionSnapshot()`
- `recoverCollectionFromSnapshot()`
- full storage snapshots:
- `listFullSnapshots()`
- `createFullSnapshot()`
- `downloadFullSnapshot()`
- `deleteFullSnapshot()`
- `recoverFromFullSnapshot()`

## Distributed / Cluster

- `getCollectionClusterInfo()`
- `updateCollectionCluster()`
- shard and replica management helpers

## Service

- `getTelemetry()`
- `getLocks()`
- `postLocks()`
- `getVersion()` / health helpers if exposed by the current service reference

## Beta / Future

- inference-related endpoints if they stay in public API
- auth/api-key support in `Qdrant`
- richer response DTOs for collection details, aliases, snapshots, cluster state
- request DTOs for filters, payload operations, grouped queries, count queries

## Suggested order

1. `deletePayloadIndex()`
2. `listCollections()`, `getCollection()`, `deleteCollection()`
3. `getPoints()`, `countPoints()`, payload mutation endpoints
4. alias endpoints
5. snapshot endpoints
6. grouped query/search endpoints
7. distributed and service endpoints
