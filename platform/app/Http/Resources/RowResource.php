<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * B5 ledger and purchase rows as the database holds them (the legacy views
 * read the same columns): decimals stay exact strings, dates their stored
 * text, joined names included. organization_id is never exposed.
 *
 * @property Model $resource
 */
class RowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource->getAttributes();
        unset($row['organization_id']);
        foreach ($this->resource->getRelations() as $name => $related) {
            $row[$name] = $related === null ? null : (is_iterable($related)
                ? self::collection($related)->toArray($request)
                : (new self($related))->toArray($request));
        }

        return $row;
    }
}
