<?php

/**
 * A GYIK induló tartalma németül - a kulcsoknak pontosan meg kell egyezniük a
 * magyar mesterpéldányéval (database/seeders/faq/hu.php), lásd ott.
 */
return [
    'general' => [
        'title' => 'Allgemeine Informationen',
        'items' => [
            'what-is-it' => [
                'question' => 'Wofür ist diese Seite gedacht?',
                'answer' => 'Dies ist eine Dating-App: Auf der Seite <strong>Entdecken</strong> zeigen wir dir Personen in deiner Nähe (in einem Umkreis von :radius_km km). Wenn zwei Personen sich gegenseitig liken, entsteht ein <strong>Match</strong>, und ab dann können sie sich Nachrichten schreiben. Mit jemandem, den du persönlich getroffen hast, kannst du dich auch sofort per QR-Code verbinden.',
            ],
            'is-it-free' => [
                'question' => 'Ist die Nutzung kostenlos?',
                'answer' => 'Ja, die Registrierung und die Grundfunktionen sind kostenlos. Mit dem kostenlosen Tarif (Free) kannst du :limit_free Likes pro Monat vergeben. Wenn du mehr brauchst, kannst du einen kostenpflichtigen Tarif wählen (Standard, Premium oder Platinum) - diese bieten ein größeres oder unbegrenztes monatliches Kontingent, Platinum zusätzlich die manuelle Standortwahl. Die Preise in deiner Währung siehst du, wenn du auf deinen Namen klickst, <strong>„Meine Abonnements“</strong> öffnest und auf <strong>„Tarife ansehen“</strong> klickst.',
            ],
            'minimum-age' => [
                'question' => 'Wie alt muss ich sein, um die Seite zu nutzen?',
                'answer' => 'Nur Volljährige können sich registrieren. Die Altersgrenze liegt grundsätzlich bei :min_age Jahren, in einigen Ländern oder Bundesstaaten ist sie höher (zum Beispiel 19 oder 21 Jahre) - wir prüfen sie bei der Registrierung nach den Regeln des gewählten Landes. Wenn du auf jemanden triffst, der minderjährig zu sein scheint, melde ihn mit dem Grund „Minderjährige Person“: Eine solche Meldung schränkt das Konto sofort ein, bis wir sie geprüft haben.',
            ],
            'devices' => [
                'question' => 'Auf welchen Geräten und in welchen Browsern funktioniert es?',
                'answer' => 'Die Seite funktioniert im Browser auf Computer, Tablet und Smartphone. Wir empfehlen eine aktuelle Version eines modernen Browsers (Chrome, Firefox, Safari, Edge) mit aktiviertem JavaScript und Cookies. Für die Standortfreigabe und Push-Benachrichtigungen brauchst du außerdem die Erlaubnis deines Browsers - er fragt beim ersten Einschalten danach.',
            ],
            'language' => [
                'question' => 'Wie ändere ich die Sprache?',
                'answer' => 'Beim ersten Besuch verwenden wir die Sprache deines Browsers, wenn sie unterstützt wird (Ungarisch, Englisch, Deutsch, Französisch, Spanisch) - andernfalls erscheint die Seite auf Ungarisch. Du kannst jederzeit mit der Sprachauswahl unten auf der Seite wechseln (auch ohne Anmeldung), oder angemeldet im Bereich <strong>„Erscheinungsbild &amp; Sprache“</strong> der Seite <strong>„Mein Konto“</strong>: Sobald du eine Sprache auswählst, wechselt die Seite. Wir merken uns deine Wahl und senden auch die E-Mails zu deinem Konto in dieser Sprache.',
            ],
            'dark-mode' => [
                'question' => 'Gibt es einen Dunkelmodus?',
                'answer' => 'Ja. Auf der Seite <strong>„Mein Konto“</strong> kannst du im Bereich <strong>„Erscheinungsbild &amp; Sprache“</strong> mit der Schaltfläche <strong>„Zwischen hellem/dunklem Modus wechseln“</strong> umschalten. Die Einstellung wird im jeweiligen Browser gespeichert, daher musst du sie auf jedem Gerät separat wählen. Standardmäßig ist der helle Modus aktiv.',
            ],
            'cookies' => [
                'question' => 'Wie ändere ich meine Cookie-Einstellungen?',
                'answer' => 'Mit der Schaltfläche <strong>„Cookie-Einstellungen“</strong> unten auf der Seite kannst du die Einstellungen jederzeit öffnen. Erforderliche Cookies werden für den Betrieb der Seite benötigt und können nicht deaktiviert werden; Analyse- und Marketing-Cookies kannst du einzeln erlauben oder ablehnen oder alle mit einem Klick akzeptieren bzw. ablehnen.',
            ],
            'session-expired' => [
                'question' => 'Was bedeutet die Meldung „Deine Sitzung ist abgelaufen“?',
                'answer' => 'Aus Sicherheitsgründen gehört zu jedem Formular ein zeitlich begrenztes Token. Wenn eine Seite sehr lange geöffnet war (zum Beispiel weil der Computer im Ruhezustand war), kann es ablaufen. Die Seite wird dann neu geladen - sende das Formular einfach erneut ab. Bei normaler Nutzung hält die Seite das Token im Hintergrund automatisch aktuell.',
            ],
            'logged-out' => [
                'question' => 'Warum wurde ich abgemeldet?',
                'answer' => 'Wenn du <strong>„Angemeldet bleiben“</strong> nicht angehakt hast, läuft deine Sitzung nach :session_minutes Minuten Inaktivität ab, und du musst dich erneut anmelden. Auch das Löschen der Browser-Cookies oder das Schließen eines privaten (Inkognito-)Fensters meldet dich ab. Bei der Anmeldung mit Google oder Facebook bleibst du automatisch angemeldet.',
            ],
            'where-to-get-help' => [
                'question' => 'Wo bekomme ich Hilfe, wenn ich hier keine Antwort finde?',
                'answer' => 'Klicke unten auf der Seite auf <strong>„Problem melden“</strong> und wähle, welchen Bereich dein Problem betrifft. Zuerst zeigen wir die passenden häufigen Fragen, dann (angemeldet, falls verfügbar) den KI-Assistenten und zuletzt ein Formular, über das du uns schreiben kannst. Deine Meldungen und unsere Antworten findest du nach einem Klick auf deinen Namen auf der Seite <strong>„Meine Anmerkungen/Beschwerden“</strong>.',
            ],
        ],
    ],

    'registration' => [
        'title' => 'Registrierung',
        'items' => [
            'how-to-register' => [
                'question' => 'Wie kann ich mich registrieren?',
                'answer' => 'Klicke auf den Menüpunkt <strong>„Registrieren“</strong>. Du kannst wählen:<ul><li>mit einem Google- oder Facebook-Konto (<strong>„Google-Anmeldung“</strong>, <strong>„Facebook-Anmeldung“</strong>),</li><li>mit deiner Telefonnummer, wenn du die Schaltfläche <strong>„Mit Telefonnummer registrieren“</strong> siehst,</li><li>oder mit E-Mail-Adresse und Passwort über das Formular.</li></ul>In jedem Fall gibst du deinen Namen, dein Geburtsdatum und das Land an, dessen rechtliche Dokumente du akzeptierst. Nach der Registrierung per E-Mail musst du dein Konto über den Link in der zugesandten E-Mail aktivieren.',
            ],
            'required-data' => [
                'question' => 'Welche Angaben muss ich machen?',
                'answer' => 'Für die Registrierung: Name, Geburtsdatum, E-Mail-Adresse, Passwort (bei der Registrierung per E-Mail) und Land. Danach ist beim Ausfüllen des Profils dein Geschlecht Pflicht, die Einstellung „Auf der Suche nach?“ und das Profilbild sind freiwillig. Andere Nutzer sehen nur deinen Namen und dein Profilbild.',
            ],
            'password-rules' => [
                'question' => 'Welches Passwort muss ich wählen?',
                'answer' => 'Mindestens 8 Zeichen, darunter ein Kleinbuchstabe, ein Großbuchstabe, eine Ziffer und ein Sonderzeichen (zum Beispiel !, @, #). Wir speichern dein Passwort verschlüsselt, sodass nicht einmal wir es sehen können.',
            ],
            'why-birthdate' => [
                'question' => 'Warum muss ich mein Geburtsdatum angeben?',
                'answer' => 'Um deine Volljährigkeit zu prüfen. Andere Nutzer sehen dein Geburtsdatum nicht. Es kann später nicht geändert werden, gib es also sorgfältig ein.',
            ],
            'wrong-birthdate' => [
                'question' => 'Ich habe ein falsches Geburtsdatum angegeben. Kann es korrigiert werden?',
                'answer' => 'Nicht auf der Seite selbst, da das Geburtsdatum nach der Registrierung nicht geändert werden kann. Schreib uns über die Seite <strong>„Problem melden“</strong> (Kategorie „Profil“); nach einem Nachweis des richtigen Datums korrigieren wir es.',
            ],
            'minimum-age-error' => [
                'question' => 'Warum steht dort, dass ich mindestens X Jahre alt sein muss?',
                'answer' => 'Für die Registrierung musst du die Volljährigkeitsgrenze des gewählten Landes (bzw. Bundesstaates) erreicht haben. Sie liegt grundsätzlich bei :min_age Jahren, an manchen Orten ist sie höher, zum Beispiel 19 oder 21 Jahre in einigen US-Bundesstaaten und kanadischen Provinzen. Wenn du sie noch nicht erreicht hast, kannst du dich leider nicht registrieren.',
            ],
            'which-country' => [
                'question' => 'Welches Land soll ich bei der Registrierung wählen?',
                'answer' => 'Das Land, in dem du lebst. Es bestimmt, welche Fassung der Datenschutzerklärung und der Allgemeinen Geschäftsbedingungen für dich gilt. Standardmäßig schlägt die Seite ein Land anhand deines aktuellen Aufenthaltsorts vor.',
            ],
            'email-taken' => [
                'question' => 'Es heißt, zu meiner E-Mail-Adresse gibt es bereits ein Konto. Was soll ich tun?',
                'answer' => 'Mit dieser E-Mail-Adresse hat sich bereits jemand registriert. Deine Möglichkeiten:<ul><li>melde dich auf der Seite <strong>„Anmelden“</strong> an,</li><li>wenn du dein Passwort nicht mehr weißt (oder nie eines hattest, weil du dich mit Google, Facebook oder Telefonnummer registriert hast), fordere über <strong>„Passwort vergessen?“</strong> ein neues an,</li><li>oder melde dich ohne Passwort über <strong>„Anmeldung per E-Mail-Link“</strong> an.</li></ul>',
            ],
            'email-rejected' => [
                'question' => 'Warum wird meine E-Mail-Adresse nicht akzeptiert?',
                'answer' => 'Prüfe, ob du sie fehlerfrei eingegeben hast. Mit Adressen von temporären (Wegwerf-)E-Mail-Anbietern kann man sich nicht registrieren, ebenso nicht mit Adressen, die wegen Missbrauchs gesperrt wurden. Verwende deine echte, regelmäßig gelesene E-Mail-Adresse - dorthin senden wir wichtige Nachrichten zu deinem Konto.',
            ],
            'social-registration' => [
                'question' => 'Kann ich mich mit einem Google- oder Facebook-Konto registrieren?',
                'answer' => 'Ja. Von Google oder Facebook erhalten wir nur deine Kennung und deine E-Mail-Adresse - nicht deinen Namen oder dein Profilbild -, und wir posten nie in deinem Namen. Nach der Anmeldung gibst du noch deinen Namen, dein Geburtsdatum und dein Land an und akzeptierst die Dokumente; falls der Anbieter deine E-Mail-Adresse nicht übermittelt hat, fragen wir auch danach. Wenn du bereits ein bestätigtes Konto mit derselben E-Mail-Adresse hast, verknüpfen wir das Google- oder Facebook-Konto automatisch damit.',
            ],
            'social-email-exists' => [
                'question' => 'Bei der Registrierung mit Google oder Facebook heißt es, zur E-Mail-Adresse gibt es bereits ein Konto. Warum?',
                'answer' => 'Es gibt bereits ein Konto mit dieser E-Mail-Adresse, deren Bestätigung aber noch aussteht. Aus Sicherheitsgründen verknüpfen wir die beiden Anmeldemethoden in diesem Fall nicht automatisch. Melde dich beim bestehenden Konto an (mit Passwort oder E-Mail-Link - das bestätigt die Adresse zugleich); danach verbindet sich die Anmeldung mit Google oder Facebook automatisch mit diesem Konto.',
            ],
            'phone-registration' => [
                'question' => 'Kann ich mich mit meiner Telefonnummer registrieren?',
                'answer' => 'Ja, wenn du auf der Anmelde- oder Registrierungsseite die Telefonnummer-Schaltfläche siehst. Gib deine Handynummer und den per SMS erhaltenen Code ein; wenn du noch kein Konto hast, gibst du anschließend deinen Namen, dein Geburtsdatum, deine E-Mail-Adresse und dein Land an. Die E-Mail-Adresse musst du über den zugesandten Link bestätigen. Derzeit können wir nur an Handynummern bestimmter Länder (zum Beispiel Ungarn) SMS senden.',
            ],
            'robot-check' => [
                'question' => 'Die Registrierung scheitert mit einem „Kein Roboter“-Fehler oder wegen zu vieler Versuche. Was tun?',
                'answer' => 'Lade die Seite neu und versuche es noch einmal. Wenn du einen Werbe- oder Tracking-Blocker oder ein VPN nutzt, schalte es vorübergehend aus. Aus demselben Netzwerk sind nur wenige Registrierungsversuche pro Minute erlaubt - wenn du diese Grenze erreicht hast, warte eine Minute.',
            ],
            'marketing-consent' => [
                'question' => 'Muss ich der Marketing-Einwilligung zustimmen?',
                'answer' => 'Nein. Die Zustimmung zur Datenschutzerklärung und zu den Allgemeinen Geschäftsbedingungen ist Pflicht, die Marketing-Einwilligung ist dagegen freiwillig - du kannst die Seite auch ohne sie vollständig nutzen. Ist eine Marketing-Erklärung veröffentlicht, kannst du sie später jederzeit auf der Karte <strong>„Marketing-Einwilligung“</strong> der Seite <strong>„Mein Konto“</strong> erteilen oder widerrufen.',
            ],
            'after-registration' => [
                'question' => 'Was muss ich nach der Registrierung tun?',
                'answer' => '<ol><li>Bestätige deine E-Mail-Adresse über den Link in der zugesandten E-Mail (:verify_link_minutes Minuten gültig).</li><li>Fülle dein Profil aus - die Angabe deines Geschlechts ist Pflicht, ohne sie sind die anderen Seiten nicht erreichbar.</li><li>Schalte die Standortfreigabe ein, damit du auf der Seite <strong>Entdecken</strong> Personen in deiner Nähe siehst und sie dich.</li></ol>',
            ],
        ],
    ],

    'activation' => [
        'title' => 'Kontoaktivierung (E-Mail-Bestätigung)',
        'items' => [
            'why-verify' => [
                'question' => 'Warum muss ich meine E-Mail-Adresse bestätigen?',
                'answer' => 'So wissen wir, dass die Adresse wirklich dir gehört und nur du die E-Mails zu deinem Konto erhältst. Bis du sie bestätigst, erreichst du nach der Anmeldung nur die Bestätigungsseite, die Seite <strong>„Mein Konto“</strong> (zum Beispiel, um eine vertippte E-Mail-Adresse zu korrigieren), das Anfordern eines neuen Passworts und das Melden eines Problems. Wenn du Hilfe brauchst, schreib uns über <strong>„Problem melden“</strong> in der Kategorie „Kontoaktivierung“ - angemeldet oder abgemeldet.',
            ],
            'email-not-received' => [
                'question' => 'Die Bestätigungs-E-Mail ist nicht angekommen. Was soll ich tun?',
                'answer' => '<ul><li>Warte einige Minuten und sieh auch im Spam- und im Ordner „Werbung“ nach.</li><li>Prüfe auf der Bestätigungsseite, ob wir an die richtige Adresse gesendet haben. Hast du dich vertippt, kannst du die Adresse auf der Seite <strong>„Mein Konto“</strong> korrigieren.</li><li>Fordere mit der Schaltfläche <strong>„Neuen Link anfordern“</strong> eine neue E-Mail an.</li><li>Wenn sie immer noch nicht ankommt, fordere über den Link <strong>„fordern Sie ein neues Passwort an“</strong> auf der Bestätigungsseite ein neues Passwort an, oder melde dich ab und per E-Mail-Link wieder an - beides aktiviert zugleich dein Konto.</li></ul>',
            ],
            'link-expired' => [
                'question' => 'Der Bestätigungslink ist abgelaufen oder funktioniert nicht. Was tun?',
                'answer' => 'Der Bestätigungslink ist :verify_link_minutes Minuten gültig. Melde dich an und fordere auf der Bestätigungsseite mit <strong>„Neuen Link anfordern“</strong> einen neuen an. Verwende immer den Link aus der zuletzt erhaltenen E-Mail.',
            ],
            'typo-in-email' => [
                'question' => 'Ich habe mich bei der Registrierung in meiner E-Mail-Adresse vertippt. Was tun?',
                'answer' => 'Du musst dich nicht neu registrieren - die Seite <strong>„Mein Konto“</strong> ist auch vor der Bestätigung erreichbar. Klicke angemeldet auf deinen Namen, öffne <strong>„Mein Konto“</strong>, gib im Bereich <strong>„E-Mail-Adresse“</strong> die richtige Adresse ein und bestätige mit deinem Passwort. Wir senden einen Bestätigungslink an die neue Adresse: Sobald du ihn anklickst, wird die Adresse geändert und dein Konto zugleich aktiviert. Kommst du nicht weiter, schreib uns über <strong>„Problem melden“</strong> in der Kategorie „Kontoaktivierung“.',
            ],
            'other-device' => [
                'question' => 'Ich habe den Bestätigungslink auf einem anderen Gerät oder Browser geöffnet. Ist das ein Problem?',
                'answer' => 'Nein. Der Bestätigungslink funktioniert auf jedem Gerät, auch ohne Anmeldung. Nach der Bestätigung landest du auf der Anmeldeseite (oder, wenn du dort angemeldet bist, auf der Startseite).',
            ],
            'resend-limit' => [
                'question' => 'Wie oft kann ich eine neue Bestätigungs-E-Mail anfordern?',
                'answer' => 'Einige Male pro Minute. Wenn du die Meldung „zu viele Versuche“ erhältst, warte eine Minute. Mehr E-Mails beschleunigen die Zustellung nicht - sieh lieber im Spam-Ordner nach.',
            ],
            'social-phone-verification' => [
                'question' => 'Muss ich meine E-Mail-Adresse auch bei der Registrierung mit Google, Facebook oder Telefon bestätigen?',
                'answer' => 'Bei Google oder Facebook in der Regel nicht, weil der Anbieter deine Adresse bereits bestätigt hat; wenn er sie aber nicht übermittelt hat (und du sie selbst eingegeben hast), musst du sie bestätigen. Bei der Registrierung mit Telefonnummer musst du die angegebene E-Mail-Adresse immer über den zugesandten Link bestätigen.',
            ],
        ],
    ],

    'login' => [
        'title' => 'Anmeldung',
        'items' => [
            'login-methods' => [
                'question' => 'Wie kann ich mich anmelden?',
                'answer' => 'Auf der Seite <strong>„Anmelden“</strong>:<ul><li>mit E-Mail-Adresse und Passwort,</li><li>mit einem Google- oder Facebook-Konto,</li><li>ohne Passwort, mit einem einmaligen Link per E-Mail,</li><li>mit Telefonnummer und SMS-Code, falls diese Möglichkeit verfügbar ist.</li></ul>Welche Methoden zu deinem Konto gehören, siehst du auf der Seite <strong>„Mein Konto“</strong> im Bereich <strong>„Anmeldemethoden“</strong>.',
            ],
            'wrong-credentials' => [
                'question' => 'Ich erhalte die Meldung „Diese Anmeldedaten stimmen nicht mit unseren Aufzeichnungen überein.“ Was tun?',
                'answer' => 'Prüfe E-Mail-Adresse und Passwort (auch die Feststelltaste) - mit dem Augensymbol neben dem Passwortfeld siehst du, was du eingegeben hast. Wenn dein Konto durch eine Registrierung mit Google, Facebook oder Telefonnummer entstanden ist, hat es kein Passwort: Melde dich auf dieselbe Weise an oder lege über <strong>„Passwort vergessen?“</strong> ein Passwort fest.',
            ],
            'too-many-attempts' => [
                'question' => 'Ich erhalte die Meldung „Zu viele Anmeldeversuche“. Was bedeutet das?',
                'answer' => 'Nach einigen fehlgeschlagenen Versuchen sperren wir zum Schutz deines Kontos weitere Versuche für kurze Zeit. Warte die in der Meldung angegebene Zeit ab (meist eine Minute) oder melde dich in der Zwischenzeit per E-Mail-Link an bzw. fordere ein neues Passwort an.',
            ],
            'forgot-password' => [
                'question' => 'Ich habe mein Passwort vergessen. Wie lege ich ein neues fest?',
                'answer' => 'Klicke auf der Anmeldeseite auf <strong>„Passwort vergessen?“</strong>, gib deine E-Mail-Adresse ein und klicke auf <strong>„Link zum Zurücksetzen des Passworts senden“</strong>. Der Link in der E-Mail ist :reset_link_minutes Minuten gültig. Nach dem Speichern des neuen Passworts melden wir dich automatisch an, und falls dein Konto noch nicht aktiviert war, erledigen wir das gleich mit.',
            ],
            'reset-email-not-received' => [
                'question' => 'Die E-Mail zum Zurücksetzen des Passworts kommt nicht an. Was tun?',
                'answer' => 'Sieh im Spam-Ordner nach und prüfe, ob du die bei der Registrierung verwendete Adresse eingegeben hast (gibt es zur Adresse kein Konto, zeigt die Seite das an). Eine neue E-Mail kannst du nach etwa einer Minute anfordern. Falls dein Konto über Google, Facebook oder Telefonnummer mit einer anderen E-Mail-Adresse entstanden ist, versuche es mit dieser Adresse.',
            ],
            'reset-link-invalid' => [
                'question' => '„Dieser Link zum Zurücksetzen des Passworts ist ungültig.“ Was tun?',
                'answer' => 'Der Link ist abgelaufen (nach :reset_link_minutes Minuten), wurde bereits verwendet, oder du hast inzwischen einen neueren angefordert. Fordere über <strong>„Passwort vergessen?“</strong> einen neuen Link an und verwende immer den aus der neuesten E-Mail.',
            ],
            'login-link' => [
                'question' => 'Wie funktioniert die Anmeldung per E-Mail-Link?',
                'answer' => 'Klicke auf <strong>„Anmeldung per E-Mail-Link“</strong>, gib deine E-Mail-Adresse ein, und wir senden dir einen Anmeldelink. Der Link ist :login_link_minutes Minuten gültig und nur einmal verwendbar; wenn du einen neuen anforderst, verliert der vorherige seine Gültigkeit. Öffne ihn in dem Browser bzw. auf dem Gerät, auf dem du dich anmelden möchtest, und klicke dann auf die <strong>„Anmelden“-Schaltfläche</strong> (das ist nötig, weil manche E-Mail-Systeme Links automatisch öffnen). Es funktioniert auch für Konten, die mit Google, Facebook oder Telefonnummer registriert wurden, und aktiviert ein noch nicht aktiviertes Konto zugleich.',
            ],
            'login-link-not-received' => [
                'question' => 'Ich habe den Anmeldelink nicht erhalten. Was tun?',
                'answer' => 'Aus Sicherheitsgründen zeigen wir dieselbe Meldung auch dann, wenn zur Adresse kein Konto gehört - in diesem Fall senden wir keine E-Mail. Prüfe die Adresse und den Spam-Ordner; nach :login_link_resend_seconds Sekunden kannst du mit <strong>„Neuen Link senden“</strong> einen neuen Link anfordern oder mit <strong>„Andere E-Mail-Adresse“</strong> eine andere Adresse eingeben.',
            ],
            'login-link-invalid' => [
                'question' => '„Dieser Anmeldelink ist ungültig, abgelaufen oder wurde bereits verwendet.“ Was tun?',
                'answer' => 'Fordere einen neuen Link an - gültig ist immer nur der zuletzt angeforderte, :login_link_minutes Minuten lang und nur einmal. Klicke auf die <strong>„Anmelden“-Schaltfläche</strong> in demselben Browser, in dem du den Link geöffnet hast.',
            ],
            'phone-login' => [
                'question' => 'Wie melde ich mich mit meiner Telefonnummer an?',
                'answer' => 'Falls verfügbar, klicke auf <strong>„Mit Telefonnummer anmelden oder registrieren“</strong> und gib deine Handynummer im internationalen (+36 30 123 4567) oder nationalen Format ein. Der per SMS erhaltene Code ist :sms_code_minutes Minuten gültig und einmal verwendbar. In ein bestehendes Konto meldest du dich so nur an, wenn du die Nummer vorher zu deinem Konto hinzugefügt hast (<strong>„Mein Konto“</strong> → <strong>„Telefonnummer hinzufügen“</strong>); andernfalls kannst du nach dem Code ein neues Konto registrieren.',
            ],
            'sms-not-received' => [
                'question' => 'Der SMS-Code kommt nicht an. Was tun?',
                'answer' => '<ul><li>Prüfe, ob du die Nummer richtig eingegeben hast und Empfang hast.</li><li>Fordere nach :sms_resend_seconds Sekunden mit <strong>„Neuen Code senden“</strong> einen neuen Code an.</li><li>An eine Nummer senden wir innerhalb von 24 Stunden höchstens :sms_daily_limit SMS - wenn du diese Grenze erreicht hast, versuche es morgen erneut oder melde dich anders an.</li><li>Wenn du die Meldung „In dieses Land können wir derzeit keine SMS senden.“ erhältst, wird das Land deiner Nummer nicht unterstützt.</li></ul>',
            ],
            'sms-code-invalid' => [
                'question' => '„Der Code ist falsch oder abgelaufen.“ Was tun?',
                'answer' => 'Gib immer den zuletzt erhaltenen Code innerhalb von :sms_code_minutes Minuten ein. Nach einigen Fehlversuchen verliert der Code seine Gültigkeit - fordere dann mit <strong>„Neuen Code senden“</strong> einen neuen an.',
            ],
            'social-login-failed' => [
                'question' => 'Die Anmeldung mit Google oder Facebook klappt nicht. Was tun?',
                'answer' => 'Wenn du die Meldung „Anmeldung fehlgeschlagen“ erhältst: Erlaube Cookies und Pop-ups, brich den Berechtigungsbildschirm von Google/Facebook nicht ab und prüfe, ob du im richtigen Google- bzw. Facebook-Konto angemeldet bist. Versuche es erneut oder melde dich per E-Mail-Link an. Wenn du dich früher mit derselben Adresse per Passwort registriert, sie aber noch nicht bestätigt hast, musst du sie zuerst bestätigen.',
            ],
            'password-for-social-account' => [
                'question' => 'Ich habe mich mit Google (oder Facebook, Telefon) registriert, möchte mich aber auch mit Passwort anmelden. Wie?',
                'answer' => 'Auf der Seite <strong>„Mein Konto“</strong> im Bereich <strong>„Passwort festlegen“</strong>: Zuerst bestätigen wir mit einem per E-Mail gesendeten Code, dass du es bist, danach kannst du ein Passwort festlegen. Das geht auch über <strong>„Passwort vergessen?“</strong>. Anschließend kannst du dich auch mit E-Mail-Adresse und Passwort anmelden.',
            ],
            'remember-me' => [
                'question' => 'Was bedeutet „Angemeldet bleiben“?',
                'answer' => 'Wenn angehakt, bleibst du auf diesem Gerät auch nach dem Schließen des Browsers angemeldet und musst dich nicht jedes Mal neu anmelden. Schalte es nur auf deinem eigenen Gerät ein, niemals auf einem gemeinsam genutzten oder öffentlichen Computer.',
            ],
            'logout' => [
                'question' => 'Wie melde ich mich ab?',
                'answer' => 'Klicke oben rechts auf deinen Namen und dann unten im Menü auf <strong>„Abmelden“</strong>. Melde dich auf gemeinsam genutzten Geräten immer ab.',
            ],
            'redirected-after-login' => [
                'question' => 'Nach der Anmeldung lande ich nicht auf der Startseite, sondern auf einer anderen Seite. Warum?',
                'answer' => 'Zuerst musst du einige Schritte erledigen: deine E-Mail-Adresse bestätigen, dein Profil ausfüllen oder eine neue Fassung der rechtlichen Dokumente akzeptieren. Wenn du die Seite „Ihr Konto ist gesperrt“ siehst, lies den Abschnitt „Sperrung und Einspruch“; bei der Seite „Diese Region ist vorübergehend nicht verfügbar“ den Abschnitt „Reisen und Regionswechsel“.',
            ],
        ],
    ],

    'profile' => [
        'title' => 'Profil',
        'items' => [
            'complete-profile-first' => [
                'question' => 'Warum werde ich immer zur Profilseite geleitet?',
                'answer' => 'Bevor du die Seite nutzen kannst, musst du dein Profil ausfüllen: Gib mindestens dein Geschlecht an und speichere mit <strong>„Speichern“</strong>. Bis dahin leitet dich jede andere Seite hierher zurück.',
            ],
            'what-others-see' => [
                'question' => 'Was sehen andere von mir?',
                'answer' => 'In Entdecken, bei den Matches und in den Nachrichten: deinen Namen und dein Profilbild (oder deinen illustrierten Avatar). Deine Matches sehen außerdem, ob du gerade online bist. Deine E-Mail-Adresse, Telefonnummer, dein Geburtsdatum, dein Geschlecht und deinen genauen Standort sieht niemand.',
            ],
            'change-nickname' => [
                'question' => 'Wie ändere ich meinen Namen?',
                'answer' => 'Klicke auf deinen Namen, dann auf <strong>„Mein Profil“</strong>, ändere das Feld <strong>„Name“</strong> und klicke auf <strong>„Speichern“</strong>. Du kannst ihn jederzeit ändern; deine Matches sehen den neuen Namen.',
            ],
            'upload-photo' => [
                'question' => 'Wie lade ich ein Profilbild hoch?',
                'answer' => 'Ziehe im Bereich <strong>„Profilbild“</strong> der Seite <strong>„Mein Profil“</strong> ein Bild hinein oder klicke, um eines auszuwählen. Stelle mit dem Regler <strong>„Zoom“</strong> und durch Verschieben des Bildes den runden Ausschnitt ein und klicke dann auf <strong>„Speichern“</strong>. Erlaubte Formate: JPG, PNG, GIF, BMP, WEBP und AVIF, höchstens 8 MB und 2048 × 2048 Pixel.',
            ],
            'photo-upload-failed' => [
                'question' => '„Das Bild konnte nicht hochgeladen werden.“ Woran kann es liegen?',
                'answer' => '<ul><li>Das Bild ist zu groß: höchstens 8 MB und 2048 × 2048 Pixel - verkleinere es oder mache einen Screenshot davon.</li><li>Das Format wird nicht unterstützt (zum Beispiel HEIC-Fotos vom iPhone): speichere es als JPG.</li><li>Du hast in kurzer Zeit zu viele Bilder hochgeladen: warte einige Minuten.</li></ul>',
            ],
            'illustrated-avatar' => [
                'question' => 'Kann ich statt eines Fotos einen illustrierten Avatar wählen?',
                'answer' => 'Ja. Auf der Seite <strong>„Mein Profil“</strong> kannst du im Bereich <strong>„...oder wählen Sie einen illustrierten Avatar“</strong> auf den Registerkarten „Männer“ und „Frauen“ aus den Gruppen „Klassisch“ und „Frech“ wählen - ein Klick genügt.',
            ],
            'remove-photo' => [
                'question' => 'Kann ich mein Profilbild löschen?',
                'answer' => 'Ja. Klicke auf der Seite <strong>„Mein Profil“</strong> unter deinem Bild auf <strong>„Profilbild entfernen“</strong> und bestätige. Wir löschen das hochgeladene Bild auch aus dem Speicher, stattdessen wird der Anfangsbuchstabe deines Namens angezeigt. Wenn du es nur ändern möchtest, lade ein neues Bild hoch oder wähle einen illustrierten Avatar - auch dann wird das alte Bild gelöscht.',
            ],
            'photo-rules' => [
                'question' => 'Welche Bilder darf ich hochladen?',
                'answer' => 'Nur angemessene Bilder von dir selbst. Bilder mit Nacktheit, Gewalt oder anstößigen Inhalten sowie Fotos anderer Personen sind verboten. Solche Profile können gemeldet werden, und Regelverstöße können zur Sperrung des Kontos führen.',
            ],
            'change-gender' => [
                'question' => 'Kann ich mein Geschlecht im Profil ändern?',
                'answer' => 'Das Geschlecht kann nur einmal, beim ersten Ausfüllen des Profils, angegeben werden und lässt sich danach auf der Seite nicht mehr ändern. Wenn du es falsch angegeben hast, schreib uns über <strong>„Problem melden“</strong> in der Kategorie „Profil“.',
            ],
            'looking-for' => [
                'question' => 'Wofür ist die Einstellung „Auf der Suche nach?“',
                'answer' => 'Hier legst du fest, wen du sehen möchtest: „Männern“, „Frauen“ oder „Allen“. Die Filterung ist gegenseitig: Wir zeigen nur Personen, deren Geschlecht zu deiner Einstellung passt und deren Einstellung auch dein Geschlecht zulässt. Bei „Nicht angegeben“ filtern wir auf deiner Seite nicht. Du kannst es jederzeit ändern; Entdecken nutzt die neue Einstellung beim nächsten Laden.',
            ],
            'change-birthdate' => [
                'question' => 'Kann ich mein Geburtsdatum ändern?',
                'answer' => 'Nein, das Geburtsdatum kann nach der Registrierung nicht geändert werden. Wenn du dich vertippt hast, schreib uns über <strong>„Problem melden“</strong> in der Kategorie „Profil“.',
            ],
            'profile-not-saved' => [
                'question' => 'Mein Profil wird nicht gespeichert. Was ist falsch?',
                'answer' => 'Sieh dir die Fehlermeldungen unter den Feldern an: Der Name ist Pflicht, beim ersten Ausfüllen auch das Geschlecht. War die Seite lange geöffnet, ist eventuell deine Sitzung abgelaufen - lade die Seite neu und speichere erneut.',
            ],
        ],
    ],

    'location' => [
        'title' => 'Standortfreigabe',
        'items' => [
            'why-share' => [
                'question' => 'Warum muss ich meinen Standort teilen?',
                'answer' => '<strong>Entdecken</strong> zeigt Personen im Umkreis von :radius_km km um deinen gespeicherten Standort. Ohne gespeicherten Standort bleibt Entdecken leer („Teile deinen Standort, um Personen in deiner Nähe zu sehen.“), und du erscheinst auch nicht bei anderen. Für deine bestehenden Matches und Nachrichten brauchst du keine Standortfreigabe.',
            ],
            'how-to-enable' => [
                'question' => 'Wie schalte ich die Standortfreigabe ein?',
                'answer' => 'Klicke auf deinen Namen, öffne <strong>„Benachrichtigungen und Standortfreigabe“</strong> und schalte den Schalter <strong>„Standort teilen“</strong> ein - oder klicke auf der Seite Entdecken auf die Schaltfläche <strong>„Standort teilen“</strong>. Der Browser fragt dann nach der Berechtigung: wähle „Zulassen“.',
            ],
            'who-sees-location' => [
                'question' => 'Wer sieht meinen genauen Standort?',
                'answer' => 'Niemand. Wir verwenden deinen Standort nur auf unserem Server, um zu berechnen, wer sich in deinem Umkreis befindet. Andere sehen weder deinen Standort noch ihre Entfernung zu dir.',
            ],
            'update-frequency' => [
                'question' => 'Wie oft wird mein Standort aktualisiert?',
                'answer' => 'Solange die Seite in deinem Browser geöffnet und die Freigabe eingeschaltet ist, prüfen wir ihn etwa alle :location_interval_minutes Minuten und speichern ihn nur, wenn du dich mindestens 1 km bewegt hast (bleibst du an einem Ort, aktualisieren wir einmal täglich seinen Zeitstempel). Ist die Seite geschlossen, verfolgen wir deinen Standort nicht.',
            ],
            'per-device' => [
                'question' => 'Muss ich sie auf jedem Gerät einzeln einschalten?',
                'answer' => 'Ja, die Einstellung der Standortfreigabe wird pro Browser gespeichert, daher musst du sie auf jedem Gerät (und in jedem Browser) separat einschalten und erlauben.',
            ],
            'browser-blocked' => [
                'question' => 'Es heißt, der Standortzugriff ist in meinem Browser blockiert. Was tun?',
                'answer' => 'Du hast die Berechtigung früher verweigert. Klicke auf das Schloss- (oder Einstellungs-)Symbol neben der Adressleiste, erlaube in den Website-Einstellungen den Standortzugriff und lade die Seite neu. Prüfe auf dem Smartphone auch, ob die Ortungsdienste des Geräts eingeschaltet sind und der Browser sie nutzen darf.',
            ],
            'browser-unsupported' => [
                'question' => '„Dein Browser unterstützt die Standortfreigabe nicht.“ Was tun?',
                'answer' => 'Verwende einen aktuellen, modernen Browser (Chrome, Firefox, Safari, Edge). Die Standortbestimmung funktioniert nur über eine sichere (https://) Verbindung.',
            ],
            'turn-off' => [
                'question' => 'Was passiert, wenn ich die Standortfreigabe ausschalte?',
                'answer' => 'Wir löschen deinen gespeicherten Standort sofort (auch einen manuell festgelegten Platinum-Standort): Du verschwindest aus Entdecken bei anderen, und dein eigenes Entdecken wird leer. Deine bestehenden Matches und Unterhaltungen bleiben erhalten. Die Standortberechtigung des Browsers bleibt bestehen - wenn du sie ebenfalls widerrufen möchtest, nutze das Schlosssymbol neben der Adressleiste.',
            ],
            'not-visible-after-break' => [
                'question' => 'Ich habe die Seite lange nicht genutzt. Warum sehen mich andere nicht?',
                'answer' => 'Wessen Standort vor mehr als :location_max_age_days Tagen zuletzt aktualisiert wurde, wird in Entdecken nicht angezeigt. Öffne die Seite mit eingeschalteter Standortfreigabe - mit der nächsten Aktualisierung erscheinst du wieder.',
            ],
            'inaccurate-location' => [
                'question' => 'Mein Standort ist ungenau. Warum?',
                'answer' => 'Deinen Standort bestimmt dein Browser (per GPS, WLAN oder Netzwerk). Am Computer kann er um mehrere Kilometer abweichen. Ein VPN kann ihn verfälschen. Schalte auf dem Smartphone die genaue Standortbestimmung ein und erlaube sie für den Browser.',
            ],
            'manual-location' => [
                'question' => 'Kann ich meinen Standort manuell festlegen (zum Beispiel vor einer Reise)?',
                'answer' => 'Ja, mit dem Platinum-Tarif: Wähle im Bereich <strong>„Standort ändern“</strong> der Seite <strong>„Benachrichtigungen und Standortfreigabe“</strong> ein Land, suche die Stadt, wähle sie aus und klicke auf <strong>„Standort festlegen“</strong>. Ab dann berechnen Entdecken und das Matching den Umkreis von :radius_km km um die gewählte Stadt, und andere sehen dich ebenfalls dort. Mit <strong>„Zurück zu meinem echten Standort“</strong> kannst du jederzeit zurückwechseln. Bei anderen Tarifen siehst du stattdessen die Schaltfläche <strong>„Pakete ansehen“</strong>.',
            ],
            'manual-location-after-platinum' => [
                'question' => 'Was passiert mit meinem manuell festgelegten Standort, wenn mein Platinum-Tarif endet?',
                'answer' => 'Bei der nächsten Standortaktualisierung gilt automatisch wieder dein echter Standort. Die Schaltfläche <strong>„Zurück zu meinem echten Standort“</strong> ist unabhängig vom Tarif immer verfügbar.',
            ],
            'city-not-listed' => [
                'question' => 'Ich finde meine Stadt nicht in der Liste für den manuellen Standort.',
                'answer' => 'Die Liste enthält nur größere Städte. Wähle die nächstgelegene größere Stadt - Entdecken sucht ohnehin im Umkreis von :radius_km km.',
            ],
        ],
    ],

    'discover' => [
        'title' => 'Entdecken',
        'items' => [
            'how-it-works' => [
                'question' => 'Wie funktioniert Entdecken?',
                'answer' => 'Auf der Seite <strong>Entdecken</strong> siehst du Karten von Personen in deiner Nähe (Name und Profilbild). Klickst du auf eine Karte (Herz), likest du die Person, und die Karte verschwindet. Hat sie dich bereits geliked, entsteht sofort ein Match („Neues Match!“); wenn nicht, siehst du die Meldung „Geliked!“, und das Match entsteht, sobald sie dich ebenfalls liked.',
            ],
            'who-appears' => [
                'question' => 'Wen zeigt Entdecken an?',
                'answer' => 'Personen, die:<ul><li>sich im Umkreis von :radius_km km um deinen gespeicherten Standort befinden und deren Standort in den letzten :location_max_age_days Tagen aktualisiert wurde,</li><li>ihr Profil ausgefüllt haben,</li><li>gegenseitig zur Einstellung „Auf der Suche nach?“ des anderen passen,</li><li>nicht gesperrt sind.</li></ul>Nicht angezeigt werden Personen, mit denen du schon ein Match hast oder die du bereits geliked hast, sowie Personen, bei denen einer von euch den anderen blockiert hat. Die Reihenfolge ist zufällig, wir laden höchstens :discover_max_candidates Profile auf einmal.',
            ],
            'empty-list' => [
                'question' => '„Keine weiteren Profile zum Entdecken.“ Warum ist die Liste leer?',
                'answer' => 'Wahrscheinlich hast du bereits alle in deinem Umkreis geliked, die die Bedingungen erfüllen, oder es sind gerade wenige Nutzer in deiner Nähe. Prüfe deine Einstellung „Auf der Suche nach?“ und schau später wieder vorbei (es kommen laufend neue Nutzer hinzu); mit dem Platinum-Tarif kannst du auch von einer anderen Stadt aus suchen.',
            ],
            'location-required' => [
                'question' => '„Teile deinen Standort, um Personen in deiner Nähe zu sehen.“ Was tun?',
                'answer' => 'Du hast keinen gespeicherten Standort. Klicke auf die Schaltfläche <strong>„Standort teilen“</strong> darunter und erlaube den Standortzugriff im Browser. Erhältst du eine Fehlermeldung, lies den Abschnitt „Standortfreigabe“.',
            ],
            'undo-like' => [
                'question' => 'Kann ich ein Like zurücknehmen?',
                'answer' => 'Nein, ein Like kann nicht zurückgenommen werden. Wenn die andere Person es nicht erwidert, läuft es nach :like_ttl_days Tagen ab, und danach könnt ihr euch wieder angezeigt werden. Ist bereits ein Match entstanden, kannst du es auf der Seite Matches aufheben oder die Person blockieren.',
            ],
            'skip-profile' => [
                'question' => 'Wie überspringe ich jemanden, der mich nicht interessiert?',
                'answer' => 'Klicke die Person einfach nicht an. Es gibt keine eigene „Gefällt mir nicht“-Schaltfläche, und die andere Person erfährt davon nichts. Beim Neuladen der Seite erhältst du Kandidaten in zufälliger Reihenfolge.',
            ],
            'who-liked-me' => [
                'question' => 'Kann ich herausfinden, wer mich geliked hat?',
                'answer' => 'Nein. Likes sind vertraulich - ihr erfahrt erst davon, wenn es gegenseitig ist, also ein Match entsteht.',
            ],
            'like-notification' => [
                'question' => 'Wird die andere Person benachrichtigt, wenn ich sie like?',
                'answer' => 'Nein, über das Like erhält sie keine Benachrichtigung. Wir benachrichtigen erst, wenn ein Match entsteht: Wer zuerst geliked hat, erhält eine Benachrichtigung (beim Glockensymbol und als Push-Benachrichtigung, falls aktiviert), und wer das Match ausgelöst hat, sieht sofort die Meldung „Neues Match!“.',
            ],
            'monthly-limit' => [
                'question' => '„Sie haben Ihr monatliches Match-Limit erreicht.“ Was bedeutet das?',
                'answer' => 'Das monatliche Kontingent zählt die vergebenen Likes: Jedes neue Like verbraucht eine Einheit, auch wenn daraus kein Match wird (auch das Annehmen einer QR-Einladung zählt als eine Einheit). Das Kontingent je Tarif: Free :limit_free, Standard :limit_standard, Premium :limit_premium, Platinum unbegrenzt. Der Zähler wird zu Beginn jedes Kalendermonats zurückgesetzt; beim Wechsel zu einem größeren Tarif gilt das neue Kontingent sofort.',
            ],
            'cannot-match' => [
                'question' => '„Mit diesem Benutzer kann kein Match erstellt werden.“ Warum?',
                'answer' => 'Die Person hat deinen Umkreis inzwischen eventuell verlassen, ihre Einstellung geändert, einer von euch hat den anderen blockiert, oder ihr Konto ist eingeschränkt. Aus Datenschutzgründen nennen wir den genauen Grund nicht. Lade die Seite neu, um eine aktuelle Liste zu erhalten.',
            ],
            'same-person-again' => [
                'question' => 'Warum sehe ich jemanden wieder, den ich bereits geliked oder mit dem ich ein Match hatte?',
                'answer' => 'Dafür gibt es zwei mögliche Gründe: Dein unerwidertes Like ist nach :like_ttl_days Tagen abgelaufen, oder einer von euch hat das Match aufgehoben - dann könnt ihr wieder im Entdecken des anderen erscheinen.',
            ],
            'filters' => [
                'question' => 'Kann ich nach Alter oder Entfernung filtern?',
                'answer' => 'Derzeit nicht. Der Umkreis beträgt für alle :radius_km km, und die Filterung nach Geschlecht legst du auf der Profilseite mit der Einstellung „Auf der Suche nach?“ fest.',
            ],
            'new-candidates' => [
                'question' => 'Wie bekomme ich neue Kandidaten?',
                'answer' => 'Lade die Seite Entdecken neu: Bei jedem Laden erhältst du eine frische, zufällige Liste der verfügbaren Nutzer in deinem Umkreis, die du noch nicht geliked hast.',
            ],
        ],
    ],

    'matches' => [
        'title' => 'Matches',
        'items' => [
            'what-is-match' => [
                'question' => 'Was ist ein Match?',
                'answer' => 'Ein Match entsteht, wenn sich zwei Nutzer in Entdecken gegenseitig liken oder wenn jemand die QR-Einladung des anderen annimmt. Danach könnt ihr euch Nachrichten schreiben.',
            ],
            'where-are-matches' => [
                'question' => 'Wo sehe ich meine Matches?',
                'answer' => 'Unter dem Menüpunkt <strong>„Matches“</strong>: Neue sind mit „Neu“ gekennzeichnet. Auf der Seite <strong>„Nachrichten“</strong> zeigt die obere Leiste die Matches, mit denen du noch nicht geschrieben hast, und die Liste links deine laufenden Unterhaltungen.',
            ],
            'new-match-notification' => [
                'question' => 'Woher weiß ich, dass ich ein neues Match habe?',
                'answer' => 'Hast du zuerst geliked, erhältst du eine Benachrichtigung beim Glockensymbol (und eine Push-Benachrichtigung, falls aktiviert). Hat dein Like das Match ausgelöst, erscheint sofort die Meldung „Neues Match!“. Auf der Seite Matches sind neue Matches mit „Neu“ gekennzeichnet.',
            ],
            'unmatch' => [
                'question' => 'Wie beende ich ein Match?',
                'answer' => 'Öffne auf der Seite <strong>„Matches“</strong> das Menü der Karte, wähle <strong>„Match aufheben“</strong> und bestätige. Das Match und eure gesamte Unterhaltung werden für beide gelöscht, und ihr könnt euch keine Nachrichten mehr schreiben. Später könnt ihr euch in Entdecken wieder begegnen; wenn du auch das nicht möchtest, wähle <strong>„Blockieren“</strong>.',
            ],
            'unmatch-vs-block' => [
                'question' => 'Was ist der Unterschied zwischen Match aufheben und Blockieren?',
                'answer' => '<ul><li><strong>Match aufheben:</strong> Das Match endet und die Unterhaltung wird gelöscht, ihr könnt euch aber später wieder liken.</li><li><strong>Blockieren:</strong> dasselbe, und zusätzlich erscheint ihr nicht mehr im Entdecken des anderen und könnt kein Match mehr bilden und euch nicht schreiben - in beide Richtungen.</li></ul>In keinem der Fälle benachrichtigen wir die andere Person gesondert.',
            ],
            'match-disappeared' => [
                'question' => 'Ein Match ist verschwunden. Was ist passiert?',
                'answer' => 'Die andere Person hat das Match aufgehoben oder dich blockiert, ihr Konto gelöscht, oder ihr Konto wurde gesperrt. Aus Datenschutzgründen sagen wir nicht, was davon geschehen ist. Die Unterhaltung lässt sich in diesem Fall nicht wiederherstellen.',
            ],
            'match-limit' => [
                'question' => 'Gibt es eine Begrenzung für die Anzahl der Matches?',
                'answer' => 'Die Anzahl der Matches ist nicht begrenzt; das monatliche Kontingent gilt für vergebene Likes (und das Annehmen von QR-Einladungen). Die Seiten Matches und Nachrichten listen deine :max_listed_matches neuesten Matches nach letzter Aktivität.',
            ],
            'rematch' => [
                'question' => 'Können wir nach dem Aufheben erneut ein Match bilden?',
                'answer' => 'Ja, wenn ihr euch beide in Entdecken erneut liked (und im Umkreis des anderen seid). Die frühere Unterhaltung kommt dabei nicht zurück. Nach einer Blockierung ist das nicht möglich.',
            ],
        ],
    ],

    'chat' => [
        'title' => 'Nachrichten',
        'items' => [
            'who-can-message' => [
                'question' => 'Wem kann ich Nachrichten schreiben?',
                'answer' => 'Nur deinen Matches. Gibt es zwischen euch kein Match (oder hat einer von euch den anderen blockiert), könnt ihr euch keine Nachrichten senden.',
            ],
            'start-conversation' => [
                'question' => 'Wie beginne ich eine Unterhaltung?',
                'answer' => 'Öffne die Seite <strong>„Nachrichten“</strong> und klicke in der oberen Leiste auf das Match, mit dem du noch nicht geschrieben hast. Gib deine Nachricht ein („Nachricht schreiben...“) und klicke auf <strong>„Senden“</strong> oder drücke die Eingabetaste.',
            ],
            'messages-disappeared' => [
                'question' => 'Warum sind meine Nachrichten verschwunden?',
                'answer' => 'Zum Schutz deiner Privatsphäre werden Nachrichten :chat_ttl_minutes Minuten nach dem Senden automatisch gelöscht - in der Unterhaltungsliste steht dann „Die Nachrichten sind abgelaufen“. Eine Unterhaltung wird auch gelöscht, wenn einer von euch das Match aufhebt oder den anderen blockiert. Gelöschte Nachrichten lassen sich nicht wiederherstellen.',
            ],
            'save-messages' => [
                'question' => 'Kann ich eine Unterhaltung speichern?',
                'answer' => 'Eine eigene Speicherfunktion gibt es nicht. <strong>„Meine Daten herunterladen“</strong> (Seite Mein Konto) enthält die zum Zeitpunkt des Downloads noch vorhandenen Nachrichten, die Nachrichten werden aber ohnehin nach :chat_ttl_minutes Minuten gelöscht.',
            ],
            'message-length' => [
                'question' => 'Wie lang darf eine Nachricht sein, und kann ich Bilder senden?',
                'answer' => 'Eine Nachricht darf höchstens 2000 Zeichen lang sein. Mit der Emoji-Schaltfläche kannst du Emojis einfügen. Bilder, Dateien oder Sprachnachrichten können derzeit nicht gesendet werden.',
            ],
            'cannot-send' => [
                'question' => '„Die Nachricht konnte nicht gesendet werden.“ Was tun?',
                'answer' => 'Prüfe deine Internetverbindung und lade die Seite neu. Wenn die Fehlermeldung besagt, dass ihr nicht gematcht seid oder einer von euch den anderen blockiert hat, ist das Match inzwischen beendet - dann können keine Nachrichten mehr gesendet werden.',
            ],
            'read-receipts' => [
                'question' => 'Sieht die andere Person, dass ich ihre Nachricht gelesen habe?',
                'answer' => 'Nein, wir zeigen keine Lesebestätigungen an. Die Zahl deiner ungelesenen Nachrichten siehst nur du auf deiner Seite; wenn du eine Unterhaltung öffnest, werden ihre Nachrichten als gelesen markiert.',
            ],
            'unread-badge' => [
                'question' => 'Was bedeutet die Zahl neben dem Menüpunkt Nachrichten?',
                'answer' => 'Die Anzahl deiner ungelesenen Nachrichten. Wenn du die betreffende Unterhaltung öffnest, sinkt die Zahl.',
            ],
            'online-status' => [
                'question' => 'Was bedeuten „Online“ und „Offline“?',
                'answer' => '„Online“ bedeutet, dass dein Match die Seite gerade in einem Browser geöffnet hat (auf einer beliebigen Seite); einige Minuten nach dem Schließen wechselt die Anzeige auf „Offline“. Deinen Status sehen nur deine Matches, und er lässt sich nicht verbergen. Wird bei einem Match keine der beiden Anzeigen gezeigt, ist sein Status unbekannt - zum Beispiel, weil es die App in einer anderen geografischen Region (z. B. außerhalb Europas) nutzt oder der Echtzeit-Dienst gerade nicht verfügbar ist.',
            ],
            'realtime-unavailable' => [
                'question' => '„Der Echtzeit-Dienst ist derzeit nicht verfügbar.“ Was bedeutet das?',
                'answer' => 'Die sofortige Nachrichtenzustellung ist vorübergehend nicht verfügbar. Nachrichten können trotzdem gesendet werden und kommen an, die Liste aktualisiert sich aber nicht sofort, sondern etwa alle 20 Sekunden, und der Online-Status wird nicht angezeigt. Meist behebt sich das von selbst - lade die Seite später neu.',
            ],
            'new-message-notification' => [
                'question' => 'Werde ich über neue Nachrichten benachrichtigt, wenn ich nicht auf der Seite bin?',
                'answer' => 'Ja, wenn du die Push-Benachrichtigungen eingeschaltet hast (auf der Seite <strong>„Benachrichtigungen und Standortfreigabe“</strong> oder mit der Schaltfläche <strong>„Benachrichtigungen aktivieren“</strong> auf der Seite Nachrichten). Pro Unterhaltung senden wir höchstens alle :push_coalesce_seconds Sekunden eine Benachrichtigung, um dich nicht zu überfluten. Neue Nachrichten erscheinen nicht beim Glockensymbol, sondern als Zahl neben dem Menüpunkt Nachrichten.',
            ],
            'older-messages' => [
                'question' => 'Wie sehe ich frühere Nachrichten in einer Unterhaltung?',
                'answer' => 'Scrolle in der Unterhaltung nach oben - frühere Nachrichten werden automatisch geladen. Verfügbar sind nur Nachrichten, die noch nicht abgelaufen sind (jünger als :chat_ttl_minutes Minuten).',
            ],
            'report-from-chat' => [
                'question' => 'Wie kann ich jemanden aus einer Unterhaltung heraus melden oder blockieren?',
                'answer' => 'Öffne im Kopfbereich der Unterhaltung das Konversationsmenü und wähle <strong>„Melden“</strong> oder <strong>„Blockieren“</strong>. Einzelheiten findest du im Abschnitt „Sicherheit: Blockieren und Melden“.',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Benachrichtigungen',
        'items' => [
            'bell' => [
                'question' => 'Was zeigt das Glockensymbol?',
                'answer' => 'Deine ungelesenen Benachrichtigungen: neue Matches und Nachrichten unseres Teams. Ein Klick auf eine Benachrichtigung öffnet die zugehörige Seite, mit <strong>„Alle als gelesen markieren“</strong> markierst du alle auf einmal als gelesen. Neue Chat-Nachrichten erscheinen nicht hier, sondern als Zahl neben dem Menüpunkt Nachrichten.',
            ],
            'read-notifications' => [
                'question' => 'Wo finde ich bereits gelesene Benachrichtigungen?',
                'answer' => 'Gelesene Benachrichtigungen bewahren wir nicht auf: Sobald du eine Benachrichtigung öffnest (oder auf <strong>„Alle als gelesen markieren“</strong> klickst), wird sie gelöscht. Ungelesene Benachrichtigungen werden nach :notification_ttl_days Tagen automatisch gelöscht. Deine neuen Matches findest du jederzeit auf der Seite <strong>„Matches“</strong>.',
            ],
            'enable-push' => [
                'question' => 'Wie schalte ich Push-Benachrichtigungen ein?',
                'answer' => 'Klicke auf deinen Namen, öffne <strong>„Benachrichtigungen und Standortfreigabe“</strong> und schalte den Schalter <strong>„Push-Benachrichtigungen“</strong> ein; der Browser fragt nach der Berechtigung - wähle „Zulassen“. Die Schaltfläche <strong>„Benachrichtigungen aktivieren“</strong> auf der Seite Nachrichten bewirkt dasselbe. Die Einstellung gilt pro Browser, du musst sie auf jedem Gerät separat einschalten.',
            ],
            'push-content' => [
                'question' => 'Worüber erhalte ich Push-Benachrichtigungen?',
                'answer' => 'Über neue Nachrichten (pro Unterhaltung höchstens eine alle :push_coalesce_seconds Sekunden), neue Matches und Nachrichten unseres Teams - und zwar dann, wenn die Seite gerade nicht geöffnet ist. Ist sie geöffnet, siehst du die Neuigkeiten sofort auf der Seite, und wir senden keine Push-Benachrichtigung.',
            ],
            'push-denied' => [
                'question' => 'Es heißt, Benachrichtigungen für diese Seite sind in meinem Browser blockiert. Was tun?',
                'answer' => 'Du hast die Berechtigung früher verweigert. Klicke auf das Schlosssymbol neben der Adressleiste, erlaube in den Website-Einstellungen Benachrichtigungen und lade die Seite neu. Prüfe auch die Benachrichtigungseinstellungen deines Betriebssystems (zum Beispiel den „Nicht stören“-Modus).',
            ],
            'push-unsupported' => [
                'question' => 'Warum kann ich Push-Benachrichtigungen nicht einschalten?',
                'answer' => 'Push-Benachrichtigungen benötigen eine sichere (https://) Verbindung und einen Browser, der sie unterstützt. Auf iPhone und iPad unterstützen Browser Web-Push-Benachrichtigungen nur eingeschränkt, daher lassen sie sich dort unter Umständen nicht einschalten. Wenn die Seite meldet, dass die Funktion nicht eingerichtet ist, ist sie vorübergehend nicht verfügbar - versuche es später erneut.',
            ],
            'push-not-arriving' => [
                'question' => 'Ich habe Push-Benachrichtigungen eingeschaltet, erhalte aber keine. Was tun?',
                'answer' => '<ul><li>Prüfe, ob die Browser-Berechtigung nicht widerrufen wurde (Schlosssymbol).</li><li>Schalte den „Nicht stören“- oder Energiesparmodus deines Betriebssystems aus.</li><li>Am Computer muss der Browser laufen.</li><li>Schalte den Schalter <strong>„Push-Benachrichtigungen“</strong> aus und wieder ein.</li></ul>',
            ],
            'disable-push' => [
                'question' => 'Wie schalte ich Push-Benachrichtigungen aus?',
                'answer' => 'Mit dem Schalter <strong>„Push-Benachrichtigungen“</strong> auf der Seite <strong>„Benachrichtigungen und Standortfreigabe“</strong>: Danach senden wir keine Push-Benachrichtigungen mehr an dieses Gerät. Die Browser-Berechtigung bleibt bestehen - wenn du sie ebenfalls widerrufen möchtest, nutze das Schlosssymbol neben der Adressleiste. Blockierst du die Benachrichtigungen im Browser, folgt der Schalter dem automatisch.',
            ],
            'emails' => [
                'question' => 'Welche E-Mails sendet ihr?',
                'answer' => 'Nur E-Mails zu deinem Konto: E-Mail-Bestätigung, Anmeldelink, Zurücksetzen des Passworts, Änderung der E-Mail-Adresse, Bestätigungscodes, Zahlungsprobleme und Zahlungsbestätigung, Rechnungen, Widerrufsbestätigung, Antworten auf deine Problemmeldungen, das Ergebnis deiner Meldungen, Sperrungen und Einspruchsentscheidungen. Diese können nicht abgeschaltet werden. Werbe-E-Mails dürfen wir nur mit deiner gesonderten Marketing-Einwilligung senden. Deine Marketing-Einwilligung kannst du jederzeit auf der Seite <strong>„Mein Konto“</strong> widerrufen.',
            ],
        ],
    ],

    'qr' => [
        'title' => 'Einladung per QR-Code',
        'items' => [
            'what-is-qr' => [
                'question' => 'Wofür ist die Einladung per QR-Code gut?',
                'answer' => 'Wenn du jemanden persönlich triffst, kannst du ihm deinen QR-Code zeigen: Scannt er ihn und nimmt an, entsteht sofort ein Match - Entdecken, die Entfernung und die Einstellung „Auf der Suche nach?“ spielen dabei keine Rolle.',
            ],
            'generate-qr' => [
                'question' => 'Wie erstelle ich einen QR-Code?',
                'answer' => 'Klicke auf deinen Namen und dann auf <strong>„Mit QR-Code einladen“</strong>. Hier siehst du, wie viele Codes du heute und in diesem Monat noch erstellen kannst; nach einem Klick auf <strong>„Ja, gib mir den QR-Code“</strong> erscheint der Code. Die andere Person scannt ihn mit der Kamera ihres Smartphones.',
            ],
            'accept-qr' => [
                'question' => 'Wie nehme ich eine QR-Einladung an?',
                'answer' => 'Scanne den Code mit der Kamera deines Smartphones und öffne den Link. Wenn du nicht angemeldet bist, melde dich zuerst an oder registriere dich - danach bringen wir dich zur Einladung zurück. Klicke auf <strong>„Annehmen“</strong>: Das Match entsteht, und du landest auf der Seite Matches.',
            ],
            'qr-validity' => [
                'question' => 'Wie lange ist ein QR-Code gültig?',
                'answer' => '60 Minuten, und er kann nur einmal angenommen werden. Mit <strong>„Neuen QR-Code erzeugen“</strong> kannst du einen neuen erstellen - auch das verbraucht einen aus deinem Kontingent.',
            ],
            'qr-limits' => [
                'question' => 'Wie viele QR-Codes kann ich erstellen?',
                'answer' => 'Je Tarif:<ul><li>Free: :qr_daily_free pro Tag, :qr_monthly_free pro Monat,</li><li>Standard: :qr_daily_standard pro Tag, :qr_monthly_standard pro Monat,</li><li>Premium: :qr_daily_premium pro Tag, :qr_monthly_premium pro Monat,</li><li>Platinum: :qr_daily_platinum pro Tag, unbegrenzt pro Monat.</li></ul>Jeder erstellte Code (auch neu erzeugte) zählt. Das Tageskontingent wird um Mitternacht zurückgesetzt, das Monatskontingent am ersten Tag des Monats.',
            ],
            'qr-invalid' => [
                'question' => '„Der QR-Code ist ungültig oder bereits abgelaufen/verwendet.“ Was tun?',
                'answer' => 'Der Code ist abgelaufen (nach 60 Minuten), jemand hat ihn bereits angenommen, oder der Einladende hat stattdessen einen neuen erzeugt. Bitte ihn, einen neuen Code zu erstellen.',
            ],
            'own-qr' => [
                'question' => '„Das ist Ihr eigener QR-Code.“ Was bedeutet das?',
                'answer' => 'Du hast deine eigene Einladung gescannt - du musst sie der Person zeigen, mit der du dich verbinden möchtest. Die eigene Einladung kann nicht angenommen werden.',
            ],
            'qr-counts-to-limit' => [
                'question' => 'Zählt das Annehmen einer QR-Einladung zu meinem monatlichen Kontingent?',
                'answer' => 'Ja, es verbraucht eine Einheit aus dem monatlichen Kontingent der annehmenden Person (demselben, das auch die Likes nutzen). Ist dein Kontingent aufgebraucht, kannst du die Einladung erst annehmen, wenn es im neuen Monat zurückgesetzt wird oder du zu einem größeren Tarif wechselst.',
            ],
            'already-connected' => [
                'question' => '„Sie sind bereits zuvor mit diesem Benutzer verbunden worden.“ Was bedeutet das?',
                'answer' => 'Ihr habt bereits ein Match, daher gibt es nichts anzunehmen - du findest die Person auf der Seite Matches oder Nachrichten.',
            ],
            'cannot-connect' => [
                'question' => '„Mit diesem Benutzer kann keine Verbindung hergestellt werden.“ Warum?',
                'answer' => 'Einer von euch hat den anderen blockiert, oder eines der Konten ist eingeschränkt. Aus Datenschutzgründen nennen wir den genauen Grund nicht.',
            ],
        ],
    ],

    'safety' => [
        'title' => 'Sicherheit: Blockieren und Melden',
        'items' => [
            'how-to-block' => [
                'question' => 'Wie blockiere ich jemanden?',
                'answer' => 'Wähle auf der Seite <strong>„Matches“</strong> im Menü der Karte oder im Menü einer Unterhaltung <strong>„Blockieren“</strong> und bestätige.',
            ],
            'block-effects' => [
                'question' => 'Was passiert, wenn ich jemanden blockiere?',
                'answer' => 'Euer Match endet, eure Unterhaltung wird gelöscht, und ihr könnt euch nicht mehr schreiben, erscheint nicht mehr im Entdecken des anderen und könnt kein neues Match bilden - in beide Richtungen. Deinen Online-Status sieht die Person ebenfalls nicht mehr. Über die Blockierung erhält sie keine gesonderte Benachrichtigung. Die Blockierung kannst du später im Bereich <strong>„Blockierte Nutzer“</strong> der Seite <strong>„Mein Konto“</strong> aufheben.',
            ],
            'unblock' => [
                'question' => 'Kann ich eine Blockierung rückgängig machen?',
                'answer' => 'Ja. Klicke auf deinen Namen, öffne die Seite <strong>„Mein Konto“</strong> und klicke auf der Karte <strong>„Blockierte Nutzer“</strong> auf <strong>„Blockierte Nutzer verwalten“</strong>. In der Liste hebst du die Blockierung mit <strong>„Blockierung aufheben“</strong> neben der Person auf. Danach könnt ihr wieder im Entdecken des anderen erscheinen, das frühere Match und die Unterhaltung werden aber nicht wiederhergestellt.',
            ],
            'how-to-report' => [
                'question' => 'Wie melde ich jemanden?',
                'answer' => 'Auf der Seite <strong>„Matches“</strong> mit <strong>„Melden“</strong> im Menü der Karte oder mit <strong>„Melden“</strong> im Menü einer Unterhaltung. Wähle den Grund (Spam, Belästigung, Fake-Profil, unangemessene Inhalte, minderjährige Person, Sonstiges), beschreibe auf Wunsch kurz, was passiert ist (höchstens 2000 Zeichen), und klicke auf <strong>„Meldung senden“</strong>.',
            ],
            'who-can-be-reported' => [
                'question' => 'Wen kann ich melden?',
                'answer' => 'Personen, mit denen du ein Match hast, oder die dir als Nutzer in deiner Umgebung angezeigt werden können. Andernfalls erhältst du die Meldung „Sie können nur jemanden melden, mit dem Sie ein Match haben oder der sich in Ihrer Nähe befindet.“',
            ],
            'after-report' => [
                'question' => 'Was passiert nach meiner Meldung?',
                'answer' => 'Unsere Moderatoren prüfen sie. Damit es auch dann Beweise gibt, wenn die Nachrichten zwischenzeitlich automatisch gelöscht werden, speichern wir bei der Meldung die letzten Nachrichten zwischen euch (höchstens :evidence_limit) für die Prüfung. Über das Ergebnis erhältst du eine E-Mail: Entweder haben wir gegen die Person Maßnahmen ergriffen, oder wir haben keinen Verstoß festgestellt.',
            ],
            'is-report-anonymous' => [
                'question' => 'Erfährt die gemeldete Person, dass ich sie gemeldet habe?',
                'answer' => 'Nein. Wir geben nicht preis, wer gemeldet hat; bei einer Sperrung sieht die betroffene Person nur die Kategorie des Meldegrunds.',
            ],
            'block-after-report' => [
                'question' => 'Blockiert eine Meldung die Person auch?',
                'answer' => 'Nein, eine Meldung blockiert nicht automatisch. Wenn du keinen Kontakt mehr möchtest, blockiere die Person zusätzlich.',
            ],
            'when-reported' => [
                'question' => 'Was passiert, wenn mich jemand meldet?',
                'answer' => 'Unsere Moderatoren prüfen die Meldung. Melden dich innerhalb von :auto_restrict_days Tagen mindestens :auto_restrict_reporters verschiedene Nutzer, oder meldet dich jemand wegen Minderjährigkeit, wird dein Konto für die Dauer der Prüfung automatisch eingeschränkt: Du kannst keine neuen Likes vergeben, und es kann kein neues Match entstehen, deine bestehenden Unterhaltungen funktionieren aber weiter. Ist die Meldung unbegründet, endet die Einschränkung; bei einem Regelverstoß können wir dein Konto sperren - darüber erhältst du eine E-Mail.',
            ],
            'safety-tips' => [
                'question' => 'Welche Sicherheitstipps sollte ich beachten?',
                'answer' => '<ul><li>Gib niemandem dein Passwort, deinen Anmeldelink oder einen Code - wir fragen auch nie danach.</li><li>Sende kein Geld und keine Gutscheinkarten an jemanden, den du nur online kennst.</li><li>Triff dich beim ersten Mal an einem öffentlichen Ort und sag einer vertrauten Person, wohin du gehst.</li><li>Teile persönliche Daten (Wohnadresse, Arbeitsplatz) nicht zu früh.</li><li>Melde verdächtiges Verhalten und blockiere die Person.</li></ul>',
            ],
            'in-danger' => [
                'question' => 'Was soll ich tun, wenn ich mich in Gefahr fühle?',
                'answer' => 'Bei unmittelbarer Gefahr rufe sofort den Notruf (in Europa 112). Melde und blockiere danach den betreffenden Nutzer, damit wir den Fall prüfen können.',
            ],
            'scam-suspicion' => [
                'question' => 'Was soll ich tun, wenn ich ein Fake-Profil oder einen Betrüger vermute?',
                'answer' => 'Melde die Person mit dem Grund „Fake-Profil“ oder „Spam“ und blockiere sie. Sende niemals Geld und klicke nicht auf verdächtige Links, die dir ein Unbekannter schickt.',
            ],
        ],
    ],

    'account' => [
        'title' => 'Kontoeinstellungen',
        'items' => [
            'where-settings' => [
                'question' => 'Wo finde ich meine Kontoeinstellungen?',
                'answer' => 'Klicke oben rechts auf deinen Namen und dann auf <strong>„Mein Konto“</strong>. Hier verwaltest du deine E-Mail-Adresse, deine Anmeldemethoden, dein Passwort, Erscheinungsbild und Sprache, blockierte Nutzer und deine Marketing-Einwilligung, kannst deine Daten herunterladen und dein Konto löschen.',
            ],
            'change-email' => [
                'question' => 'Wie ändere ich meine E-Mail-Adresse?',
                'answer' => 'Gib im Bereich <strong>„E-Mail-Adresse“</strong> der Seite <strong>„Mein Konto“</strong> die neue Adresse zweimal ein (bei Konten mit Passwort auch dein aktuelles Passwort) und klicke auf <strong>„E-Mail-Adresse ändern“</strong>. Der an die neue Adresse gesendete Link ist 60 Minuten gültig; die Änderung wird erst wirksam, wenn du auf den Link klickst, bis dahin bleibt deine alte Adresse. Eine laufende Änderung kannst du mit <strong>„Abbrechen“</strong> zurücknehmen.',
            ],
            'email-change-link' => [
                'question' => 'Die Bestätigungs-E-Mail an meine neue Adresse ist nicht angekommen oder der Link ist abgelaufen. Was tun?',
                'answer' => 'Sieh im Spam-Ordner nach und prüfe, ob du die Adresse richtig eingegeben hast. Der Link ist 60 Minuten gültig - ist er abgelaufen, gib die neue Adresse erneut ein. Nutzt inzwischen ein anderes Konto diese Adresse, kann die Änderung nicht abgeschlossen werden; gib dann eine andere Adresse ein.',
            ],
            'change-password' => [
                'question' => 'Wie ändere ich mein Passwort?',
                'answer' => 'Gib im Bereich <strong>„Passwort“</strong> der Seite <strong>„Mein Konto“</strong> dein aktuelles Passwort und zweimal das neue ein und klicke auf <strong>„Passwort ändern“</strong>. Das neue Passwort muss mindestens 8 Zeichen lang sein und Klein- und Großbuchstaben, eine Ziffer und ein Sonderzeichen enthalten.',
            ],
            'set-password' => [
                'question' => 'Ich melde mich ohne Passwort an. Wie lege ich eines fest?',
                'answer' => 'Klicke im Bereich <strong>„Passwort festlegen“</strong> der Seite <strong>„Mein Konto“</strong> zuerst auf die Schaltfläche zur Bestätigung per E-Mail-Code: Wir senden einen 6-stelligen Code an deine E-Mail-Adresse (:confirm_code_minutes Minuten gültig). Gib nach dem Code das neue Passwort zweimal ein und klicke auf <strong>„Passwort festlegen“</strong>. Danach kannst du dich auch mit E-Mail-Adresse und Passwort anmelden.',
            ],
            'reconfirm-identity' => [
                'question' => 'Warum fragt die Seite erneut nach meinem Passwort oder sendet mir einen Code per E-Mail?',
                'answer' => 'Vor sensiblen Aktionen (Ändern der E-Mail-Adresse, Ändern oder Festlegen eines Passworts, Löschen des Kontos) prüfen wir aus Sicherheitsgründen noch einmal, dass du es wirklich bist: bei Konten mit Passwort mit deinem Passwort, bei Konten ohne Passwort mit einem per E-Mail gesendeten Code. Danach fragen wir :reconfirm_minutes Minuten lang nicht erneut. Nach zu vielen falschen Codes kannst du es :confirm_lockout_minutes Minuten lang nicht erneut versuchen.',
            ],
            'sign-in-methods' => [
                'question' => 'Wo sehe ich, wie ich mich anmelden kann?',
                'answer' => 'Im Bereich <strong>„Anmeldemethoden“</strong> der Seite <strong>„Mein Konto“</strong>: E-Mail-Adresse und Passwort, Google-Konto, Facebook-Konto sowie deine (teilweise verdeckte) Telefonnummer, jeweils mit dem Datum der Verknüpfung.',
            ],
            'link-social' => [
                'question' => 'Wie verknüpfe ich mein Konto mit meinem Google- oder Facebook-Konto?',
                'answer' => 'Melde dich ab und melde dich auf der Anmeldeseite mit Google oder Facebook an. Stimmt die E-Mail-Adresse deines Google- oder Facebook-Kontos mit der deines Kontos überein (und ist sie bereits bestätigt), verknüpfen wir sie automatisch. Mit einer anderen E-Mail-Adresse würde ein neues Konto entstehen - schließe die Registrierung in diesem Fall nicht ab.',
            ],
            'unlink-social' => [
                'question' => 'Kann ich mein Google- oder Facebook-Konto trennen?',
                'answer' => 'Ja. Klicke im Bereich <strong>„Anmeldemethoden“</strong> der Seite <strong>„Mein Konto“</strong> neben dem Google- oder Facebook-Konto auf <strong>„Trennen“</strong> und bestätige. Das geht nur, wenn eine andere Anmeldemethode bleibt (Passwort, ein anderes soziales Konto, Telefonnummer oder der Anmeldelink per E-Mail) - andernfalls lege zuerst ein Passwort fest. Hinweis: Meldest du dich später erneut mit demselben Google- oder Facebook-Konto an, wird dein Konto wieder damit verknüpft. Wenn du den Zugriff auch auf Seiten von Google oder Facebook entziehen möchtest, tu das dort in den App-Berechtigungen.',
            ],
            'add-phone' => [
                'question' => 'Wie füge ich meinem Konto eine Telefonnummer hinzu?',
                'answer' => 'Wenn die Anmeldung per Telefon verfügbar ist, klicke im Bereich <strong>„Anmeldemethoden“</strong> der Seite <strong>„Mein Konto“</strong> auf <strong>„Telefonnummer hinzufügen“</strong>, gib die Nummer ein, tippe den per SMS erhaltenen Code ein und klicke auf <strong>„Bestätigen und speichern“</strong>. Wir nutzen die Nummer nur zur Anmeldung, speichern sie verschlüsselt, und andere Nutzer sehen sie nicht.',
            ],
            'phone-taken' => [
                'question' => '„Diese Telefonnummer gehört bereits zu einem anderen Konto.“ Was tun?',
                'answer' => 'Eine Nummer kann nur zu einem Konto gehören. Gehört das andere Konto auch dir, entferne die Nummer dort und füge sie danach hier hinzu. Gehört es nicht dir, schreib uns über <strong>„Problem melden“</strong>.',
            ],
            'remove-phone' => [
                'question' => 'Wie lösche oder ändere ich meine Telefonnummer?',
                'answer' => 'Klicke auf der Seite <strong>„Mein Konto“</strong> neben der Telefonnummer auf <strong>„Entfernen“</strong> und bestätige. Damit wird die Nummer aus deinem Konto gelöscht, und du kannst dich nicht mehr per SMS anmelden. Für eine neue Nummer füge sie danach mit <strong>„Telefonnummer hinzufügen“</strong> erneut hinzu.',
            ],
            'export-data' => [
                'question' => 'Wie lade ich meine Daten herunter?',
                'answer' => 'Mit <strong>„Meine Daten herunterladen“</strong> auf der Seite <strong>„Mein Konto“</strong> erhältst du eine JSON-Datei mit den zu deinem Konto gespeicherten Daten: Profil, Anmeldemethoden, akzeptierte rechtliche Erklärungen, Rechnungsdaten, Rechnungen, Abonnements, Zahlungsverlauf, Matches und die noch vorhandenen Nachrichten sowie deine vergebenen Likes. Dies ist höchstens dreimal pro Stunde möglich.',
            ],
            'delete-account' => [
                'question' => 'Wie lösche ich mein Konto?',
                'answer' => 'Klicke unten auf der Seite <strong>„Mein Konto“</strong> im Bereich <strong>„Gefahrenzone“</strong> auf <strong>„Konto löschen“</strong>, lies die Informationen, bestätige per Häkchen, dass du sie verstanden hast, und bestätige (dazu fragen wir eventuell nach deinem Passwort oder einem E-Mail-Code). Deine persönlichen Daten (Name, E-Mail-Adresse, Telefonnummer, Profil, Bild, Standort) werden gelöscht oder anonymisiert, deine Matches, Nachrichten und Likes werden gelöscht, und du kannst dich nicht mehr anmelden. Die Löschung kann nicht rückgängig gemacht werden.',
            ],
            'delete-what-remains' => [
                'question' => 'Was bleibt nach dem Löschen meines Kontos von mir gespeichert?',
                'answer' => 'Rechnungen und Daten zu Zahlungstransaktionen müssen wir aufgrund der Buchhaltungsvorschriften aufbewahren. Hatte dein Konto Käufe, bewahren wir zum Schutz vor Missbrauch einen nicht umkehrbaren Fingerabdruck (Hash) deiner E-Mail-Adresse und deiner Bankkarte :abuse_retention_months Monate lang auf.',
            ],
            'delete-with-subscription' => [
                'question' => 'Was passiert mit meinem Abonnement, wenn ich mein Konto lösche?',
                'answer' => 'Mit der Löschung endet dein Abonnement sofort, und für den verbleibenden, bereits bezahlten Zeitraum gibt es keine Erstattung. Sind seit dem Kauf noch keine :withdrawal_days Tage vergangen und möchtest du dein Widerrufsrecht nutzen, tu dies <strong>vor</strong> dem Löschen auf der Seite <strong>„Meine Abonnements“</strong> - nach dem Löschen können wir dich nicht mehr zuordnen. Wenn du einfach nicht mehr zahlen möchtest, genügt es, das Abonnement zu kündigen.',
            ],
            're-register' => [
                'question' => 'Kann ich mich nach dem Löschen meines Kontos mit derselben E-Mail-Adresse erneut registrieren?',
                'answer' => 'Ja. Hatte dein gelöschtes Konto jedoch Käufe, gewähren wir dem neuen Konto :abuse_retention_months Monate lang keine weitere Selbstbedienungs-Erstattung (dein gesetzliches Widerrufsrecht bleibt davon unberührt - schreib in diesem Fall dem Kundenservice).',
            ],
            'pause-account' => [
                'question' => 'Kann ich mein Konto pausieren statt es zu löschen?',
                'answer' => 'Eine eigene Pausenfunktion gibt es nicht, aber ein ähnliches Ergebnis erreichst du, wenn du die Standortfreigabe ausschaltest (so verschwindest du aus Entdecken bei anderen), die Push-Benachrichtigungen ausschaltest und dein Abonnement kündigst. Dein Konto und deine Matches bleiben so erhalten.',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Tarife und Abonnement',
        'items' => [
            'plans' => [
                'question' => 'Welche Tarife gibt es und was bieten sie?',
                'answer' => '<ul><li><strong>Free</strong> (kostenlos): :limit_free Likes pro Monat, QR-Einladungen :qr_daily_free pro Tag und :qr_monthly_free pro Monat.</li><li><strong>Standard:</strong> :limit_standard Likes pro Monat, QR-Einladungen :qr_daily_standard pro Tag und :qr_monthly_standard pro Monat.</li><li><strong>Premium:</strong> :limit_premium Likes pro Monat, QR-Einladungen :qr_daily_premium pro Tag und :qr_monthly_premium pro Monat.</li><li><strong>Platinum:</strong> unbegrenzte Likes, QR-Einladungen :qr_daily_platinum pro Tag und unbegrenzt pro Monat sowie manuelle Standortwahl (du kannst auch von einer anderen Stadt aus suchen).</li></ul>Die aktuellen Monatspreise in deiner Währung siehst du auf der Tarifseite.',
            ],
            'how-to-subscribe' => [
                'question' => 'Wie schließe ich ein Abonnement ab?',
                'answer' => 'Klicke auf deinen Namen, dann auf <strong>„Meine Abonnements“</strong> und auf <strong>„Tarife ansehen“</strong>. Wähle einen Tarif mit <strong>„Tarif wählen“</strong>; hast du deine Rechnungsdaten noch nicht angegeben, fragen wir zuerst danach, dann zahlst du auf der sicheren Zahlungsseite von Stripe. Danach leiten wir dich zurück; die Verarbeitung der Zahlung dauert meist einige Sekunden.',
            ],
            'renewal' => [
                'question' => 'Wie verlängert sich das Abonnement?',
                'answer' => 'Monatlich, automatisch, mit derselben Zahlungsmethode, bis du kündigst. Für jede Verlängerung stellen wir eine Rechnung aus, die du auch auf der Seite <strong>„Meine Rechnungen“</strong> findest.',
            ],
            'upgrade' => [
                'question' => 'Wie wechsle ich zu einem größeren Tarif?',
                'answer' => 'Wähle auf der Tarifseite den größeren Tarif mit <strong>„Tarif wählen“</strong>. Dabei berechnen wir sofort nur die anteilige Preisdifferenz zwischen den beiden Tarifen für den verbleibenden Zeitraum - nicht den vollen neuen Preis -, und das neue Kontingent gilt sofort. Dein Verlängerungsdatum ändert sich nicht.',
            ],
            'downgrade' => [
                'question' => 'Wie wechsle ich zu einem kleineren Tarif?',
                'answer' => 'Zu einem kleineren oder gleichen Tarif kann nicht direkt gewechselt werden. Kündige dein aktuelles Abonnement - es bleibt bis zum Ende des Zeitraums bestehen - und wähle danach auf der Tarifseite den kleineren Tarif.',
            ],
            'cancel' => [
                'question' => 'Wie kündige ich mein Abonnement?',
                'answer' => 'Klicke auf der Seite <strong>„Meine Abonnements“</strong> auf <strong>„Abonnement kündigen“</strong> und bestätige. Dein Abonnement bleibt bis zum Ende des bezahlten Zeitraums aktiv („gekündigt - aktiv bis Datum“), verlängert sich danach nicht, und wir belasten dich nicht mehr. Du kannst es auch über <strong>„Zahlungsmethode verwalten“</strong> auf der Stripe-Seite kündigen.',
            ],
            'undo-cancel' => [
                'question' => 'Ich habe es mir nach der Kündigung anders überlegt. Kann ich sie rückgängig machen?',
                'answer' => 'Eine eigene Schaltfläche zum Rückgängigmachen gibt es nicht. Ein gekündigtes Abonnement läuft bis zum Ende des bezahlten Zeitraums; wechselst du bis dahin zu einem größeren Tarif, verlängert sich das Abonnement wieder automatisch. Nach Ablauf des Zeitraums kannst du auf der Tarifseite jeden Tarif erneut abonnieren.',
            ],
            'subscription-ended' => [
                'question' => 'Was passiert, wenn mein Abonnement endet?',
                'answer' => 'Du kehrst zu den Kontingenten des Free-Tarifs zurück. Deine Matches und Unterhaltungen bleiben erhalten. Hast du mit Platinum einen manuellen Standort genutzt, gilt bei der nächsten Standortaktualisierung wieder dein echter Standort.',
            ],
            'refund' => [
                'question' => 'Kann ich eine Rückerstattung erhalten?',
                'answer' => 'Bei einem aktiven, noch nicht gekündigten Abonnement über <strong>„Rückerstattung anfordern“</strong> auf der Seite <strong>„Meine Abonnements“</strong>: Wir erstatten den anteiligen Betrag für den restlichen Teil des aktuellen Zeitraums, und dein Abonnement endet sofort. Ist der Zeitraum bereits abgelaufen, gibt es nichts zu erstatten. Gehörte zu deiner E-Mail-Adresse oder Bankkarte bereits früher ein Konto mit Käufen, können wir keine Selbstbedienungs-Erstattung gewähren - schreib in diesem Fall dem Kundenservice.',
            ],
            'withdrawal' => [
                'question' => 'Kann ich vom Kauf im Rahmen des 14-tägigen Widerrufsrechts zurücktreten?',
                'answer' => 'Wenn sich deine Rechnungsadresse (oder, falls keine vorhanden ist, das bei der Registrierung angegebene Land) in der Europäischen Union befindet, ja, innerhalb von :withdrawal_days Tagen nach Abschluss des Abonnements: Klicke auf der Seite <strong>„Meine Abonnements“</strong> auf <strong>„Ich widerrufe den Vertrag“</strong> und bestätige. Dein Abonnement endet sofort, wir erstatten den vollen gezahlten Betrag ohne Abzug auf die verwendete Zahlungsmethode (je nach Bank innerhalb weniger Tage sichtbar) und senden dir eine Bestätigung per E-Mail. Nach dem Absenden kann der Widerruf nicht zurückgenommen werden.',
            ],
            'withdrawal-not-visible' => [
                'question' => 'Ich sehe die Schaltfläche „Ich widerrufe den Vertrag“ nicht. Warum?',
                'answer' => 'Die Schaltfläche erscheint nur, wenn du ein aktives Abonnement hast, seit dessen Abschluss weniger als :withdrawal_days Tage vergangen sind, deine Rechnungsadresse in der Europäischen Union liegt und du dafür noch keinen Widerruf eingereicht hast. Wenn du meinst, berechtigt zu sein, schreib uns über <strong>„Problem melden“</strong>.',
            ],
            'withdrawal-manual' => [
                'question' => 'Nach dem Widerruf steht dort, dass die Erstattung bearbeitet wird. Wann erhalte ich sie?',
                'answer' => 'In bestimmten Fällen (zum Beispiel wenn zu deiner E-Mail-Adresse oder Karte bereits früher ein Kauf gehörte) bearbeitet ein Teammitglied die Erstattung. Gesetzlich erstatten wir spätestens innerhalb von 14 Tagen auf die verwendete Zahlungsmethode. Den Status siehst du auf der Seite <strong>„Meine Abonnements“</strong>.',
            ],
        ],
    ],

    'billing' => [
        'title' => 'Zahlung und Rechnungen',
        'items' => [
            'billing-details' => [
                'question' => 'Warum muss ich Rechnungsdaten angeben, und wo geht das?',
                'answer' => 'Für jede Zahlung stellen wir eine Rechnung aus, daher musst du vor der ersten Zahlung deine Rechnungsdaten angeben. Klicke auf deinen Namen und dann auf <strong>„Rechnungsdaten“</strong>. Pflichtangaben: Name / Firmenname, Land, Postleitzahl, Stadt und Adresse (für die USA auch der Bundesstaat). Die Rechnungs-E-Mail ist freiwillig - bleibt sie leer, senden wir die Rechnung an die E-Mail-Adresse deines Kontos.',
            ],
            'currency' => [
                'question' => 'In welcher Währung zahle ich?',
                'answer' => 'Nach dem Land deiner Rechnungsadresse: in Ungarn in Forint (HUF), in den anderen Ländern der Europäischen Union in Euro (EUR), in den USA in Dollar (USD), in Australien in Australischen Dollar (AUD), in anderen Ländern in Forint. Solange du keine Rechnungsadresse angegeben hast, zeigen wir die Preise nach deinem aktuellen Aufenthaltsort. Lautet deine Karte auf eine andere Währung, übernimmt deine Bank die Umrechnung.',
            ],
            'payment-methods' => [
                'question' => 'Wie kann ich bezahlen?',
                'answer' => 'Die Zahlung erfolgt auf der sicheren Zahlungsseite von Stripe mit Bankkarte bzw. den dort in deinem Land angebotenen weiteren Zahlungsmethoden. Deine Kartendaten verarbeitet Stripe - wir sehen und speichern sie nicht.',
            ],
            'change-card' => [
                'question' => 'Wie wechsle ich meine Bankkarte?',
                'answer' => 'Klicke auf der Seite <strong>„Meine Abonnements“</strong> auf <strong>„Zahlungsmethode verwalten“</strong>: Auf der sicheren Seite von Stripe kannst du deine Karte wechseln und deine Rechnungen auf Stripe-Seite einsehen. Das ist nach deiner ersten Zahlung verfügbar.',
            ],
            'invoices' => [
                'question' => 'Wo finde ich meine Rechnungen?',
                'answer' => 'Klicke auf deinen Namen und dann auf <strong>„Meine Rechnungen“</strong>. Hier siehst du deine Rechnungen und Gutschriften mit Rechnungsnummer und Status; mit <strong>„Ansehen“</strong> und <strong>„Herunterladen“</strong> (PDF) öffnest du sie. Die Rechnung senden wir außerdem per E-Mail an deine Rechnungs-E-Mail-Adresse (ersatzweise an die E-Mail-Adresse deines Kontos).',
            ],
            'wrong-invoice-data' => [
                'question' => 'Meine Rechnung enthält falsche Angaben. Was tun?',
                'answer' => 'Korrigiere deine Angaben auf der Seite <strong>„Rechnungsdaten“</strong> - das gilt für künftige Rechnungen. Zur Korrektur einer bereits ausgestellten Rechnung schreib uns über <strong>„Problem melden“</strong> unter Angabe der Rechnungsnummer.',
            ],
            'company-invoice' => [
                'question' => 'Kann ich eine Rechnung auf meine Firma erhalten?',
                'answer' => 'Im Feld <strong>„Name / Firmenname“</strong> kannst du den Firmennamen und bei der Adresse die Firmenadresse angeben. Ein eigenes Feld für eine Steuernummer gibt es derzeit nicht - brauchst du eine Rechnung mit Steuernummer, schreib uns vor der Zahlung über <strong>„Problem melden“</strong>.',
            ],
            'payment-history' => [
                'question' => 'Wo sehe ich meine Zahlungen?',
                'answer' => 'Klicke auf deinen Namen und dann auf <strong>„Zahlungsverlauf“</strong>. Hier siehst du jedes Zahlungsereignis (Abonnement gestartet, verlängert, Tarifwechsel, Rückerstattung usw.) mit Datum, Betrag und Status; ein Klick auf einen Eintrag zeigt auch die Transaktionsdetails.',
            ],
            'payment-processing' => [
                'question' => '„Ihre Zahlung wird bearbeitet.“ Wie lange dauert das?',
                'answer' => 'Meist einige Sekunden; die Seite aktualisiert sich von selbst. Ändert sich lange nichts, sieh auf der Seite <strong>„Zahlungsverlauf“</strong> nach oder lade die Seite neu. Starte keine neue Zahlung, solange der Status der vorherigen nicht geklärt ist.',
            ],
            'payment-cancelled' => [
                'question' => 'Ich habe die Zahlung abgebrochen. Wurde ich belastet?',
                'answer' => 'Nein. Brichst du die Zahlung auf der Zahlungsseite von Stripe ab, siehst du die Meldung „Sie haben die Zahlung abgebrochen.“, und wir belasten nichts. Du kannst jederzeit auf der Tarifseite neu beginnen.',
            ],
            'payment-failed' => [
                'question' => 'Die Zahlung oder die Verlängerung ist fehlgeschlagen. Was tun?',
                'answer' => 'Lehnt deine Karte die Belastung bei der Verlängerung ab, senden wir dir eine E-Mail mit dem Betreff „Ihre Zahlung ist fehlgeschlagen“. Prüfe Guthaben und Limit deiner Karte und ob Online-Zahlungen darauf erlaubt sind, und aktualisiere dann über <strong>„Zahlungsmethode verwalten“</strong> auf der Seite <strong>„Meine Abonnements“</strong> deine Zahlungsmethode, damit dein Abonnement nicht unterbrochen wird.',
            ],
            'payment-3ds' => [
                'question' => 'Meine Bank verlangt eine Bestätigung der Zahlung (3D Secure). Was tun?',
                'answer' => 'In diesem Fall senden wir dir eine E-Mail mit dem Betreff „Handlung für Ihre Zahlung erforderlich“: Klicke darin auf <strong>„Zahlung bestätigen“</strong> und gib die Zahlung in der App deiner Bank oder per SMS-Code frei. Ohne Bestätigung wird die Zahlung nicht ausgeführt.',
            ],
            'unknown-charge' => [
                'question' => 'Ich wurde doppelt belastet oder erkenne eine Belastung nicht. Was tun?',
                'answer' => 'Sieh auf den Seiten <strong>„Zahlungsverlauf“</strong> und <strong>„Meine Rechnungen“</strong> nach - beim Wechsel zu einem größeren Tarif erscheint zum Beispiel eine separate anteilige Differenzbelastung. Von der Bank nur vorgemerkte Beträge werden nach einigen Tagen von selbst freigegeben. Siehst du danach immer noch einen Fehler, schreib uns über <strong>„Problem melden“</strong>, bevor du die Belastung bei deiner Bank anfechtest - so können wir es schneller klären.',
            ],
            'refund-arrival' => [
                'question' => 'Wann kommt die Rückerstattung an?',
                'answer' => 'Wir veranlassen die Erstattung auf die verwendete Zahlungsmethode; je nach Bank erscheint sie meist innerhalb weniger Werktage auf deinem Konto. Für die Erstattung stellen wir eine Gutschrift aus, die du auf der Seite <strong>„Meine Rechnungen“</strong> findest.',
            ],
        ],
    ],

    'suspension' => [
        'title' => 'Sperrung und Einspruch',
        'items' => [
            'why-suspended' => [
                'question' => 'Warum wurde mein Konto gesperrt?',
                'answer' => 'Aufgrund der Prüfung einer Meldung oder eines Verstoßes gegen die Nutzungsbedingungen. Den Grund siehst du auf der nach der Anmeldung angezeigten Seite „Ihr Konto ist gesperrt“ und in der E-Mail, die wir dir zur Sperrung gesendet haben.',
            ],
            'what-can-i-do' => [
                'question' => 'Was kann ich während der Sperrung tun?',
                'answer' => 'Du erreichst nur die Einspruchsseite: Dort kannst du Einspruch einlegen, dich abmelden und, falls du berechtigt bist, von deinem Abonnement zurücktreten. Während der Sperrung erscheinst du nicht im Entdecken anderer, und es kann kein neues Match mit dir entstehen.',
            ],
            'how-to-appeal' => [
                'question' => 'Wie lege ich Einspruch ein?',
                'answer' => 'Melde dich an: Beschreibe auf der Seite „Ihr Konto ist gesperrt“ im Feld <strong>„Einspruchsnachricht“</strong>, warum du meinst, dass ein Fehler vorliegt (höchstens 2000 Zeichen), und klicke auf <strong>„Einspruch einreichen“</strong>. Es kann immer nur ein Einspruch gleichzeitig in Prüfung sein. Die Entscheidung senden wir dir per E-Mail; nehmen wir ihn an, ist dein Konto wieder voll nutzbar.',
            ],
            'appeal-denied' => [
                'question' => 'Mein Einspruch wurde abgelehnt. Was kann ich tun?',
                'answer' => 'Die Begründung der Ablehnung siehst du in der E-Mail und auf der Einspruchsseite („Nachricht zu Ihrem vorherigen Einspruch“). Hast du neue Informationen, kannst du dort einen neuen Einspruch einreichen.',
            ],
            'billing-during-suspension' => [
                'question' => 'Was passiert mit meinem Abonnement während der Sperrung?',
                'answer' => 'Solange die Sperrung andauert, ruht die Abrechnung deines Abonnements, und wir belasten dich nicht. Wird dein Einspruch abgelehnt oder dauert die Sperrung ohne laufenden Einspruch länger als :suspension_cancel_days Tage, kündigen wir dein Abonnement; die Gebühr für den bereits bezahlten Zeitraum erstatten wir dann nicht. Innerhalb von :withdrawal_days Tagen nach dem Kauf bleibt dein gesetzliches Widerrufsrecht auch während der Sperrung bestehen („Widerruf starten“).',
            ],
            'restricted' => [
                'question' => 'Ich kann keine neuen Likes vergeben („Mit diesem Benutzer kann kein Match erstellt werden.“), aber meine alten Unterhaltungen funktionieren. Warum?',
                'answer' => 'Dein Konto ist wahrscheinlich vorübergehend eingeschränkt, weil Meldungen über dich eingegangen sind, die wir noch prüfen. In dieser Zeit kann kein neues Match entstehen, deine bestehenden Unterhaltungen funktionieren aber weiter. Erweisen sich die Meldungen als unbegründet, endet die Einschränkung von selbst.',
            ],
        ],
    ],

    'legal' => [
        'title' => 'Rechtliche Dokumente und Datenschutz',
        'items' => [
            'where-documents' => [
                'question' => 'Wo kann ich die AGB und die Datenschutzerklärung lesen?',
                'answer' => 'Über den Link <strong>„Rechtliche Dokumente“</strong> unten auf der Seite, in der für dich geltenden aktuellen Fassung (nach deinem Land bzw. deiner Region). Die Angaben zum Anbieter findest du unter <strong>„Impressum“</strong>.',
            ],
            'accept-again' => [
                'question' => 'Warum soll ich die Erklärungen erneut akzeptieren?',
                'answer' => 'Wenn eine neue Fassung der Datenschutzerklärung oder der Allgemeinen Geschäftsbedingungen veröffentlicht wird, musst du sie für die weitere Nutzung akzeptieren. Lies sie und klicke dann auf <strong>„Erklärung(en) akzeptieren“</strong>. Die Marketing-Einwilligung bleibt freiwillig.',
            ],
            'acceptance-history' => [
                'question' => 'Wo sehe ich, was ich wann akzeptiert habe?',
                'answer' => 'Angemeldet auf der Seite <strong>„Rechtliche Dokumente“</strong> unten auf der Seite, auf der Karte <strong>„Meine akzeptierten Erklärungen“</strong>, oder im Bereich <strong>„Rechtliche Erklärungen“</strong> der Seite <strong>„Mein Konto“</strong>. Im Protokoll siehst du Datum, Dokument, Version, Land, Sprache und IP-Adresse - auch ein Widerruf der Marketing-Einwilligung steht dort. Dieselben Angaben sind auch in der Datei von <strong>„Meine Daten herunterladen“</strong> enthalten.',
            ],
            'withdraw-marketing' => [
                'question' => 'Wie widerrufe ich meine Marketing-Einwilligung?',
                'answer' => 'Klicke auf deinen Namen, öffne die Seite <strong>„Mein Konto“</strong> und klicke auf der Karte <strong>„Marketing-Einwilligung“</strong> auf <strong>„Einwilligung widerrufen“</strong>. Der Widerruf gilt sofort, wird im Protokoll deiner akzeptierten Erklärungen festgehalten und hat keinen Einfluss auf dein Konto oder die Nutzung des Dienstes. An derselben Stelle kannst du später mit <strong>„Ich willige ein“</strong> erneut einwilligen. Die Karte wird nur angezeigt, wenn für dein Land eine Marketing-Erklärung veröffentlicht ist.',
            ],
            'what-data' => [
                'question' => 'Welche Daten speichert ihr über mich?',
                'answer' => 'Deine Registrierungs- und Profildaten (Name, E-Mail-Adresse, Geburtsdatum, Geschlecht, Präferenz, Profilbild, ggf. Telefonnummer), deinen Standort (wenn du ihn teilst), deine Matches, deine Likes, deine noch nicht abgelaufenen Nachrichten, deine rechtlichen Zustimmungen sowie bei einem Kauf deine Rechnungs- und Zahlungsdaten. Die genaue Liste findest du in der Datei von <strong>„Meine Daten herunterladen“</strong>, die Einzelheiten in der Datenschutzerklärung.',
            ],
            'data-sharing' => [
                'question' => 'Gebt ihr meine Daten weiter?',
                'answer' => 'Wir verkaufen deine Daten nicht. Für den Betrieb des Dienstes setzen wir vertraglich gebundene Auftragsverarbeiter ein (zum Beispiel Stripe für Kartenzahlungen, einen Rechnungsdienstleister für Rechnungen und Amazon Web Services für den SMS-Versand). Von Google und Facebook erhalten wir nur deine Kennung und deine E-Mail-Adresse, und wir posten nie in deinem Namen. Einzelheiten in der Datenschutzerklärung.',
            ],
            'gdpr-rights' => [
                'question' => 'Wie mache ich meine Datenschutzrechte geltend?',
                'answer' => '<ul><li><strong>Auskunft, Datenübertragbarkeit:</strong> „Meine Daten herunterladen“ auf der Seite Mein Konto.</li><li><strong>Berichtigung:</strong> auf den Seiten Profil und Mein Konto; was du dort nicht ändern kannst, über „Problem melden“.</li><li><strong>Löschung:</strong> „Konto löschen“ auf der Seite Mein Konto.</li><li><strong>Widerspruch, Einschränkung, sonstige Anliegen:</strong> schreib uns über „Problem melden“.</li></ul>Die Einzelheiten enthält die Datenschutzerklärung.',
            ],
            'message-privacy' => [
                'question' => 'Wer sieht meine Nachrichten?',
                'answer' => 'Nur du und dein Gesprächspartner. Nachrichten werden nach :chat_ttl_minutes Minuten automatisch gelöscht. Ausnahme: Meldet einer von euch den anderen, speichern wir zum Zeitpunkt der Meldung die letzten Nachrichten (höchstens :evidence_limit) für die Moderatoren.',
            ],
        ],
    ],

    'travel' => [
        'title' => 'Reisen und Regionswechsel',
        'items' => [
            'temporary-or-permanent' => [
                'question' => 'Ich bin im Ausland, und es wird gefragt, ob ich mich vorübergehend oder dauerhaft hier aufhalte. Was soll ich wählen?',
                'answer' => 'Rechtliche Dokumente können je nach Region unterschiedlich sein, deshalb fragen wir. Wenn du nur verreist bist, wähle <strong>„Ich halte mich hier vorübergehend auf.“</strong>: Es gelten weiterhin die Dokumente deiner eigenen Region, und nach deiner Rückkehr wird dies automatisch zurückgesetzt. Bist du dauerhaft hierher gezogen, wähle <strong>„Dies ist mein dauerhafter Aufenthaltsort.“</strong> - dann gelten die hiesigen Dokumente für dich, und du musst sie eventuell akzeptieren.',
            ],
            'region-blocked' => [
                'question' => '„Diese Region ist vorübergehend nicht verfügbar.“ Was bedeutet das?',
                'answer' => 'Die App läuft je geografischer Region (zum Beispiel in Europa und Amerika) auf getrennten Servern. Wechselt dein Konto schneller die Region, als es physisch möglich wäre, schränken wir vorsorglich den Zugriff aus der neuen Region für :region_cooldown_minutes Minuten (ab dem letzten Wechsel) ein. Die Seite zeigt, ab wann du sie nutzen kannst; bis dahin kannst du deine vorherige Region uneingeschränkt nutzen. Oft ist ein VPN die Ursache - schalte es aus.',
            ],
            'vpn' => [
                'question' => 'Darf ich ein VPN nutzen?',
                'answer' => 'Wir verbieten es nicht, empfehlen es aber nicht: Durch ein VPN erkennen wir möglicherweise das falsche Land, was zu unnötigen Regionsabfragen, anderen rechtlichen Dokumenten und Währungen, einer vorübergehenden Regionssperre und einem ungenauen Standort führen kann.',
            ],
            'discover-abroad' => [
                'question' => 'Wen zeigt Entdecken auf Reisen an?',
                'answer' => 'Bei eingeschalteter Standortfreigabe Personen im Umkreis von :radius_km km um deinen aktuellen Standort. Mit dem Platinum-Tarif kannst du die Zielstadt vor der Reise auch manuell festlegen, im Bereich <strong>„Standort ändern“</strong> der Seite <strong>„Benachrichtigungen und Standortfreigabe“</strong>.',
            ],
            'chat-other-region' => [
                'question' => 'Kann ich mit einem Match schreiben, das sich in einer anderen Region befindet?',
                'answer' => 'Ja, Nachrichten kommen auch dann an. Der Online-Status wird jedoch nicht immer angezeigt.',
            ],
            'currency-abroad' => [
                'question' => 'Im Ausland sehe ich die Preise in einer anderen Währung. Warum?',
                'answer' => 'Solange du keine Rechnungsadresse angegeben hast, wählen wir die Währung nach deinem aktuellen Aufenthaltsort. Sobald du deine Rechnungsdaten speicherst, bestimmt ab dann das Land deiner Rechnungsadresse die Währung.',
            ],
        ],
    ],

    'support' => [
        'title' => 'Problemmeldung und Kundenservice',
        'items' => [
            'how-to-report-issue' => [
                'question' => 'Wie melde ich einen Fehler oder ein Problem?',
                'answer' => 'Klicke unten auf der Seite auf <strong>„Problem melden“</strong> und wähle, welchen Bereich dein Problem betrifft. Zuerst zeigen wir die passenden häufigen Fragen; helfen sie nicht, kannst du angemeldet (falls verfügbar) den KI-Assistenten fragen oder das Formular ausfüllen: Betreff (optional) und eine ausführliche Beschreibung des Problems (höchstens 4000 Zeichen), dann <strong>„Meldung absenden“</strong>.',
            ],
            'report-as-guest' => [
                'question' => 'Kann ich euch auch ohne Anmeldung schreiben?',
                'answer' => 'Ja, aber nur zu Problemen bei Registrierung, Kontoaktivierung und Anmeldung (oder „Sonstiges“), und du musst deine E-Mail-Adresse angeben, damit wir antworten können. Für alle anderen Themen melde dich bitte an.',
            ],
            'ai-assistant' => [
                'question' => 'Was kann der KI-Assistent?',
                'answer' => 'Er gibt zum gewählten Thema kurze, praktische Hilfe und antwortet in der Sprache, in der du schreibst. Änderungen an deinem Konto oder Rückerstattungen kann er nicht vornehmen - schreib uns in solchen Fällen. Nach einigen (:ai_questions_before_email) Fragen erscheint die Schaltfläche <strong>„Ich schreibe lieber eine E-Mail“</strong>; die Unterhaltung wird dann deiner Meldung beigefügt, sodass du nicht alles erneut schreiben musst.',
            ],
            'my-tickets' => [
                'question' => 'Wo sehe ich meine Meldungen und die Antworten?',
                'answer' => 'Klicke auf deinen Namen und dann auf <strong>„Meine Anmerkungen/Beschwerden“</strong>. Hier siehst du den Status deiner Meldungen („Neu“, „Beantwortet“, „Geschlossen“) und beim Öffnen auch unsere Antwort. Über die Antwort senden wir dir zusätzlich eine E-Mail.',
            ],
            'response-time' => [
                'question' => 'Wie schnell bekomme ich eine Antwort?',
                'answer' => 'Wir bemühen uns, jede Meldung so schnell wie möglich zu beantworten. Sobald wir geantwortet haben, erhältst du eine E-Mail, und die Antwort erscheint auch auf der Seite „Meine Anmerkungen/Beschwerden“.',
            ],
            'report-limit' => [
                'question' => 'Warum kann ich keine weitere Meldung senden?',
                'answer' => 'Zum Schutz vor Missbrauch können höchstens 5 Meldungen pro Stunde gesendet werden. Warte etwas oder beschreibe alle Probleme in einer einzigen Meldung.',
            ],
            'report-language' => [
                'question' => 'In welcher Sprache kann ich schreiben?',
                'answer' => 'Du kannst in jeder unterstützten Sprache schreiben (Ungarisch, Englisch, Deutsch, Französisch, Spanisch), und die E-Mail zur Antwort senden wir ebenfalls in deiner Sprache.',
            ],
            'error-page' => [
                'question' => 'Ich habe eine Seite „Ein interner Serverfehler ist aufgetreten“ erhalten. Was tun?',
                'answer' => 'Wir werden über den Fehler automatisch informiert. Versuche es später erneut. Wenn du benachrichtigt werden möchtest, sobald er behoben ist, klicke auf der Fehlerseite auf <strong>„Benachrichtigen, wenn dieser Fehler behoben ist“</strong>. Deine Abonnements und den Status der Fehler („Behebung läuft“, „Fehler behoben“) verfolgst du nach einem Klick auf deinen Namen auf der Seite <strong>„Meine Fehlerbenachrichtigungen“</strong>.',
            ],
            'complaint' => [
                'question' => 'Wie kann ich mich beschweren?',
                'answer' => 'Beschreibe deine Beschwerde ausführlich auf der Seite <strong>„Problem melden“</strong> (in der passendsten Kategorie), und wir antworten dir. Deine eingereichten Beschwerden verfolgst du auf der Seite <strong>„Meine Anmerkungen/Beschwerden“</strong>. Die Kontaktdaten des Anbieters findest du im <strong>„Impressum“</strong>.',
            ],
        ],
    ],
];
