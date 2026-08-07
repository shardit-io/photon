<?php

use Illuminate\Support\Facades\Http;
use Init\Qdrant\Client\Qdrant;
use Init\Qdrant\Dtos\Collection\Create\CreateCollectionParams;
use Init\Qdrant\Dtos\Collection\Create\Distance;
use Init\Qdrant\Dtos\Collection\Create\VectorParams;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\Qdrant\Dtos\Points\Upsert\QdrantUpsertPoint;
use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;

it('registers the qdrant client in the container', function () {
    expect(app(Qdrant::class))->toBeInstanceOf(Qdrant::class);
});

it('lists collections', function () {
    Http::fake([
        'http://qdrant:6333/collections' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'collections' => [
                    ['name' => 'test_articles'],
                    ['name' => 'test_users'],
                ],
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->listCollections();

    expect($response->result->collections)->toHaveCount(2)
        ->and($response->result->collections[0]->name)->toBe('test_articles');
});

it('gets collection details', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'green',
                'optimizer_status' => 'ok',
                'segments_count' => 1,
                'points_count' => 5,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->getCollection('articles');

    expect($response->result['status'])->toBe('green')
        ->and($response->result['points_count'])->toBe(5);
});

it('creates a collection with vector params data objects', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => true,
        ]),
    ]);

    $response = app(Qdrant::class)->createCollection(
        'articles',
        CreateCollectionParams::new([
            VectorParams::new('content', 1536, Distance::COSINE),
        ]),
    );

    expect($response->result)->toBeTrue()
        ->and($response->isOk())->toBeTrue();

    Http::assertSent(function ($request) {
        return $request->url() === 'http://qdrant:6333/collections/test_articles'
            && $request->method() === 'PUT'
            && $request['vectors'] === [
                'content' => [
                    'size' => 1536,
                    'distance' => 'Cosine',
                ],
            ];
    });
});

it('upserts points using data objects', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 17,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->upsertPoints('articles', [
        QdrantUpsertPoint::new('article-1', [0.1, 0.2], ['type' => 'post']),
    ]);

    expect($response->result->operation_id)->toBe(17);

    Http::assertSent(function ($request) {
        return $request->url() === 'http://qdrant:6333/collections/test_articles/points'
            && $request->method() === 'PUT'
            && $request['wait'] === true
            && $request['points'] === [
                [
                    'id' => 'article-1',
                    'vector' => [0.1, 0.2],
                    'payload' => ['type' => 'post'],
                ],
            ];
    });
});

it('queries points through the api-aligned alias', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/query' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'points' => [
                    [
                        'id' => 'article-1',
                        'version' => 1,
                        'score' => 0.99,
                        'payload' => ['type' => 'post'],
                        'vector' => null,
                        'shard_key' => null,
                        'order_value' => null,
                    ],
                ],
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->queryPoints('articles', [
        'query' => [0.1, 0.2],
        'limit' => 1,
    ]);

    expect(count($response->result->points))->toBe(1)
        ->and($response->result->points[0]->id)->toBe('article-1');
});

it('keeps backward compatible query alias', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/query' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => ['points' => []],
        ]),
    ]);

    $response = app(Qdrant::class)->query('articles', ['query' => [0.1, 0.2]]);

    expect(count($response->result->points))->toBe(0);
});

it('creates payload indexes from data objects', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/index' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 42,
            ],
        ]),
    ]);

    $responses = app(Qdrant::class)->createPayloadIndexes('articles', [
        PayloadFieldIndex::new('author_id', PayloadFieldIndexSchema::KEYWORD),
    ]);

    expect($responses)->toHaveCount(1)
        ->and($responses[0]->result->operation_id)->toBe(42);
});

it('deletes a collection', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 51,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->deleteCollection('articles');

    expect($response->result->operation_id)->toBe(51);
});

it('retrieves multiple points by ids', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                [
                    'id' => 'article-1',
                    'payload' => ['type' => 'post'],
                    'vector' => ['content' => [0.1, 0.2]],
                    'shard_key' => null,
                    'order_value' => null,
                ],
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->getPoints('articles', [
        'ids' => ['article-1'],
        'with_payload' => true,
        'with_vector' => true,
    ]);

    expect($response->result)->toHaveCount(1)
        ->and($response->result[0]->id)->toBe('article-1')
        ->and($response->result[0]->payload)->toBe(['type' => 'post']);
});

it('retrieves a single point by id', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/article-1' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'id' => 'article-1',
                'payload' => ['type' => 'post'],
                'vector' => ['content' => [0.1, 0.2]],
                'shard_key' => null,
                'order_value' => null,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->getPoint('articles', 'article-1');

    expect($response->result?->id)->toBe('article-1');
});

it('counts points', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/count' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'count' => 13,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->countPoints('articles', ['exact' => true]);

    expect($response->result->count)->toBe(13);
});

it('sets payload for selected points', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/payload' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 61,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->setPayload('articles', [
        'payload' => ['category' => 'news'],
        'points' => ['article-1'],
    ]);

    expect($response->result->operation_id)->toBe(61);
});

it('overwrites payload for selected points', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/payload' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 62,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->overwritePayload('articles', [
        'payload' => ['category' => 'news'],
        'points' => ['article-1'],
    ]);

    expect($response->result->operation_id)->toBe(62);
});

it('deletes payload keys from selected points', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/payload/delete' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 63,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->deletePayload('articles', [
        'keys' => ['category'],
        'points' => ['article-1'],
    ]);

    expect($response->result->operation_id)->toBe(63);
});

it('deletes payload index', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/index/author_id' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 64,
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->deletePayloadIndex('articles', 'author_id');

    expect($response->result->operation_id)->toBe(64);
});

it('batch queries points through the api-aligned alias', function () {
    Http::fake([
        'http://qdrant:6333/collections/test_articles/points/query/batch' => Http::response([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                [
                    'points' => [
                        [
                            'id' => 'article-1',
                            'version' => 1,
                            'score' => 0.95,
                            'payload' => ['type' => 'post'],
                            'vector' => null,
                            'shard_key' => null,
                            'order_value' => null,
                        ],
                    ],
                ],
                [
                    'points' => [
                        [
                            'id' => 'article-1',
                            'version' => 1,
                            'score' => 0.98,
                            'payload' => ['type' => 'post'],
                            'vector' => null,
                            'shard_key' => null,
                            'order_value' => null,
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $response = app(Qdrant::class)->queryBatchPoints('articles', [
        ['query' => [0.1, 0.2], 'limit' => 1],
        ['query' => [0.3, 0.4], 'limit' => 1],
    ]);

    expect(count($response->result->results))->toBe(2)
        ->and($response->result->unique())->toHaveCount(1)
        ->and($response->result->unique()[0]->score)->toBe(0.98);
});
