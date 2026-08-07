<?php

namespace Init\Qdrant\Client;

use Init\Qdrant\Dtos\Collection\CheckExists\CheckCollectionExistsResponse;
use Init\Qdrant\Dtos\Collection\Create\CreateCollectionParams;
use Init\Qdrant\Dtos\Collection\Create\CreateCollectionResponse;
use Init\Qdrant\Dtos\Collection\GetCollection\GetCollectionResponse;
use Init\Qdrant\Dtos\Collection\ListCollections\ListCollectionsResponse;
use Init\Qdrant\Dtos\Indexes\CreatePayloadIndexResponse;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\Qdrant\Dtos\Points\Count\QdrantCountPointsResponse;
use Init\Qdrant\Dtos\Points\Delete\QdrantDeletePointsResponse;
use Init\Qdrant\Dtos\Points\Get\QdrantGetPointResponse;
use Init\Qdrant\Dtos\Points\Get\QdrantGetPointsResponse;
use Init\Qdrant\Dtos\Points\Scroll\QdrantScrollPointsResponse;
use Init\Qdrant\Dtos\Points\Upsert\QdrantUpsertPoint;
use Init\Qdrant\Dtos\Points\Upsert\QdrantUpsertResponse;
use Init\Qdrant\Dtos\Search\BatchQuery\QdrantBatchQueryResponse;
use Init\Qdrant\Dtos\Search\Query\QdrantQueryResponse;
use Init\Qdrant\Dtos\Shared\QdrantOperationResponse;
use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Init\Qdrant\Dtos\Shared\QdrantConfigData;
use InvalidArgumentException;

class Qdrant
{
    private readonly string $url;
    private readonly ?string $prefix;

    public function __construct(
        ?string $url,
        ?string $prefix = null,
    ) {
        $this->url = rtrim($url ?? '', '/');
        $this->prefix = $prefix;
    }

    public static function fromConfigData(QdrantConfigData $cfg): static
    {
        return new static($cfg->url, $cfg->prefix);
    }

    public function ensureCollection(string $collectionName, CreateCollectionParams $params): CreateCollectionResponse|CheckCollectionExistsResponse
    {
        $existsRes = $this->checkCollectionExists($collectionName);
        if ($existsRes->result->exists) {
            return $existsRes;
        }

        return $this->createCollection($collectionName, $params);
    }

    public function checkCollectionExists(string $name): CheckCollectionExistsResponse
    {
        $fullUrl = $this->collectionUrl($name) . '/exists';

        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->get($fullUrl);

        return CheckCollectionExistsResponse::fromArray($res->json() ?? []);
    }

    public function listCollections(): ListCollectionsResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->get($this->url . '/collections');

