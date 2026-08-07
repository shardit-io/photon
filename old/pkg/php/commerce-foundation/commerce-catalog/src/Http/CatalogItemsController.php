<?php

namespace Init\Commerce\Catalog\Http;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Commerce\Catalog\Http\Resources\PublicCatalogItemResource;
use Init\Commerce\Catalog\Models\CatalogItem;

class CatalogItemsController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return PublicCatalogItemResource::collection(
            CatalogItem::query()
                ->publiclyVisible()
                ->when($search !== '', function ($query) use ($search): void {
                    $needle = mb_strtolower($search);

                    $query->where(function ($query) use ($needle): void {
                        foreach (['name', 'sku', 'description'] as $column) {
                            $query->orWhereRaw("LOWER({$column}) LIKE ?", ["%{$needle}%"]);
                        }
                    });
                })
                ->orderBy('name')
                ->get()
        );
    }

    public function show(CatalogItem $catalogItem): PublicCatalogItemResource
    {
        abort_unless(
            $catalogItem->status->value === 'active' && is_array($catalogItem->current_payload),
            404,
        );

        return new PublicCatalogItemResource($catalogItem);
    }
}
