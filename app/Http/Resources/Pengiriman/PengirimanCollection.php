<?php

namespace App\Http\Resources\Pengiriman;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PengirimanCollection extends ResourceCollection
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => PengirimanResource::collection($this->collection),
        ];
    }
}
