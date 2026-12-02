<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApiCursorRequest;
use App\Http\Requests\StoreSupportTicketRequest;
use App\Http\Resources\SupportTicketResource;
use App\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Támogatási jegyek a mobil API-n (a webes SupportTicketController és
 * SupportReportController megfelelője). A user a saját jegyeit és az admin
 * válaszait olvassa (a megerősített e-mail-címéről vendégként beküldöttekkel
 * együtt, lásd User::visibleSupportTickets()); a jegyben tovább nem ír. A
 * hibabejelentés és a jegy ugyanaz: egy jegy a category_key-vel (a GYIK-kategóriák
 * kulcsai; elhagyva "Egyéb").
 */
class SupportTicketController extends Controller
{
    /**
     * A saját jegyek, legújabb elöl, kurzoros lapozással (?cursor=, ?limit=; a
     * meta.next_cursor null az utolsó lapon). A kurzor opak, egy korábbi lap
     * next_cursor értéke.
     */
    public function index(ApiCursorRequest $request): AnonymousResourceCollection
    {
        $limit = $request->limit();
        $query = $request->user()->visibleSupportTickets()->with('category')->orderByDesc('id');

        if ($request->cursor() !== null) {
            $query->where('id', '<', $this->decodeCursor($request->cursor()));
        }

        $tickets = $query->limit($limit + 1)->get();
        $page = $tickets->take($limit)->values();

        return SupportTicketResource::collection($page)->additional([
            'meta' => [
                'per_page' => $limit,
                'next_cursor' => $tickets->count() > $limit ? base64_encode((string) $page->last()->id) : null,
            ],
        ]);
    }

    /**
     * Egy jegy az eredeti szöveggel és az admin válaszaival. Más user jegyére
     * (vagy ismeretlen azonosítóra) 404.
     */
    public function show(Request $request, int $id): SupportTicketResource
    {
        return new SupportTicketResource(
            $request->user()->visibleSupportTickets()->with(['category', 'replies'])->findOrFail($id)
        );
    }

    /**
     * Jegy (hibabejelentés) beküldése. A jegy nyelve a kérés nyelve
     * (Accept-Language): az admin ezen a nyelven látja, a fordítás külön gombbal indul.
     */
    public function store(StoreSupportTicketRequest $request, SupportTicketService $tickets): JsonResponse
    {
        $ticket = $tickets->submit($request->user(), $request->validated(), app()->getLocale());

        return (new SupportTicketResource($ticket->load('category')))->response()->setStatusCode(201);
    }

    private function decodeCursor(string $cursor): int
    {
        $id = base64_decode($cursor, true);

        if ($id === false || preg_match('/^[1-9][0-9]{0,17}$/', $id) !== 1) {
            throw ValidationException::withMessages(['cursor' => [__('api-features.invalid_cursor')]]);
        }

        return (int) $id;
    }
}
