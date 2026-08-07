## Cross-Aggregate Reads

`JOIN` is the default for cross-aggregate reads in Photon. If an existing
projection already exposes the columns and relationships needed for a query,
prefer a normal Eloquent query over projector-owned denormalization.

Promote a query to a dedicated denormalized projection only when at least one
of these is true:

- The query is on a hot path and repeated `whereHas` / eager-loading across
  several projection tables is too expensive or too awkward.
- The query needs one stable read surface with projector-owned rows rather
  than ad hoc joins against mutable pivots or lifecycle projections.
- The query must converge under replay even when source events arrive from
  different aggregate streams in different valid orders.

## Composite Projector Pattern

`Init\Photon\VersionedState\CompositeProjector` is the shared base for these
read models.

- Subclasses resolve the affected projection key or keys from one event.
- For each key, they rebuild every row they own from authoritative state.
- Live delivery uses the normal processed-event marker to dedupe retries.
- Replay intentionally bypasses the marker so blue-green rebuilds can truncate
  the read model and re-feed history without clearing marker rows first.

The rebuild boundary matters more than the event payload. A composite projector
 should be able to answer: "given projection key X, which authoritative streams
 do I read and which tables do I rewrite?"

## Sample: Publication Summary

The sample projection in this slice is `publication_summaries` +
`publication_summary_terms`.

- Authoritative stream 1: `publication`
- Authoritative stream 2: `publication_term_membership`
- Rebuild key: `publication_id`
- Owned tables: `publication_summaries`, `publication_summary_terms`

`PublicationSummaryProjector` subscribes to publication lifecycle events and
`PublicationTermMembershipReplaced`. Membership changes are written through the
command bus to the dedicated `publication_term_membership` aggregate, whose
replacement event carries the full category/tag snapshot for one publication.

That full-snapshot rule is deliberate:

- Replacing one publication membership snapshot is naturally idempotent.
- Rebuilds do not depend on incremental add/remove bookkeeping.
- Replay converges whether membership arrives before or after publication
  lifecycle events.

The summary read surface is JOIN-default for category/tag-aware reads:

```php
$summaries = PublicationSummary::query()
    ->whereHas('categories.term', fn ($query) => $query->where('slug', $categorySlug))
    ->with(['publication', 'categories.term', 'tags.term'])
    ->orderByDesc('published_at')
    ->paginate();
```

## ADR Per Query

Every new denormalized cross-aggregate read must record a short ADR at the
query boundary. The ADR should answer:

1. What exact query or screen is being optimized?
2. Why are existing projection joins insufficient?
3. Which aggregate streams are authoritative inputs?
4. What is the rebuild key?
5. Which tables are projector-owned?
6. Why is replay-safe rebuild better than reading a mutable pivot or direct
   host model relation?

If those questions are hard to answer, the read probably should stay a normal
JOIN instead of becoming a new denormalized projection.
