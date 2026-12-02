<?php

return [
    'month_title' => 'Hónap kiválasztása',
    'month_label' => 'Hónap',
    'show' => 'Megjelenítés',
    'not_available' => 'Nincs elérhető adat.',

    'cost_title' => 'AWS költség',
    'estimated' => 'Becsült',
    'estimated_hint' => 'A hónap még nem zárult le (vagy az AWS még nem véglegesítette), ezért a végösszeg változhat - később frissítsd.',
    'fetched_at' => 'Lekérdezve: :time (:ago)',
    'paid_note' => 'Az AWS-lekérdezés fizetős (kb. 0,01 USD hívásonként), ezért csak a gombnyomásodra fut - az oldal megnyitása nem hív AWS-t. Az eredményt eltároljuk, így a további megtekintés ingyenes.',
    'fetch_button' => 'Költség lekérdezése (kb. 0,01 USD)',
    'refresh_button' => 'Frissítés (kb. 0,01 USD)',
    'confirm' => 'Ez egy fizetős AWS Cost Explorer hívás (kb. 0,01 USD). Folytatod?',
    'fetched' => 'Az AWS költség lekérdezve és eltárolva (:month).',
    'not_fetched' => 'Ehhez a hónaphoz még nincs lekérdezett költségadat.',
    'service' => 'Szolgáltatás',
    'amount' => 'Összeg',
    'share' => 'Arány',
    'no_services' => 'Erre a hónapra nincs költségadat (az AWS adata kb. 24 órát késik).',
    'hidden_services' => ':count további, elhanyagolható összegű tétel nincs listázva (az összegben benne vannak).',

    'revenue_title' => 'Bruttó Stripe-bevétel',
    'revenue_payments' => ':count sikeres fizetés',
    'revenue_none' => 'Ebben a hónapban nincs sikeres fizetés a napi statisztika archívumában.',
    'revenue_note' => 'Bruttó összeg: a sikeres tranzakciók összege a Stripe-díj és a visszatérítések levonása előtt, pénznemenként külön, átváltás nélkül (az AWS USD-ben számláz). A napi statisztika archívumából (stats:collect-daily) jön, ami a mai napot élőben egészíti ki.',
    'revenue_transactions_link' => 'Tranzakciók megnyitása',

    'setup' => [
        'title' => 'Beállítás',
        'disabled' => 'Az AWS költség lekérdezése ebben a környezetben nincs bekapcsolva, ezért nincs költségadat. A bevétel oldala ettől függetlenül működik.',
        'error' => 'Az AWS költség lekérdezése nem sikerült: :error',
        'steps_intro' => 'A bekapcsoláshoz előbb a Cost Explorert kell aktiválni az AWS Billing konzolon (az adat kb. 24 óra alatt jelenik meg), majd állítsd be a környezet .env-jében (vagy az ECS task definíció környezeti változóiban):',
        'iam_intro' => 'A kulcs (vagy az ECS task role) kapja meg ezt a csak-olvasó IAM policy-t - a Cost Explorer API nem támogat erőforrás-szintű megkötést, ezért a Resource "*":',
        'credentials_note' => 'Élesben ne adj meg AWS_COST_EXPLORER_KEY-t: ilyenkor az ECS task role jogosultságai érvényesek, ami biztonságosabb. Lokálisan külön, csak ezt a jogot tudó IAM usert használj.',
        'docs_link' => 'Részletes útmutató',
    ],
];
