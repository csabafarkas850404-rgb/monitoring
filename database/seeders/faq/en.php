<?php

/**
 * A GYIK induló tartalma angolul - a kulcsoknak pontosan meg kell egyezniük a
 * magyar mesterpéldányéval (database/seeders/faq/hu.php), lásd ott.
 */
return [
    'general' => [
        'title' => 'General information',
        'items' => [
            'what-is-it' => [
                'question' => 'What is this site for?',
                'answer' => 'This is a web application you can use after creating an account. Set up your profile, use the features of your plan, and manage your account, subscription and billing details from your account menu.',
            ],
            'is-it-free' => [
                'question' => 'Is it free to use?',
                'answer' => 'Yes, registration and the basic features are free (Free plan). If you need more, you can choose a paid plan (Standard, Premium or Platinum) with higher limits and additional features. You can see the prices in your own currency on the plans page.',
            ],
            'minimum-age' => [
                'question' => 'How old do I have to be to use the site?',
                'answer' => 'Only adults can register. The age limit is :min_age years by default, but it is higher in some countries or states (for example 19 or 21) - we check it at registration based on the rules of the country you select. If you come across a user who seems to be a minor, report them with the “Underage user” reason: such a report restricts the account immediately until we have reviewed it.',
            ],
            'devices' => [
                'question' => 'Which devices and browsers does it work on?',
                'answer' => 'The site works in a web browser on computers, tablets and phones. We recommend an up-to-date version of a modern browser (Chrome, Firefox, Safari, Edge) with JavaScript and cookies enabled. Push notifications also need your browser’s permission - it asks for this the first time you turn them on.',
            ],
            'language' => [
                'question' => 'How do I change the language?',
                'answer' => 'On your first visit we use your browser’s language if it is one of the supported ones (Hungarian, English, German, French, Spanish) - otherwise the site is shown in Hungarian. You can switch at any time with the language selector at the bottom of the page (even without logging in), or, when logged in, in the <strong>“Appearance &amp; language”</strong> section of the <strong>“My account”</strong> page: the page switches as soon as you choose a language. We remember your choice and also send account-related emails in this language.',
            ],
            'dark-mode' => [
                'question' => 'Is there a dark mode?',
                'answer' => 'Yes. On the <strong>“My account”</strong> page, in the <strong>“Appearance &amp; language”</strong> section, use the <strong>“Toggle dark/light mode”</strong> button. The setting is stored in that browser, so you need to choose it separately on each device. Light mode is the default.',
            ],
            'cookies' => [
                'question' => 'How can I change my cookie settings?',
                'answer' => 'You can open the settings at any time with the <strong>“Cookie settings”</strong> button at the bottom of the page. Required cookies are needed for the site to work and cannot be turned off; you can allow or block analytics and marketing cookies separately, or accept or reject them all with one click.',
            ],
            'session-expired' => [
                'question' => 'What does the message “Your session expired” mean?',
                'answer' => 'For security reasons, every form has a time-limited token. If a page has been open for a very long time (for example, your computer went to sleep), this can expire. The page then reloads - just submit the form again. During normal use the site keeps it fresh in the background automatically.',
            ],
            'logged-out' => [
                'question' => 'Why was I logged out?',
                'answer' => 'If you did not tick <strong>“Remember Me”</strong>, your session expires after :session_minutes minutes of inactivity and you need to log in again. Deleting your browser cookies, or closing a private (incognito) window, also logs you out. Google and Facebook logins are remembered automatically.',
            ],
            'where-to-get-help' => [
                'question' => 'Where can I get help if I cannot find the answer here?',
                'answer' => 'Click the <strong>“Report an issue”</strong> link at the bottom of the page and choose which part of the site your problem is about. We first show the related frequently asked questions, then (when logged in, if available) the AI assistant, and finally a form where you can write to us. You can follow your submitted reports and our replies on the <strong>“My remarks/complaints”</strong> page, which you find by clicking your name.',
            ],
        ],
    ],

    'registration' => [
        'title' => 'Registration',
        'items' => [
            'how-to-register' => [
                'question' => 'How do I register?',
                'answer' => 'Click the <strong>“Register”</strong> menu item. You can choose:<ul><li>a Google or Facebook account (<strong>“Google login”</strong>, <strong>“Facebook login”</strong>),</li><li>your phone number, if you see the <strong>“Sign up with phone number”</strong> button,</li><li>or an email address and password using the form.</li></ul>In every case you enter your name, your date of birth and the country whose legal documents you accept. After registering by email, you need to activate your account with the link in the email we send you.',
            ],
            'password-rules' => [
                'question' => 'What kind of password do I need?',
                'answer' => 'At least 8 characters, including a lowercase letter, an uppercase letter, a number and a special character (for example !, @, #). We store your password encrypted, so not even we can see it.',
            ],
            'why-birthdate' => [
                'question' => 'Why do I have to give my date of birth?',
                'answer' => 'To check that you are an adult. Other users cannot see your date of birth. It cannot be changed later, so please enter it carefully.',
            ],
            'wrong-birthdate' => [
                'question' => 'I entered the wrong date of birth. Can it be corrected?',
                'answer' => 'Not on the site, because the date of birth cannot be changed after registration. Write to us on the <strong>“Report an issue”</strong> page (in the “Profile” category), and we will correct it once you have proven the correct date.',
            ],
            'minimum-age-error' => [
                'question' => 'Why does it say I must be at least X years old?',
                'answer' => 'To register, you must have reached the age of majority of the selected country (or state). This is :min_age years by default, but it is higher in some places, for example 19 or 21 in certain US states and Canadian provinces. If you have not reached it yet, unfortunately you cannot register.',
            ],
            'which-country' => [
                'question' => 'Which country should I choose when registering?',
                'answer' => 'The country where you live. It determines which version of the Privacy Policy and the Terms and Conditions applies to you. By default, the site suggests a country based on your current location.',
            ],
            'email-taken' => [
                'question' => 'It says an account already exists for my email address. What should I do?',
                'answer' => 'Someone has already registered with this email address. Your options:<ul><li>log in on the <strong>“Login”</strong> page,</li><li>if you do not remember your password (or never had one because you registered with Google, Facebook or a phone number), request a new one using the <strong>“Forgot Your Password?”</strong> link,</li><li>or log in without a password with the <strong>“Log in with an email link”</strong> button.</li></ul>',
            ],
            'email-rejected' => [
                'question' => 'Why is my email address not accepted?',
                'answer' => 'Check that you typed it correctly. You cannot register with addresses from temporary (disposable) email providers, nor with addresses blocked because of abuse. Use your real email address that you read regularly - this is where we send important messages about your account.',
            ],
            'social-registration' => [
                'question' => 'Can I register with a Google or Facebook account?',
                'answer' => 'Yes. From Google or Facebook we only receive your ID and your email address - not your name or profile picture - and we never post on your behalf. After logging in you still need to enter your name, date of birth and country and accept the documents; if the provider did not share your email address, we ask for that too. If you already have a confirmed account with the same email address, we link the Google or Facebook account to it automatically.',
            ],
            'social-email-exists' => [
                'question' => 'When registering with Google or Facebook, it says an account already exists for the email address. Why?',
                'answer' => 'There is already an account with this email address, but its email address has not been confirmed yet. For security reasons we do not link the two sign-in methods automatically in this case. Log in to the existing account (with your password or an email link - which also confirms the address); after that, Google or Facebook login will automatically connect to this account.',
            ],
            'phone-registration' => [
                'question' => 'Can I register with my phone number?',
                'answer' => 'Yes, if you see the phone number button on the login or registration page. Enter your mobile number and the code you receive by SMS; then, if you do not have an account yet, enter your name, date of birth, email address and country. You need to confirm the email address with the link we send. At the moment we can only send SMS to mobile numbers from certain countries (for example Hungary).',
            ],
            'robot-check' => [
                'question' => 'Registration fails with a “not a robot” error or because of too many attempts. What should I do?',
                'answer' => 'Reload the page and try again. If you use an ad or tracking blocker or a VPN, turn it off temporarily. Only a few registration attempts per minute are allowed from the same network - if you have reached this, wait a minute.',
            ],
            'marketing-consent' => [
                'question' => 'Do I have to accept the marketing consent?',
                'answer' => 'No. Accepting the Privacy Policy and the Terms and Conditions is required, but the marketing consent is voluntary - you can use the site fully without it. If a marketing declaration is published, you can later give or withdraw it at any time on the <strong>“Marketing consent”</strong> card of the <strong>“My account”</strong> page.',
            ],
        ],
    ],

    'activation' => [
        'title' => 'Account activation (email confirmation)',
        'items' => [
            'why-verify' => [
                'question' => 'Why do I need to confirm my email address?',
                'answer' => 'This way we know that the address really belongs to you and that only you receive the emails about your account. Until you confirm it, after logging in you can only reach the confirmation page, the <strong>“My account”</strong> page (for example, to correct a mistyped email address), requesting a new password and reporting an issue. If you need help, write to us on the <strong>“Report an issue”</strong> page in the “Account activation” category - whether you are logged in or not.',
            ],
            'email-not-received' => [
                'question' => 'I did not receive the confirmation email. What should I do?',
                'answer' => '<ul><li>Wait a few minutes and check your spam (junk) and “Promotions” folders too.</li><li>On the confirmation page, check that we sent it to the right address (“We sent the confirmation link to:”). If you mistyped it, you can correct it on the <strong>“My account”</strong> page.</li><li>Request a new email with the <strong>“Request a new link”</strong> button.</li><li>If it still does not arrive, use the <strong>“request a new password”</strong> link on the confirmation page, or log out and log in with an email link - both also activate your account.</li></ul>',
            ],
            'link-expired' => [
                'question' => 'The confirmation link has expired or does not work. What should I do?',
                'answer' => 'The confirmation link is valid for :verify_link_minutes minutes. Log in and request a new one with the <strong>“Request a new link”</strong> button on the confirmation page. Always use the link from the most recent email.',
            ],
            'typo-in-email' => [
                'question' => 'I mistyped my email address when registering. What should I do?',
                'answer' => 'You do not need to register again - the <strong>“My account”</strong> page is available before confirmation too. While logged in, click your name, open <strong>“My account”</strong>, enter the correct address in the <strong>“Email address”</strong> section and confirm with your password. We send a confirmation link to the new address: when you click it, the address is changed and your account is activated at the same time. If you get stuck, write to us on the <strong>“Report an issue”</strong> page in the “Account activation” category.',
            ],
            'other-device' => [
                'question' => 'I opened the confirmation link on another device or browser. Is that a problem?',
                'answer' => 'No. The confirmation link works on any device, even without logging in. After confirming, you are taken to the login page (or to the home page if you are logged in there).',
            ],
            'resend-limit' => [
                'question' => 'How many times can I request a new confirmation email?',
                'answer' => 'A few times per minute. If you get a “too many attempts” message, wait a minute. More emails will not speed up delivery - check your spam folder instead.',
            ],
            'social-phone-verification' => [
                'question' => 'Do I also need to confirm my email address if I registered with Google, Facebook or a phone number?',
                'answer' => 'With Google or Facebook usually not, because the provider has already confirmed your address; but if it did not share it (and you entered it yourself), you need to confirm it. When registering with a phone number, you always need to confirm the email address you entered with the link we send.',
            ],
        ],
    ],

    'login' => [
        'title' => 'Logging in',
        'items' => [
            'login-methods' => [
                'question' => 'What ways can I log in?',
                'answer' => 'On the <strong>“Login”</strong> page:<ul><li>with your email address and password,</li><li>with a Google or Facebook account,</li><li>without a password, with a one-time link sent by email,</li><li>with your phone number and an SMS code, if this option is available.</li></ul>You can see which methods belong to your account in the <strong>“Sign-in methods”</strong> section of the <strong>“My account”</strong> page.',
            ],
            'wrong-credentials' => [
                'question' => 'I get the error “These credentials do not match our records.” What should I do?',
                'answer' => 'Check your email address and password (including Caps Lock) - you can use the eye icon next to the password field to see what you typed. If your account was created by registering with Google, Facebook or a phone number, it has no password: log in the same way, or set a password with the <strong>“Forgot Your Password?”</strong> link.',
            ],
            'too-many-attempts' => [
                'question' => 'I get the message “Too many login attempts.” What does it mean?',
                'answer' => 'After a few failed attempts we temporarily block further attempts to protect your account. Wait for the time shown in the message (usually a minute), or in the meantime log in with an email link or request a new password.',
            ],
            'forgot-password' => [
                'question' => 'I forgot my password. How can I set a new one?',
                'answer' => 'On the login page click the <strong>“Forgot Your Password?”</strong> link, enter your email address and click <strong>“Send Password Reset Link”</strong>. The link in the email is valid for :reset_link_minutes minutes. After saving your new password we log you in automatically, and if your account was not activated yet, we take care of that too.',
            ],
            'reset-email-not-received' => [
                'question' => 'The password reset email does not arrive. What should I do?',
                'answer' => 'Check your spam folder and make sure you entered the address you registered with (if there is no account for the address, the page tells you). You can request a new email after about a minute. If your account was created by registering with Google, Facebook or a phone number with a different email address, try that address.',
            ],
            'reset-link-invalid' => [
                'question' => '“This password reset token is invalid.” What should I do?',
                'answer' => 'The link has expired (after :reset_link_minutes minutes), has already been used, or you have requested a newer one since. Request a new link on the <strong>“Forgot Your Password?”</strong> page and always use the one in the latest email.',
            ],
            'login-link' => [
                'question' => 'How does logging in with an email link work?',
                'answer' => 'Click the <strong>“Log in with an email link”</strong> button, enter your email address, and we send you a login link. The link is valid for :login_link_minutes minutes and can be used only once; when you request a new link, the previous one stops working. Open it in the browser or on the device where you want to log in, then click the <strong>“Log in”</strong> button (this is needed because some email systems open links automatically). It also works for accounts registered with Google, Facebook or a phone number, and it activates an account that has not been activated yet.',
            ],
            'login-link-not-received' => [
                'question' => 'I did not receive the login link. What should I do?',
                'answer' => 'For security reasons we show the same message even if there is no account for the address - in that case we do not send an email. Check the address and your spam folder; after :login_link_resend_seconds seconds you can request a new link with the <strong>“Send a new link”</strong> button, or enter another address with the <strong>“Use another email address”</strong> button.',
            ],
            'login-link-invalid' => [
                'question' => '“This login link is invalid, has expired or has already been used.” What should I do?',
                'answer' => 'Request a new link - only the most recently requested link is valid, for :login_link_minutes minutes and only once. Click the <strong>“Log in”</strong> button in the same browser where you opened the link.',
            ],
            'phone-login' => [
                'question' => 'How do I log in with my phone number?',
                'answer' => 'If available, click the <strong>“Log in or sign up with phone number”</strong> button and enter your mobile number in international (+36 30 123 4567) or national (06 30 123 4567) format. The code you receive by SMS is valid for :sms_code_minutes minutes and can be used once. You can only log in to an existing account this way if you have added the number to your account beforehand (<strong>“My account”</strong> → <strong>“Add phone number”</strong>); otherwise you can register a new account after entering the code.',
            ],
            'sms-not-received' => [
                'question' => 'The SMS code does not arrive. What should I do?',
                'answer' => '<ul><li>Check that you entered the number correctly and that you have signal.</li><li>After :sms_resend_seconds seconds, request a new code with the <strong>“Send a new code”</strong> button.</li><li>We send at most :sms_daily_limit SMS messages to one number within 24 hours - if you have reached this, try again tomorrow or log in another way.</li><li>If you get the message “We cannot send SMS to this country at the moment.”, your number’s country is not supported.</li></ul>',
            ],
            'sms-code-invalid' => [
                'question' => '“The code is incorrect or has expired.” What should I do?',
                'answer' => 'Always enter the most recent code you received, within :sms_code_minutes minutes. After a few wrong attempts the code stops working - then request a new one with the <strong>“Send a new code”</strong> button.',
            ],
            'social-login-failed' => [
                'question' => 'Logging in with Google or Facebook does not work. What should I do?',
                'answer' => 'If you get the message “Login failed, please try again.”: allow cookies and pop-ups, do not cancel the Google/Facebook permission screen, and check that you are logged in to the right Google or Facebook account. Try again, or log in with an email link. If you previously registered with a password using the same address but have not confirmed it yet, you need to confirm it first.',
            ],
            'password-for-social-account' => [
                'question' => 'I registered with Google (or Facebook, or a phone number), but I would also like to log in with a password. How?',
                'answer' => 'On the <strong>“My account”</strong> page, in the <strong>“Set a password”</strong> section: first we confirm it is you with a code sent by email, then you can set a password. You can also do this with the <strong>“Forgot Your Password?”</strong> link. After that you can also log in with your email address and password.',
            ],
            'remember-me' => [
                'question' => 'What does “Remember Me” mean?',
                'answer' => 'If ticked, you stay logged in on that device even after closing the browser, so you do not have to log in every time. Only turn it on on your own device, never on a shared or public computer.',
            ],
            'logout' => [
                'question' => 'How do I log out?',
                'answer' => 'Click your name in the top right corner, then <strong>“Logout”</strong> at the bottom of the menu. Always log out on shared devices.',
            ],
            'redirected-after-login' => [
                'question' => 'After logging in I am taken to another page instead of the home page. Why?',
                'answer' => 'You need to complete a few tasks first: confirm your email address, complete your profile, or accept a new version of the legal documents. If you see the “Your account is suspended” page, read the “Suspension and appeals” section; if you see the “This region is temporarily unavailable” page, read the “Travel and region changes” section.',
            ],
        ],
    ],

    'profile' => [
        'title' => 'Profile',
        'items' => [
            'change-nickname' => [
                'question' => 'How do I change my name?',
                'answer' => 'Click your name, then <strong>“My profile”</strong>, change the <strong>“Name”</strong> field and click <strong>“Save”</strong>. You can change it at any time.',
            ],
            'upload-photo' => [
                'question' => 'How do I upload a profile picture?',
                'answer' => 'In the <strong>“Profile picture”</strong> section of the <strong>“My profile”</strong> page, drag in an image or click to browse. Use the <strong>“Zoom”</strong> slider and drag the image to set the round crop, then click <strong>“Save”</strong>. Accepted formats: JPG, PNG, GIF, BMP, WEBP and AVIF, up to 8 MB and 2048 × 2048 pixels.',
            ],
            'photo-upload-failed' => [
                'question' => '“Could not upload the image.” What could be wrong?',
                'answer' => '<ul><li>The image is too large: it can be at most 8 MB and 2048 × 2048 pixels - resize it or take a screenshot of it.</li><li>The format is not supported (for example iPhone HEIC photos): save it as JPG.</li><li>You uploaded too many images in a short time: wait a few minutes.</li></ul>',
            ],
            'photo-rules' => [
                'question' => 'What kind of picture can I upload?',
                'answer' => 'Only an appropriate picture of yourself. Pictures showing nudity, violence or offensive content, and photos of other people, are not allowed. Users can report such profiles, and breaking the rules can lead to the account being suspended.',
            ],
            'change-birthdate' => [
                'question' => 'Can I change my date of birth?',
                'answer' => 'No, the date of birth cannot be changed after registration. If you made a mistake, write to us on the <strong>“Report an issue”</strong> page in the “Profile” category.',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Notifications',
        'items' => [
            'enable-push' => [
                'question' => 'How do I turn on push notifications?',
                'answer' => 'Click your name, open <strong>“Notifications”</strong> and turn on the <strong>“Push notifications”</strong> switch; your browser asks for permission - choose “Allow”. The setting applies per browser, so you need to turn it on separately on each device.',
            ],
            'push-denied' => [
                'question' => 'It says notifications for this site are blocked in my browser. What should I do?',
                'answer' => 'You denied the permission earlier. Click the padlock icon next to the address bar, allow notifications in the site settings, then reload the page. Also check your operating system’s notification settings (for example “Do not disturb” mode).',
            ],
            'push-unsupported' => [
                'question' => 'Why can I not turn on push notifications?',
                'answer' => 'Push notifications need a secure (https://) connection and a browser that supports them. On iPhone and iPad, browsers support web push notifications only to a limited extent, so it may not be possible to turn them on there. If the site says the feature is not configured, it is temporarily unavailable - try again later.',
            ],
            'push-not-arriving' => [
                'question' => 'I turned on push notifications but I do not receive any. What should I do?',
                'answer' => '<ul><li>Check that the browser permission has not been revoked (padlock icon).</li><li>Turn off your operating system’s “Do not disturb” or battery saver mode.</li><li>On a computer, the browser needs to be running.</li><li>Turn the <strong>“Push notifications”</strong> switch off and on again.</li></ul>',
            ],
            'disable-push' => [
                'question' => 'How do I turn off push notifications?',
                'answer' => 'With the <strong>“Push notifications”</strong> switch on the <strong>“Notifications”</strong> page: after that we no longer send push notifications to this device. The browser permission stays - if you also want to revoke it, use the padlock icon next to the address bar. If you block notifications in the browser, the switch follows this automatically.',
            ],
            'emails' => [
                'question' => 'What emails do you send?',
                'answer' => 'Only emails about your account: email confirmation, login link, password reset, email address change, confirmation codes, payment problems and payment confirmation, invoices, withdrawal confirmation, replies to your issue reports, the outcome of your reports, suspension and appeal decisions. These cannot be turned off. We may only send advertising emails if you have given separate marketing consent. You can withdraw your marketing consent at any time on the <strong>“My account”</strong> page.',
            ],
        ],
    ],

    'account' => [
        'title' => 'Account settings',
        'items' => [
            'where-settings' => [
                'question' => 'Where can I find my account settings?',
                'answer' => 'Click your name in the top right corner, then <strong>“My account”</strong>. Here you can manage your email address, sign-in methods, password, appearance and language, blocked users and marketing consent, download your data and delete your account.',
            ],
            'change-email' => [
                'question' => 'How do I change my email address?',
                'answer' => 'In the <strong>“Email address”</strong> section of the <strong>“My account”</strong> page, enter the new address twice (and, for accounts with a password, your current password too), then click <strong>“Change email address”</strong>. The link sent to the new address is valid for 60 minutes; the change only takes effect when you click the link, until then your old address remains. You can cancel a pending change with the <strong>“Cancel”</strong> button.',
            ],
            'email-change-link' => [
                'question' => 'The confirmation email did not arrive at my new address, or the link expired. What should I do?',
                'answer' => 'Check your spam folder and make sure you typed the address correctly. The link is valid for 60 minutes - if it has expired, enter the new address again. If another account has started using this address in the meantime, the change cannot be completed; then enter a different address.',
            ],
            'change-password' => [
                'question' => 'How do I change my password?',
                'answer' => 'In the <strong>“Password”</strong> section of the <strong>“My account”</strong> page, enter your current password, then the new one twice, and click <strong>“Change password”</strong>. The new password must be at least 8 characters long and contain lowercase and uppercase letters, a number and a special character.',
            ],
            'set-password' => [
                'question' => 'I log in without a password. How can I set one?',
                'answer' => 'In the <strong>“Set a password”</strong> section of the <strong>“My account”</strong> page, first click the button to confirm with an email code: we send a 6-digit code to your email address (valid for :confirm_code_minutes minutes). After entering the code, enter the new password twice and click <strong>“Set password”</strong>. After that you can also log in with your email address and password.',
            ],
            'reconfirm-identity' => [
                'question' => 'Why does it ask for my password again, or send me a code by email?',
                'answer' => 'Before sensitive actions (changing your email address, changing or setting a password, deleting your account) we check once more, for security reasons, that it is really you: with your password for accounts with a password, or with a code sent by email for accounts without one. After that we do not ask again for :reconfirm_minutes minutes. After too many wrong codes you cannot try again for :confirm_lockout_minutes minutes.',
            ],
            'sign-in-methods' => [
                'question' => 'Where can I see which ways I can log in?',
                'answer' => 'In the <strong>“Sign-in methods”</strong> section of the <strong>“My account”</strong> page: email address and password, Google account, Facebook account, and your (partly hidden) phone number, together with the date each was linked.',
            ],
            'link-social' => [
                'question' => 'How do I link my account with my Google or Facebook account?',
                'answer' => 'Log out, then log in with Google or Facebook on the login page. If the email address of your Google or Facebook account is the same as your account’s (and it is already confirmed), we link them automatically. With a different email address a new account would be created, so in that case do not complete the registration.',
            ],
            'unlink-social' => [
                'question' => 'Can I unlink my Google or Facebook account?',
                'answer' => 'Yes. In the <strong>“Sign-in methods”</strong> section of the <strong>“My account”</strong> page, click <strong>“Unlink”</strong> next to the Google or Facebook account and confirm. It can only be unlinked if another sign-in method remains (password, another social account, phone number or the email login link) - if not, set a password first. Note: if you later log in again with the same Google or Facebook account, your account will be linked to it again. If you also want to remove access on the Google or Facebook side, do it there, in the app permissions.',
            ],
            'add-phone' => [
                'question' => 'How do I add a phone number to my account?',
                'answer' => 'If phone login is available, click the <strong>“Add phone number”</strong> button in the <strong>“Sign-in methods”</strong> section of the <strong>“My account”</strong> page, enter the number, type in the code you received by SMS, then click <strong>“Verify and save”</strong>. We only use the number for logging in, store it encrypted, and other users cannot see it.',
            ],
            'phone-taken' => [
                'question' => '“This phone number already belongs to another account.” What should I do?',
                'answer' => 'A number can belong to only one account. If the other account is also yours, remove the number there and then add it to this one. If it is not yours, write to us on the <strong>“Report an issue”</strong> page.',
            ],
            'remove-phone' => [
                'question' => 'How do I delete or change my phone number?',
                'answer' => 'On the <strong>“My account”</strong> page, click the <strong>“Remove”</strong> button next to the phone number and confirm. This deletes the number from your account, and you can no longer log in by SMS. To use a new number, add it again with the <strong>“Add phone number”</strong> button.',
            ],
            'export-data' => [
                'question' => 'How can I download my data?',
                'answer' => 'With the <strong>“Download my data”</strong> button on the <strong>“My account”</strong> page you get a JSON file with the data stored for your account: profile, sign-in methods, accepted legal declarations, billing details, invoices, subscriptions and payment history. It can be requested at most 3 times per hour.',
            ],
            'delete-account' => [
                'question' => 'How do I delete my account?',
                'answer' => 'At the bottom of the <strong>“My account”</strong> page, in the <strong>“Danger zone”</strong> section, click <strong>“Delete account”</strong>, read the information, tick that you understand it, and confirm (we may ask for your password or an email code). Your personal data (name, email address, phone number, profile, picture) is deleted or anonymised, and you can no longer log in. Deletion cannot be undone.',
            ],
            'delete-what-remains' => [
                'question' => 'What is kept about me after my account is deleted?',
                'answer' => 'We have to keep invoices and payment transaction data because of accounting laws. If your account had purchases, to protect against abuse we keep an irreversible fingerprint (hash) of your email address and bank card for :abuse_retention_months months.',
            ],
            'delete-with-subscription' => [
                'question' => 'What happens to my subscription if I delete my account?',
                'answer' => 'Deleting your account ends your subscription immediately, and there is no refund for the remaining, already paid period. If :withdrawal_days days have not yet passed since your purchase and you want to use your right of withdrawal, do it <strong>before</strong> deleting, on the <strong>“My subscriptions”</strong> page - after deletion we can no longer identify you. If you just do not want to pay any more, cancelling the subscription is enough.',
            ],
            're-register' => [
                'question' => 'Can I register again with the same email address after deleting my account?',
                'answer' => 'Yes. However, if your deleted account had purchases, we do not give the new account another self-service refund for :abuse_retention_months months (your statutory right of withdrawal remains regardless - in that case write to customer support).',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Plans and subscription',
        'items' => [
            'plans' => [
                'question' => 'What plans are there, and what do they offer?',
                'answer' => '<ul><li><strong>Free:</strong> the basic features.</li><li><strong>Standard</strong>, <strong>Premium</strong> and <strong>Platinum:</strong> progressively higher limits and additional features.</li></ul>You can see the current monthly prices in your own currency on the plans page.',
            ],
            'how-to-subscribe' => [
                'question' => 'How do I subscribe?',
                'answer' => 'Click your name, then <strong>“My subscriptions”</strong>, and the <strong>“View plans”</strong> button. Select a plan with the <strong>“Choose plan”</strong> button; if you have not entered your billing details yet, we ask for them first, then you pay on Stripe’s secure payment page. After that we redirect you back; processing the payment usually takes a few seconds.',
            ],
            'renewal' => [
                'question' => 'How does the subscription renew?',
                'answer' => 'Monthly, automatically, with the same payment method, until you cancel it. We issue an invoice for every renewal, which you can also find on the <strong>“My invoices”</strong> page.',
            ],
            'upgrade' => [
                'question' => 'How do I switch to a bigger plan?',
                'answer' => 'On the plans page, choose the bigger plan with the <strong>“Choose plan”</strong> button. In this case we only charge the price difference between the two plans for the remaining period immediately - not the full new price - and the new allowance applies right away. Your renewal date does not change.',
            ],
            'downgrade' => [
                'question' => 'How do I switch to a smaller plan?',
                'answer' => 'You cannot switch directly to a smaller or the same plan. Cancel your current subscription - it remains until the end of the period - and then choose the smaller plan on the plans page.',
            ],
            'cancel' => [
                'question' => 'How do I cancel my subscription?',
                'answer' => 'On the <strong>“My subscriptions”</strong> page, click <strong>“Cancel subscription”</strong> and confirm. Your subscription stays active until the end of the paid period (“cancelled - active until date”), then it does not renew and we do not charge you again. You can also cancel it on Stripe’s page via the <strong>“Manage payment method”</strong> button.',
            ],
            'undo-cancel' => [
                'question' => 'I changed my mind after cancelling. Can I undo it?',
                'answer' => 'There is no separate undo button. A cancelled subscription lasts until the end of the paid period; if you switch to a bigger plan before then, the subscription becomes automatically renewing again. After the period ends, you can subscribe again to any plan on the plans page.',
            ],
            'subscription-ended' => [
                'question' => 'What happens when my subscription ends?',
                'answer' => 'You go back to the allowances of the Free plan.',
            ],
            'refund' => [
                'question' => 'Can I get a refund?',
                'answer' => 'For an active subscription that has not been cancelled, use the <strong>“Request a refund”</strong> button on the <strong>“My subscriptions”</strong> page: we refund the proportional amount for the remaining part of the current period, and your subscription ends immediately. If the period has already ended, there is nothing to refund. If an account with purchases has previously been associated with your email address or bank card, we cannot give a self-service refund - in that case write to customer support.',
            ],
            'withdrawal' => [
                'question' => 'Can I withdraw from the purchase under the 14-day right of withdrawal?',
                'answer' => 'If your billing address (or, if there is none, the country you gave at registration) is in the European Union, yes, within :withdrawal_days days of taking out the subscription: on the <strong>“My subscriptions”</strong> page, click <strong>“I withdraw from the contract”</strong> and confirm. Your subscription ends immediately, we refund the full amount paid without deductions to the payment method used (depending on your bank, it appears within a few days), and we send you a confirmation by email. Once submitted, the withdrawal cannot be undone.',
            ],
            'withdrawal-not-visible' => [
                'question' => 'I cannot see the “I withdraw from the contract” button. Why?',
                'answer' => 'The button only appears if you have an active subscription, fewer than :withdrawal_days days have passed since you took it out, your billing address is in the European Union, and you have not yet submitted a withdrawal for it. If you think you are entitled, write to us on the <strong>“Report an issue”</strong> page.',
            ],
            'withdrawal-manual' => [
                'question' => 'After withdrawing, it says the refund is being processed. When will I get it?',
                'answer' => 'In certain cases (for example if a purchase was previously associated with your email address or card) a member of our team processes the refund. By law, we refund it within 14 days at the latest to the payment method used. You can see the status on the <strong>“My subscriptions”</strong> page.',
            ],
        ],
    ],

    'billing' => [
        'title' => 'Payments and invoices',
        'items' => [
            'billing-details' => [
                'question' => 'Why do I need to enter billing details, and where can I do it?',
                'answer' => 'We issue an invoice for every payment, so you need to enter your billing details before your first payment. Click your name, then <strong>“Billing details”</strong>. Required: name / company name, country, postal code, city and address (and the state for the USA). The billing email is optional - if you leave it empty, we send the invoice to your account’s email address.',
            ],
            'currency' => [
                'question' => 'Which currency do I pay in?',
                'answer' => 'Based on the country of your billing address: in Hungary in forints (HUF), in other European Union countries in euros (EUR), in the USA in dollars (USD), in Australia in Australian dollars (AUD), and in other countries in forints. Until you have entered a billing address, we show prices based on your current location. If your card is in another currency, your bank does the conversion.',
            ],
            'payment-methods' => [
                'question' => 'How can I pay?',
                'answer' => 'Payment takes place on Stripe’s secure payment page, by bank card or with the other payment methods offered there in your country. Your card details are handled by Stripe - we neither see nor store them.',
            ],
            'change-card' => [
                'question' => 'How do I change my bank card?',
                'answer' => 'On the <strong>“My subscriptions”</strong> page, click <strong>“Manage payment method”</strong>: on Stripe’s secure page you can change your card and see your invoices on the Stripe side. This is available after your first payment.',
            ],
            'invoices' => [
                'question' => 'Where can I find my invoices?',
                'answer' => 'Click your name, then <strong>“My invoices”</strong>. Here you see your invoices and credit notes with their invoice number and status; you can open them with the <strong>“View”</strong> and <strong>“Download”</strong> (PDF) links. We also send the invoice by email to your billing email address (or, if there is none, to your account’s email address).',
            ],
            'wrong-invoice-data' => [
                'question' => 'My invoice has incorrect details. What should I do?',
                'answer' => 'Correct your details on the <strong>“Billing details”</strong> page - this applies to future invoices. To correct an invoice that has already been issued, write to us on the <strong>“Report an issue”</strong> page, giving the invoice number.',
            ],
            'company-invoice' => [
                'question' => 'Can I get an invoice for my company?',
                'answer' => 'You can enter the company’s name in the <strong>“Name / company name”</strong> field and the company’s address as the address. There is currently no separate field for a tax number - if you need an invoice with a tax number, write to us on the <strong>“Report an issue”</strong> page before paying.',
            ],
            'payment-history' => [
                'question' => 'Where can I see my payments?',
                'answer' => 'Click your name, then <strong>“Payment history”</strong>. Here you see every payment event (subscription started, renewed, plan change, refund, etc.) with date, amount and status; clicking an item shows the transaction details too.',
            ],
            'payment-processing' => [
                'question' => '“Your payment is being processed.” How long does it take?',
                'answer' => 'Usually a few seconds; the page updates by itself. If it does not change for a long time, check the <strong>“Payment history”</strong> page or reload the page. Do not start a new payment until the status of the previous one is clear.',
            ],
            'payment-cancelled' => [
                'question' => 'I cancelled the payment. Was I charged?',
                'answer' => 'No. If you cancel the payment on Stripe’s payment page, you see the message “You cancelled the payment.” and we do not charge anything. You can start again at any time on the plans page.',
            ],
            'payment-failed' => [
                'question' => 'The payment or the renewal failed. What should I do?',
                'answer' => 'If your card declines the charge at renewal, we send you an email with the subject “Your payment failed”. Check your card’s balance and limit and whether online payments are enabled on it, then update your payment method with the <strong>“Manage payment method”</strong> button on the <strong>“My subscriptions”</strong> page so that your subscription is not interrupted.',
            ],
            'payment-3ds' => [
                'question' => 'My bank asks me to confirm the payment (3D Secure). What should I do?',
                'answer' => 'In this case we send you an email with the subject “Action required for your payment”: click the <strong>“Confirm payment”</strong> button in it and approve the payment in your bank’s app or with an SMS code. Without confirmation, the payment does not go through.',
            ],
            'unknown-charge' => [
                'question' => 'I was charged twice, or I do not recognise a charge. What should I do?',
                'answer' => 'Check the <strong>“Payment history”</strong> and <strong>“My invoices”</strong> pages - for example, when you switch to a bigger plan, a separate prorated difference charge appears. Amounts only held (pending) by the bank are released by themselves within a few days. If you still see a problem after that, write to us on the <strong>“Report an issue”</strong> page before disputing the charge with your bank - this way we can sort it out faster.',
            ],
            'refund-arrival' => [
                'question' => 'When will the refund arrive?',
                'answer' => 'We start the refund to the payment method used; depending on the bank, it usually appears on your account within a few working days. We issue a credit note for the refund, which you can find on the <strong>“My invoices”</strong> page.',
            ],
        ],
    ],

    'suspension' => [
        'title' => 'Suspension and appeals',
        'items' => [
            'why-suspended' => [
                'question' => 'Why was my account suspended?',
                'answer' => 'Because of the investigation of a report, or a breach of the terms of use. You can see the reason on the “Your account is suspended” page shown after logging in, and in the email we sent about the suspension.',
            ],
            'what-can-i-do' => [
                'question' => 'What can I do while suspended?',
                'answer' => 'You can only reach the appeal page: here you can submit an appeal, log out and, if you are entitled, withdraw from your subscription.',
            ],
            'how-to-appeal' => [
                'question' => 'How do I appeal?',
                'answer' => 'Log in: on the “Your account is suspended” page, explain in the <strong>“Appeal message”</strong> field why you think a mistake was made (at most 2000 characters), then click <strong>“Submit appeal”</strong>. You can have only one appeal under review at a time. We send you the decision by email; if we accept it, your account becomes fully usable again.',
            ],
            'appeal-denied' => [
                'question' => 'My appeal was rejected. What can I do?',
                'answer' => 'You can see the reasons for the rejection in the email and on the appeal page (“Message about your previous appeal”). If you can provide new information, you can submit a new appeal in the same place.',
            ],
            'billing-during-suspension' => [
                'question' => 'What happens to my subscription during the suspension?',
                'answer' => 'While the suspension lasts, billing for your subscription is paused, and we do not charge you. If your appeal is rejected, or the suspension lasts longer than :suspension_cancel_days days without an appeal under review, we cancel your subscription; in that case we do not refund the fee for the period already paid. Within :withdrawal_days days of your purchase, your statutory right of withdrawal remains even during the suspension (“Start withdrawal”).',
            ],
        ],
    ],

    'legal' => [
        'title' => 'Legal documents and privacy',
        'items' => [
            'where-documents' => [
                'question' => 'Where can I read the Terms and Conditions and the Privacy Policy?',
                'answer' => 'Via the <strong>“Legal documents”</strong> link at the bottom of the page, in the current version that applies to you (based on your country or region). You can find the provider’s details via the <strong>“Impressum”</strong> link.',
            ],
            'accept-again' => [
                'question' => 'Why am I asked to accept the declarations again?',
                'answer' => 'When a new version of the Privacy Policy or the Terms and Conditions is published, you need to accept it to continue using the site. Read them, then click <strong>“Accept declaration(s)”</strong>. The marketing consent remains voluntary.',
            ],
            'acceptance-history' => [
                'question' => 'Where can I see what I accepted and when?',
                'answer' => 'When logged in, on the <strong>“Legal documents”</strong> page at the bottom of the site, on the <strong>“My accepted declarations”</strong> card, or in the <strong>“Legal declarations”</strong> section of the <strong>“My account”</strong> page. The log shows the date, document, version, country, language and IP address - a withdrawn marketing consent is listed here too. The same information is also included in the <strong>“Download my data”</strong> file.',
            ],
            'withdraw-marketing' => [
                'question' => 'How can I withdraw my marketing consent?',
                'answer' => 'Click your name, open the <strong>“My account”</strong> page, and on the <strong>“Marketing consent”</strong> card click <strong>“Withdraw consent”</strong>. The withdrawal takes effect immediately, is added to the log of your accepted declarations, and does not affect your account or your use of the service. You can give your consent again in the same place with the <strong>“I consent”</strong> button. The card is only shown if a marketing declaration is published for your country.',
            ],
            'data-sharing' => [
                'question' => 'Do you share my data?',
                'answer' => 'We do not sell your data. To run the service we use contracted data processors (for example Stripe for card payments, an invoicing provider for invoices, and Amazon Web Services for delivering SMS messages). From Google and Facebook we only receive your ID and your email address, and we never post on your behalf. Details are in the Privacy Policy.',
            ],
            'gdpr-rights' => [
                'question' => 'How can I exercise my data protection rights?',
                'answer' => '<ul><li><strong>Access, data portability:</strong> “Download my data” on the My account page.</li><li><strong>Rectification:</strong> on the Profile and My account pages; anything you cannot change there, via the issue reporting page.</li><li><strong>Erasure:</strong> “Delete account” on the My account page.</li><li><strong>Objection, restriction, other requests:</strong> write to us on the issue reporting page.</li></ul>The details are in the Privacy Policy.',
            ],
        ],
    ],

    'support' => [
        'title' => 'Issue reporting and customer support',
        'items' => [
            'how-to-report-issue' => [
                'question' => 'How can I report a bug or problem?',
                'answer' => 'Click the <strong>“Report an issue”</strong> link at the bottom of the page and choose which part of the site your problem is about. We first show the related frequently asked questions; if they did not help, when logged in you can ask the AI assistant (if available), or fill in the form: subject (optional) and a detailed description of the problem (at most 4000 characters), then <strong>“Submit report”</strong>.',
            ],
            'report-as-guest' => [
                'question' => 'Can I write to you without logging in?',
                'answer' => 'Yes, but you can only report problems related to registration, account activation and logging in (or “Other”), and you need to give your email address so that we can reply. For all other topics, please log in.',
            ],
            'ai-assistant' => [
                'question' => 'What can the AI assistant do?',
                'answer' => 'It gives short, practical help on the chosen topic and replies in the language you write in. It cannot make changes to your account and cannot give refunds - in such cases write to us. After a few (:ai_questions_before_email) questions the <strong>“I’d rather write an email”</strong> button appears; the conversation is then attached to your report, so you do not have to write everything again.',
            ],
            'my-tickets' => [
                'question' => 'Where can I see my reports and the replies?',
                'answer' => 'Click your name, then <strong>“My remarks/complaints”</strong>. Here you see the status of your reports (“New”, “Answered”, “Closed”), and by opening one, our reply too. We also send you an email about the reply.',
            ],
            'response-time' => [
                'question' => 'How long does it take to get a reply?',
                'answer' => 'We try to reply to every report as soon as possible. As soon as we have replied, you get an email, and the reply also appears on the “My remarks/complaints” page.',
            ],
            'report-limit' => [
                'question' => 'Why can I not send another report?',
                'answer' => 'To protect against abuse, at most 5 reports can be sent per hour. Wait a little, or describe all your problems in a single report.',
            ],
            'report-language' => [
                'question' => 'Which language can I write in?',
                'answer' => 'You can write in any of the supported languages (Hungarian, English, German, French, Spanish), and we send the email about the reply in your language too.',
            ],
            'error-page' => [
                'question' => 'I got a page saying “An Internal Server Error Occurred”. What should I do?',
                'answer' => 'We are notified about the error automatically. Try again later. If you would like us to let you know when it is fixed, click the <strong>“Notify me when this error is fixed”</strong> button on the error page. You can follow your subscriptions and the status of the errors (“Fix in progress”, “Error fixed”) on the <strong>“My Error Notifications”</strong> page, which you find by clicking your name.',
            ],
            'complaint' => [
                'question' => 'How can I make a complaint?',
                'answer' => 'Describe your complaint in detail on the <strong>“Report an issue”</strong> page (in the most suitable category), and we will reply. You can follow your submitted complaints on the <strong>“My remarks/complaints”</strong> page. You can find the provider’s contact details on the <strong>“Impressum”</strong> page.',
            ],
        ],
    ],
];
