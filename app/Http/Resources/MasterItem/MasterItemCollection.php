<?php

namespace App\Http\Resources\MasterItem;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class MasterItemCollection extends ResourceCollection
{
    public function __construct($resource)
    {
        if ($resource instanceof Model) {
            $resource = collect([$resource]);
        }

        parent::__construct($resource);
    }

    /**
     * Transform the resource collection into an array.
     *
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            "data" => MasterItemResource::collection($this->collection)
        ];
    }
}
