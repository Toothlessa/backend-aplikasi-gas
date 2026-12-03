<?php

namespace App\Http\Resources\TitipTabung;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TitipTabungPengambilanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'jumlah' => (int) $this->jumlah,
            'tanggal_ambil' => $this->tanggal_ambil?->format('Y-m-d'),
            'catatan' => $this->catatan,
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'username' => $this->user->username,
            ] : null),
            'voided_at' => $this->voided_at?->format('Y-m-d H:i:s'),
            'void_reason' => $this->void_reason,
            'is_void' => $this->is_void,
        ];
    }
}
