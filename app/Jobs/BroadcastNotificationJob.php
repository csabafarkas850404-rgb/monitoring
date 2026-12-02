<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * "Mindenkinek" küldött admin-értesítés - lásd App\Http\Controllers\Admin\
 * AdminNotificationController::sendToAll(). Aszinkron (nem a webes kérésben fut
 * le), mert userenként egy DynamoDB write + egy Redis publish történik -
 * több ezer usernél ez percekig tartana egy szinkron admin-kérésben.
 *
 * Self-dispatching chunkolt job minta: EGY job-futás csak EGY, legfeljebb
 * `notifications.broadcast_chunk_size` méretű lapot dolgoz fel (id szerint
 * rendezve, `afterId` kurzorral), majd - ha a lap tele volt, tehát
 * valószínűleg van még hátra - eldiszpécseli a KÖVETKEZŐ lap job-ját. Ha egy
 * adott lap feldolgozása közben a job elhal és retry-elődik (lásd $tries),
 * legrosszabb esetben is csak EZ az egy lap (a jelenlegi
 * broadcast_chunk_size, alapból 200 user) kaphatja duplán az értesítést, nem
 * a teljes userbázis - ellentétben a korábbi megoldással, ami egyetlen
 * job-futásban chunkolt végig mindenkin.
 */
class BroadcastNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly string $type,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly ?int $senderAdminId = null,
        public readonly int $afterId = 0,
    ) {}

    public function handle(UserNotificationService $notificationService): void
    {
        $chunkSize = (int) config('notifications.broadcast_chunk_size');

        // User::query() a SoftDeletes miatt már eleve kihagyja a törölt
        // usereket, nincs szükség külön whereNull('deleted_at')-ra.
        // Csak az id kell (pluck), a teljes users sor nem.
        $userIds = User::query()
            ->where('id', '>', $this->afterId)
            ->orderBy('id')
            ->limit($chunkSize)
            ->pluck('id');

        $notificationService->sendToUsers($userIds, $this->type, $this->title, $this->body, $this->url, $this->senderAdminId);

        // Ha kevesebb usert kaptunk, mint a lapméret, ez volt az utolsó lap -
        // ha pont annyit, valószínűleg van még hátra, eldiszpécseljük a
        // következő lapot a most feldolgozott legnagyobb id-től.
        if ($userIds->count() === $chunkSize) {
            self::dispatch($this->type, $this->title, $this->body, $this->url, $this->senderAdminId, $userIds->last());
        }
    }
}
