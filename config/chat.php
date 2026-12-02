<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Üzenet élettartam (TTL)
    |--------------------------------------------------------------------------
    |
    | Ennyi másodpercig maradnak meg az üzenetek a DynamoDB "messages"
    | táblájában, utána a natív DynamoDB TTL automatikusan (ingyenesen,
    | takarító job nélkül) törli őket. Az olvasatlan-számláló Redis-cache-e
    | a legrégebbi olvasatlan üzenet lejártáig él (olvasatlan nélkül ennyi
    | ideig) - lásd App\Services\ChatService::recountUnreadCount().
    */

    'message_ttl_seconds' => env('CHAT_MESSAGE_TTL_SECONDS', 3600),

    /*
    |--------------------------------------------------------------------------
    | Egy beszélgetés lekérdezésekor betöltött üzenetek max. száma
    |--------------------------------------------------------------------------
    |
    | ChatService::getConversation() ennyi (legutóbbi, ill. "before" cursor
    | esetén az annál korábbi) üzenetet ad vissza egy lapon - natív DynamoDB
    | Limit-tel, nem a teljes partíció beolvasása utáni PHP-s vágással. A
    | kliens (resources/js/chat.js) felfelé görgetve tölti be lapokként a
    | korábbi üzeneteket ("load older" - lásd ChatController::messages()
    | "before" paramétere), így egy nagyon aktív (az üzenet-TTL alatt sok
    | üzenetet felhalmozó) beszélgetés megnyitása se töltsön be egyszerre a
    | kelleténél több itemet a memóriába.
    */

    'max_conversation_messages' => env('CHAT_MAX_CONVERSATION_MESSAGES', 20),

    /*
    |--------------------------------------------------------------------------
    | A chat-oldalsáv és a Matches oldal legfeljebb ennyi matchet listáz
    |--------------------------------------------------------------------------
    |
    | MatchesService::getMatchesForUserWithDetails() a legutóbbi aktivitás
    | (utolsó üzenet, ennek hiányában a match ideje) szerinti legfrissebb
    | ennyi matchet adja vissza - a korlátlan (Platinum) havi kerettel egy
    | user matchjei korlátlanul gyűlhetnek, és a lista minden elemére
    | név- és avatar-feloldás jár (a booker-node kiesésekor a chat-oldal ezt
    | 20 mp-enként kéri). Mindkét kliens maga rendez, ugyanígy.
    */

    'max_listed_matches' => (int) env('CHAT_MAX_LISTED_MATCHES', 500),

    // Egy beszélgetésről (match) legfeljebb ennyi másodpercenként megy egy
    // "új üzenet" push ugyanannak a címzettnek - lásd App\Services\
    // PushNotificationService::sendNewMessageNotification(). 0 = minden
    // üzenetre megy push.
    'push_coalesce_seconds' => (int) env('CHAT_PUSH_COALESCE_SECONDS', 60),

    // Ha igaz (alapérték), a natív app tokenjeire akkor is megy push, amikor a
    // usernek épp aktív webes kliense van (nyitott böngészőlap) - az idle lap
    // így nem nyomja el a telefon értesítését. Ha hamis, aktív webes kliens
    // mellett a mobil push elmarad (ritkábban duplázódik az értesítés, de
    // egy tétlenül nyitva felejtett lap miatt kimaradhat) - lásd
    // App\Services\OfflinePushDispatcher.
    'push_mobile_when_web_active' => (bool) env('PUSH_MOBILE_WHEN_WEB_ACTIVE', true),

    /*
    |--------------------------------------------------------------------------
    | Redis pub/sub csatorna prefix
    |--------------------------------------------------------------------------
    |
    | Új üzenet érkezésekor erre a csatornára (prefix + recipient user id)
    | publikálunk egy eseményt, amit egy külső (pl. Node.js) real-time
    | szolgáltatás tud feliratkozva figyelni (websocket push, web notification).
    */

    'notify_channel_prefix' => env('CHAT_NOTIFY_CHANNEL_PREFIX', 'chat:user:'),

    /*
    |--------------------------------------------------------------------------
    | Real-time (booker-node) authentikáció
    |--------------------------------------------------------------------------
    |
    | A böngésző a Node.js real-time réteghez (booker-node) egy itt aláírt,
    | rövid élettartamú tokennel kapcsolódik websocketen - lásd
    | RealtimeAuthService. A "realtime_token_secret"-nek meg kell egyeznie a
    | booker-node projekt WS_AUTH_SECRET env értékével (két külön szolgáltatás
    | közötti, HMAC-SHA256-tal aláírt szerződés, nincs szükség hozzá közös
    | session/cookie-hoz, mert a booker-node egy teljesen külön origin).
    */

    'realtime_token_secret' => env('CHAT_REALTIME_TOKEN_SECRET'),

    // 15 perc: a token csak a websocket-kapcsolódáshoz kell (a már élő
    // kapcsolatot nem bontja a lejárta), a hosszabb élettartammal egy
    // booker-node újraindulás után a kliensek nagy része a meglévő tokenjével
    // csatlakozik vissza - lásd resources/js/realtime.js TOKEN_REUSE_MARGIN_MS.
    'realtime_token_ttl_seconds' => env('CHAT_REALTIME_TOKEN_TTL_SECONDS', 900),

    'realtime_ws_url' => env('CHAT_REALTIME_WS_URL', 'ws://localhost:4010/ws'),

];
