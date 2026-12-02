<?php

return [

    /*
    |--------------------------------------------------------------------------
    | GYIK-tartalom gyorsítótárazása
    |--------------------------------------------------------------------------
    |
    | App\Services\FaqContentService a DB-ből olvassa, cache-elve; a cache a
    | FaqCategory/FaqItem minden mentésekor ürül.
    */
    'faq' => [
        'cache_key' => 'published_faq_content',
        'cache_ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Hibabejelentő chatbot / ticket-írás korlátok
    |--------------------------------------------------------------------------
    |
    | Ennyi kérdést kell a felhasználónak már feltennie az AI-chatbotnak,
    | mielőtt a "Inkább írok emailt" gomb megjelenik (lásd
    | resources/js/support.js) - csak bejelentkezett usereknél releváns,
    | vendégeknek nincs AI-chatbot hozzáférésük (lásd routes/web.php).
    */
    'min_questions_before_email_option' => 4,

    /*
    |--------------------------------------------------------------------------
    | Hibabejelentés (ticket) chat-átirat korlátai
    |--------------------------------------------------------------------------
    |
    | A ticket mellé a bejelentkezett user AI-chat átirata kerülhet (JSON
    | oszlop). Vendég nem csevegett, nála az átirat tiltott. A korlátok a chat
    | saját korlátaihoz igazodnak (App\Http\Requests\SendSupportChatMessageRequest:
    | üzenet és history-elem legfeljebb 2000 karakter; az AI válasza is 2000-re
    | vágott, lásd SupportChatbotService), az átirat hossza a beszélgetést
    | követi, ezért van üzenetszám- és összméret-korlát is. A web (resources/js/
    | support.js) a beküldés előtt a legutóbbi üzenetekre vágja az átiratot
    | ugyanezen korlátok szerint.
    */
    'ticket' => [
        'transcript_max_messages' => 40,
        'transcript_max_message_length' => 2000,
        'transcript_max_total_length' => 40000,
    ],

];
