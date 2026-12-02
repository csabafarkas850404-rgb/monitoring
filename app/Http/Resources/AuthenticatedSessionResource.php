<?php

namespace App\Http\Resources;

use App\DTOs\TokenPair;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A sikeres SMS-es és linkes belépés válasza: status = authenticated, a
 * TokenPairResource mezői, és removed_sign_in_methods (az aktiválatlan fiók
 * átvétele miatt törölt belépési módok; az app erről tájékoztathatja a usert,
 * mint a web figyelmeztetése) - ugyanaz az alak, mint a közösségi belépésé; és
 * linked_provider: a belépő linkkel megerősített közösségi összekötés providere
 * (facebook), vagy null.
 *
 * @mixin TokenPair
 */
class AuthenticatedSessionResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @param  list<string>  $removedSignInMethods
     */
    public function __construct(TokenPair $tokenPair, private readonly array $removedSignInMethods = [], private readonly ?string $linkedProvider = null)
    {
        parent::__construct($tokenPair);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => 'authenticated',
            ...(new TokenPairResource($this->resource))->toArray($request),
            'removed_sign_in_methods' => $this->removedSignInMethods,
            'linked_provider' => $this->linkedProvider,
        ];
    }

    /**
     * Token a válaszban: semmilyen cache-ben nem maradhat.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
