<?php

namespace App\Http\Resources;

use App\Models\AccountExport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Az adatexport állapota (POST és GET /api/v1/account/export): státusz
 * (pending, processing, ready, failed), időpontok, méret, és kész, le nem járt
 * fájlnál a letöltés URL-je (Bearer-hitelesített végpont).
 *
 * @property AccountExport $resource
 */
class AccountExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->resource->status->value,
            'requested_at' => $this->resource->requested_at->toIso8601String(),
            'completed_at' => $this->resource->completed_at?->toIso8601String(),
            'expires_at' => $this->resource->expires_at?->toIso8601String(),
            'size_bytes' => $this->resource->size_bytes,
            'download_url' => $this->resource->isDownloadable() ? route('api.v1.account.export.download') : null,
        ];
    }
}
