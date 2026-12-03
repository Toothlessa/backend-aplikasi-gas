<?php

namespace App\Http\Resources\TitipTabung;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TitipTabungCollection extends ResourceCollection
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => TitipTabungResource::collection($this->collection),
        ];
    }
}