        return ListCollectionsResponse::fromArray($res->json() ?? []);
    }

    public function getCollection(string $collectionName): GetCollectionResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->get($this->collectionUrl($collectionName));

        return GetCollectionResponse::fromArray($res->json() ?? []);
    }

    /**
     * Create a collection.
     *
     * Example:
     * ```php
     * $client->createCollection(
     *     'articles',
     *     CreateCollectionParams::new([
     *         VectorParams::new('content', 1536, Distance::COSINE),
     *     ]),
     * );
     * ```
     */
    public function createCollection(string $collectionName, CreateCollectionParams $params): CreateCollectionResponse
    {
        $payload = [
            'vectors' => $params->vectorParamsToArray(),
        ];

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->put($this->collectionUrl($collectionName), $payload);

        return CreateCollectionResponse::fromArray($response->json() ?? []);
    }

    public function deleteCollection(string $collectionName): QdrantOperationResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->delete($this->collectionUrl($collectionName));

        return QdrantOperationResponse::fromArray($res->json() ?? []);
    }

    /**
     * Upsert points into a collection.
     *
     * Example:
     * ```php
     * $client->upsertPoints('articles', [
     *     QdrantUpsertPoint::new(
     *         id: 'article-1',
     *         vector: [0.12, 0.98, 0.44],
     *         payload: ['title' => 'Hello world'],
     *     ),
     * ]);
     * ```
     *
     * @param array<QdrantUpsertPoint> $points
     */
    public function upsertPoints(string $collectionName, array $points): QdrantUpsertResponse
    {
        $payload = [
            'wait' => true,
            'points' => Arr::map($points, fn(QdrantUpsertPoint $p) => $p->toArray()),
        ];

        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->put($this->collectionUrl($collectionName) . '/points', $payload);

        return QdrantUpsertResponse::fromArray($res->json() ?? []);
    }

    /**
     * Delete points by id.
     *
     * Example:
     * ```php
     * $client->deletePoints('articles', ['article-1', 'article-2']);
     * ```
     *
     * @param array<string|int> $points
     *
     * @throws ConnectionException
     * @throws InvalidArgumentException
     */
    public function deletePoints(string $collectionName, array $points): QdrantDeletePointsResponse
    {
        $payload = [
            'wait' => true,
            'points' => $points,
        ];

        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/delete', $payload);

        return QdrantDeletePointsResponse::fromArray($res->json() ?? []);
    }

    /**
     * Retrieve points by ids.
     *
     * Example:
     * ```php
     * $response = $client->getPoints('articles', [
     *     'ids' => ['article-1', 'article-2'],
     *     'with_payload' => true,
     * ]);
     * ```
     */
    public function getPoints(string $collectionName, array $body): QdrantGetPointsResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points', $body);

        return QdrantGetPointsResponse::fromArray($res->json() ?? []);
    }

    public function getPoint(string $collectionName, string|int $pointId): QdrantGetPointResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->get($this->collectionUrl($collectionName) . '/points/' . $pointId);

        return QdrantGetPointResponse::fromArray($res->json() ?? []);
    }

    /**
     * Count points, optionally with filter.
     *
     * Example:
     * ```php
     * $client->countPoints('articles', ['exact' => true]);
     * ```
     */
    public function countPoints(string $collectionName, array $body = []): QdrantCountPointsResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/count', $body);

        return QdrantCountPointsResponse::fromArray($res->json() ?? []);
    }

    /**
     * Scroll points in a collection.
     *
     * Example:
     * ```php
     * $response = $client->scrollPoints('articles', [
     *     'limit' => 50,
     *     'with_payload' => true,
     *     'with_vector' => false,
     * ]);
     * ```
     */
    public function scrollPoints(string $collectionName, array $body): QdrantScrollPointsResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/scroll', $body);

        return QdrantScrollPointsResponse::fromArray($res->json() ?? []);
    }

    /**
     * @param array<PayloadFieldIndex> $indexes
     * @return array<CreatePayloadIndexResponse>
     */
    public function createPayloadIndexes(string $collectionName, array $indexes): array
    {
        $responses = [];
        foreach ($indexes as $index) {
            $responses[] = $this->createPayloadIndex($collectionName, $index->field_name, $index->field_schema);
        }

        return $responses;
    }

    public function deletePayloadIndex(string $collectionName, string $fieldName): QdrantOperationResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->delete($this->collectionUrl($collectionName) . '/index/' . $fieldName);

        return QdrantOperationResponse::fromArray($res->json() ?? []);
    }

    /**
     * Create a payload index for a collection field.
     *
     * Example:
     * ```php
     * $client->createPayloadIndex('articles', 'author_id', PayloadFieldIndexSchema::KEYWORD);
     * ```
     */
    public function createPayloadIndex(
        string $collectionName,
        string $field_name,
        PayloadFieldIndexSchema $field_schema,
    ): CreatePayloadIndexResponse {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->put($this->collectionUrl($collectionName) . '/index', [
            'field_name' => $field_name,
            'field_schema' => $field_schema->value,
        ]);

        return CreatePayloadIndexResponse::fromArray($res->json() ?? []);
    }

    /**
     * Merge payload fields into selected points.
     */
    public function setPayload(string $collectionName, array $body): QdrantOperationResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/payload', $body);

        return QdrantOperationResponse::fromArray($res->json() ?? []);
    }

    /**
     * Replace payload on selected points.
     */
    public function overwritePayload(string $collectionName, array $body): QdrantOperationResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->put($this->collectionUrl($collectionName) . '/points/payload', $body);

        return QdrantOperationResponse::fromArray($res->json() ?? []);
    }

    /**
     * Delete payload keys from selected points.
     */
    public function deletePayload(string $collectionName, array $body): QdrantOperationResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/payload/delete', $body);

        return QdrantOperationResponse::fromArray($res->json() ?? []);
    }

    /**
     * Query points.
     *
     * Example:
     * ```php
     * $response = $client->queryPoints('articles', [
     *     'query' => [0.12, 0.98, 0.44],
     *     'using' => 'content',
     *     'limit' => 3,
     *     'with_payload' => true,
     * ]);
     * ```
     *
     * @see https://api.qdrant.tech/api-reference/search/query-points
     */
    public function queryPoints(string $collectionName, array $query): QdrantQueryResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/query', $query);

        return QdrantQueryResponse::fromArray($res->json() ?? []);
    }

    /**
     * @deprecated Use queryPoints() instead.
     */
    public function query(string $collectionName, array $query): QdrantQueryResponse
    {
        return $this->queryPoints($collectionName, $query);
    }

    /**
     * Batch query points.
     *
     * Example:
     * ```php
     * $client->queryBatchPoints('articles', [
     *     [
     *         'query' => [0.12, 0.98, 0.44],
     *         'using' => 'content',
     *         'limit' => 3,
     *         'filter' => [
     *             'must' => [
     *                 [
     *                     'key' => 'parent_id',
     *                     'match' => ['value' => 'folder-1'],
     *                 ],
     *             ],
     *         ],
     *     ],
     * ]);
     * ```
     */
    public function queryBatchPoints(string $collectionName, array $searches): QdrantBatchQueryResponse
    {
        $res = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($this->collectionUrl($collectionName) . '/points/query/batch', [
            'searches' => $searches,
        ]);

        $resJson = $res->json();
        if (!is_array($resJson)) {
            throw new InvalidArgumentException('Invalid Qdrant batch query response');
        }

        return QdrantBatchQueryResponse::fromArray($resJson);
    }

    /**
     * @deprecated Use queryBatchPoints() instead.
     */
    public function batchQuery(string $collectionName, array $searches): QdrantBatchQueryResponse
    {
        return $this->queryBatchPoints($collectionName, $searches);
    }

    private function collectionUrl(string $collectionName): string
    {
        return $this->url . '/collections/' . ($this->prefix ?? '') . $collectionName;
    }
}
