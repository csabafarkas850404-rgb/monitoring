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
                'answer' => 'This is a dating app: on the <strong>Discover</strong> page we show you people who are near you (within :radius_km km). When two people like each other, a <strong>match</strong> is created, and from then on they can message each other. If you have met someone in person, you can also connect with them instantly using a QR code.',
            ],
            'is-it-free' => [
                'question' => 'Is it free to use?',
                'answer' => 'Yes, registration and the basic features are free. With the free (Free) plan you can give :limit_free likes per month. If you need more, you can choose a paid plan (Standard, Premium or Platinum) - these give you a larger or unlimited monthly allowance, and Platinum also lets you choose your location manually. You can see the prices in your own currency by clicking your name, opening <strong>“My subscriptions”</strong> and using the <strong>“View plans”</strong> button.',
            ],
            'minimum-age' => [
                'question' => 'How old do I have to be to use the site?',
                'answer' => 'Only adults can register. The age limit is :min_age years by default, but it is higher in some countries or states (for example 19 or 21) - we check it at registration based on the rules of the country you select. If you come across a user who seems to be a minor, report them with the “Underage user” reason: such a report restricts the account immediately until we have reviewed it.',
            ],
            'devices' => [
                'question' => 'Which devices and browsers does it work on?',
                'answer' => 'The site works in a web browser on computers, tablets and phones. We recommend an up-to-date version of a modern browser (Chrome, Firefox, Safari, Edge) with JavaScript and cookies enabled. Location sharing and push notifications also need your browser’s permission - it asks for this the first time you turn them on.',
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
            'required-data' => [
                'question' => 'What information do I need to provide?',
                'answer' => 'To register: name, date of birth, email address, password (when registering by email) and country. After that, when completing your profile, your gender is required, while the “Who are you looking for?” setting and the profile picture are optional. Other users only see your name and your profile picture.',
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
            'after-registration' => [
                'question' => 'What do I need to do after registering?',
                'answer' => '<ol><li>Confirm your email address with the link in the email we sent (valid for :verify_link_minutes minutes).</li><li>Complete your profile - entering your gender is required; without it the other pages are not available.</li><li>Turn on location sharing so that you can see people near you on the <strong>Discover</strong> page, and they can see you.</li></ol>',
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
            'complete-profile-first' => [
                'question' => 'Why does it keep sending me to the Profile page?',
                'answer' => 'Before you can use the site, you need to complete your profile: at least enter your gender and save it with the <strong>“Save”</strong> button. Until you do, every other page sends you back here.',
            ],
            'what-others-see' => [
                'question' => 'What can other people see about me?',
                'answer' => 'In Discover, among Matches and in Messages: your name and your profile picture (or your illustrated avatar). Your matches can also see whether you are online right now. Nobody can see your email address, phone number, date of birth, gender or exact location.',
            ],
            'change-nickname' => [
                'question' => 'How do I change my name?',
                'answer' => 'Click your name, then <strong>“My profile”</strong>, change the <strong>“Name”</strong> field and click <strong>“Save”</strong>. You can change it at any time; your matches will see the new name.',
            ],
            'upload-photo' => [
                'question' => 'How do I upload a profile picture?',
                'answer' => 'In the <strong>“Profile picture”</strong> section of the <strong>“My profile”</strong> page, drag in an image or click to browse. Use the <strong>“Zoom”</strong> slider and drag the image to set the round crop, then click <strong>“Save”</strong>. Accepted formats: JPG, PNG, GIF, BMP, WEBP and AVIF, up to 8 MB and 2048 × 2048 pixels.',
            ],
            'photo-upload-failed' => [
                'question' => '“Could not upload the image.” What could be wrong?',
                'answer' => '<ul><li>The image is too large: it can be at most 8 MB and 2048 × 2048 pixels - resize it or take a screenshot of it.</li><li>The format is not supported (for example iPhone HEIC photos): save it as JPG.</li><li>You uploaded too many images in a short time: wait a few minutes.</li></ul>',
            ],
            'illustrated-avatar' => [
                'question' => 'Can I choose an illustrated avatar instead of a photo?',
                'answer' => 'Yes. On the <strong>“My profile”</strong> page, in the <strong>“...or choose an illustrated avatar”</strong> section, you can choose from the “Classic” and “Cheeky” groups on the “Men” and “Women” tabs - one click sets it.',
            ],
            'remove-photo' => [
                'question' => 'Can I delete my profile picture?',
                'answer' => 'Yes. On the <strong>“My profile”</strong> page, click <strong>“Remove profile picture”</strong> below your picture and confirm. We also delete the uploaded image from storage, and the first letter of your name is shown instead. If you only want to change it, upload a new picture or choose an illustrated avatar - the old picture is deleted in that case too.',
            ],
            'photo-rules' => [
                'question' => 'What kind of picture can I upload?',
                'answer' => 'Only an appropriate picture of yourself. Pictures showing nudity, violence or offensive content, and photos of other people, are not allowed. Users can report such profiles, and breaking the rules can lead to the account being suspended.',
            ],
            'change-gender' => [
                'question' => 'Can I change my gender in my profile?',
                'answer' => 'The gender can be set only once, when you first complete your profile; after that it cannot be changed on the site. If you set it by mistake, write to us on the <strong>“Report an issue”</strong> page in the “Profile” category.',
            ],
            'looking-for' => [
                'question' => 'What is the “Who are you looking for?” setting for?',
                'answer' => 'Here you choose whom you want to see: “Men”, “Women” or “Anyone”. The filtering is mutual: we only show people whose gender matches your setting and whose setting also accepts your gender. With “Not set” we do not filter on your side. You can change it at any time; Discover uses the new setting the next time it loads.',
            ],
            'change-birthdate' => [
                'question' => 'Can I change my date of birth?',
                'answer' => 'No, the date of birth cannot be changed after registration. If you made a mistake, write to us on the <strong>“Report an issue”</strong> page in the “Profile” category.',
            ],
            'profile-not-saved' => [
                'question' => 'My profile is not saved. What is wrong?',
                'answer' => 'Check the error messages below the fields: the name is required, and so is the gender the first time. If the page was open for a long time, your session may have expired - reload the page and save again.',
            ],
        ],
    ],

    'location' => [
        'title' => 'Location sharing',
        'items' => [
            'why-share' => [
                'question' => 'Why do I need to share my location?',
                'answer' => '<strong>Discover</strong> shows people within :radius_km km of your stored location. Without a stored location Discover stays empty (“Share your location to see people nearby.”), and you do not appear in other people’s Discover either. Your existing matches and messages do not need location sharing.',
            ],
            'how-to-enable' => [
                'question' => 'How do I turn on location sharing?',
                'answer' => 'Click your name, open <strong>“Notifications and location sharing”</strong> and turn on the <strong>“Share location”</strong> switch - or click the <strong>“Share location”</strong> button on the Discover page. Your browser then asks for permission: choose “Allow”.',
            ],
            'who-sees-location' => [
                'question' => 'Who can see my exact location?',
                'answer' => 'Nobody. We only use your location on our server to work out who is within your area. Other people see neither your location nor their distance from you.',
            ],
            'update-frequency' => [
                'question' => 'How often is my location updated?',
                'answer' => 'While the site is open in your browser and sharing is turned on, we check it about every :location_interval_minutes minutes and only save it if you have moved at least 1 km (if you stay in one place, we refresh its timestamp once a day). When the site is closed, we do not track your location.',
            ],
            'per-device' => [
                'question' => 'Do I need to turn it on separately on each device?',
                'answer' => 'Yes, the location sharing setting is stored per browser, so you need to turn it on and allow it separately on each device (and browser).',
            ],
            'browser-blocked' => [
                'question' => 'It says location access is blocked in my browser. What should I do?',
                'answer' => 'You denied the permission earlier. Click the padlock (or settings) icon next to the address bar, allow location access in the site settings, then reload the page. On a phone, also check that the device’s location services are on and that the browser may use them.',
            ],
            'browser-unsupported' => [
                'question' => '“Your browser does not support location sharing.” What should I do?',
                'answer' => 'Use an up-to-date modern browser (Chrome, Firefox, Safari, Edge). Location only works over a secure (https://) connection.',
            ],
            'turn-off' => [
                'question' => 'What happens if I turn off location sharing?',
                'answer' => 'We delete your stored location immediately (including a manually set Platinum location): you disappear from other people’s Discover, and your own Discover becomes empty. Your existing matches and conversations remain. The browser’s location permission stays - if you also want to revoke it, use the padlock icon next to the address bar.',
            ],
            'not-visible-after-break' => [
                'question' => 'I have not used the site for a long time. Why can others not see me?',
                'answer' => 'Anyone whose location was last updated more than :location_max_age_days days ago is left out of Discover. Open the site with location sharing turned on - with the next update you will appear again.',
            ],
            'inaccurate-location' => [
                'question' => 'My location is inaccurate. Why?',
                'answer' => 'Your browser determines your location (from GPS, Wi-Fi or the network). On a computer it can be off by several kilometres. Using a VPN can distort it. On a phone, turn on precise location and allow it for the browser.',
            ],
            'manual-location' => [
                'question' => 'Can I set my location manually (for example before a trip)?',
                'answer' => 'Yes, with the Platinum plan: in the <strong>“Change location”</strong> section of the <strong>“Notifications and location sharing”</strong> page, choose a country, search for the city, select it and click <strong>“Set location”</strong>. From then on Discover and matching use the :radius_km km area around the chosen city, and others see you there too. You can switch back at any time with the <strong>“Back to my real location”</strong> button. With other plans you see the <strong>“View plans”</strong> button instead.',
            ],
            'manual-location-after-platinum' => [
                'question' => 'What happens to my manually set location when my Platinum plan ends?',
                'answer' => 'With the next location update your real location automatically takes effect again. The <strong>“Back to my real location”</strong> button is always available, regardless of your plan.',
            ],
            'city-not-listed' => [
                'question' => 'I cannot find my city in the manual location list.',
                'answer' => 'The list only contains larger cities. Choose the larger city nearest to you - Discover searches within :radius_km km anyway.',
            ],
        ],
    ],

    'discover' => [
        'title' => 'Discover',
        'items' => [
            'how-it-works' => [
                'question' => 'How does Discover work?',
                'answer' => 'On the <strong>Discover</strong> page you see cards of people near you (name and profile picture). If you click a card (heart), you like that person and the card disappears. If they have already liked you, a match is created immediately (“New match!”); if not, you see the “Liked!” message, and the match is created when they like you too.',
            ],
            'who-appears' => [
                'question' => 'Who is shown in Discover?',
                'answer' => 'People who:<ul><li>are within :radius_km km of your stored location and whose location was updated in the last :location_max_age_days days,</li><li>have completed their profile,</li><li>mutually fit each other’s “Who are you looking for?” setting,</li><li>are not suspended.</li></ul>People you have already matched with or liked, and people where either of you has blocked the other, are not shown. The order is random, and we load at most :discover_max_candidates profiles at a time.',
            ],
            'empty-list' => [
                'question' => '“No more profiles to discover.” Why is the list empty?',
                'answer' => 'You have probably already liked everyone in your area who meets the conditions, or there are just few users near you right now. Check your “Who are you looking for?” setting and come back later (new users join all the time); with the Platinum plan you can also search from another city.',
            ],
            'location-required' => [
                'question' => '“Share your location to see people nearby.” What should I do?',
                'answer' => 'You have no stored location. Click the <strong>“Share location”</strong> button below it and allow location access in your browser. If you get an error message, read the “Location sharing” section.',
            ],
            'undo-like' => [
                'question' => 'Can I take back a like?',
                'answer' => 'No, a like cannot be withdrawn. If the other person does not return it, the like expires after :like_ttl_days days, and after that you may see each other again. If a match has already been created, you can unmatch or block the person on the Matches page.',
            ],
            'skip-profile' => [
                'question' => 'How do I skip someone I am not interested in?',
                'answer' => 'Simply do not click them. There is no separate “dislike” button, and the other person never finds out. When you reload the page, you get candidates in random order.',
            ],
            'who-liked-me' => [
                'question' => 'Can I find out who liked me?',
                'answer' => 'No. Likes are private - you only find out when the like is mutual, that is, when a match is created.',
            ],
            'like-notification' => [
                'question' => 'Is the other person notified when I like them?',
                'answer' => 'No, they get no notification about the like. We only notify when a match is created: the person who liked first receives a notification (at the bell icon, and as a push notification if they turned it on), and the person who created the match sees the “New match!” message immediately.',
            ],
            'monthly-limit' => [
                'question' => '“You have reached your monthly match limit.” What does it mean?',
                'answer' => 'The monthly allowance counts the likes you give: every new like uses one unit, even if it does not lead to a match (accepting a QR invitation also uses one unit). The allowance per plan: Free :limit_free, Standard :limit_standard, Premium :limit_premium, Platinum unlimited. The counter resets at the beginning of every calendar month; when you upgrade to a bigger plan, the new allowance applies immediately.',
            ],
            'cannot-match' => [
                'question' => '“A match cannot be created with this user.” Why?',
                'answer' => 'In the meantime the person may have left your area, their settings may have changed, one of you may have blocked the other, or their account is restricted. For privacy reasons we do not reveal the exact reason. Reload the page for an up-to-date list.',
            ],
            'same-person-again' => [
                'question' => 'Why do I see someone again whom I have already liked or matched with?',
                'answer' => 'There are two possible reasons: your unreturned like expired after :like_ttl_days days, or one of you unmatched the other - in that case you can appear in each other’s Discover again.',
            ],
            'filters' => [
                'question' => 'Can I filter by age or distance?',
                'answer' => 'Not at the moment. The area is :radius_km km for everyone, and you can set the filtering by gender with the “Who are you looking for?” setting on the Profile page.',
            ],
            'new-candidates' => [
                'question' => 'How do I get new candidates?',
                'answer' => 'Reload the Discover page: each time it loads, you get a fresh, random list of users in your area whom you have not liked yet.',
            ],
        ],
    ],

    'matches' => [
        'title' => 'Matches',
        'items' => [
            'what-is-match' => [
                'question' => 'What is a match?',
                'answer' => 'A match is created when two users like each other in Discover, or when someone accepts the other person’s QR invitation. After that you can send each other messages.',
            ],
            'where-are-matches' => [
                'question' => 'Where can I see my matches?',
                'answer' => 'Under the <strong>“Matches”</strong> menu item: new ones are marked with a “New” label. On the <strong>“Messages”</strong> page, the top bar shows the matches you have not chatted with yet, and the list on the left shows your ongoing conversations.',
            ],
            'new-match-notification' => [
                'question' => 'How do I know I have a new match?',
                'answer' => 'If you liked first, you get a notification at the bell icon (and a push notification if you turned it on). If your like created the match, the “New match!” message appears immediately. On the Matches page, new matches are marked with a “New” label.',
            ],
            'unmatch' => [
                'question' => 'How do I end a match?',
                'answer' => 'On the <strong>“Matches”</strong> page, open the card’s menu, choose <strong>“Unmatch”</strong> and confirm. The match and your entire conversation are deleted for both of you, and you can no longer message each other. Later you may meet again in Discover; if you do not want that either, choose <strong>“Block”</strong>.',
            ],
            'unmatch-vs-block' => [
                'question' => 'What is the difference between unmatching and blocking?',
                'answer' => '<ul><li><strong>Unmatch:</strong> the match ends and the conversation is deleted, but you can like each other again later.</li><li><strong>Block:</strong> the same, and in addition you no longer appear in each other’s Discover and cannot match or message each other - in both directions.</li></ul>In neither case do we send the other person a separate notification.',
            ],
            'match-disappeared' => [
                'question' => 'One of my matches has disappeared. What happened?',
                'answer' => 'The other person unmatched or blocked you, deleted their account, or their account has been suspended. For privacy reasons we do not reveal which one happened. The conversation cannot be restored in this case.',
            ],
            'match-limit' => [
                'question' => 'Is there a limit on the number of matches?',
                'answer' => 'There is no limit on the number of matches; the monthly allowance applies to the likes you give (and to accepting QR invitations). The Matches and Messages pages list your :max_listed_matches most recent matches by latest activity.',
            ],
            'rematch' => [
                'question' => 'Can we match again after unmatching?',
                'answer' => 'Yes, if you both like each other again in Discover (and are within each other’s area). The previous conversation does not come back. After blocking, this is not possible.',
            ],
        ],
    ],

    'chat' => [
        'title' => 'Messages',
        'items' => [
            'who-can-message' => [
                'question' => 'Who can I send messages to?',
                'answer' => 'Only your matches. If there is no match between you (or one of you has blocked the other), you cannot send each other messages.',
            ],
            'start-conversation' => [
                'question' => 'How do I start a conversation?',
                'answer' => 'Open the <strong>“Messages”</strong> page and, in the top bar, click the match you have not chatted with yet. Type your message (“Write a message...”) and click <strong>“Send”</strong> or press Enter.',
            ],
            'messages-disappeared' => [
                'question' => 'Why have my messages disappeared?',
                'answer' => 'To protect your privacy, messages are deleted automatically :chat_ttl_minutes minutes after they are sent - the conversation list then shows “Messages have expired”. A conversation is also deleted if one of you unmatches or blocks the other. Deleted messages cannot be restored.',
            ],
            'save-messages' => [
                'question' => 'Can I save a conversation?',
                'answer' => 'There is no separate save function. <strong>“Download my data”</strong> (on the My account page) includes the messages that still exist at the time of the download, but messages are deleted after :chat_ttl_minutes minutes anyway.',
            ],
            'message-length' => [
                'question' => 'How long can a message be, and can I send pictures?',
                'answer' => 'A message can be at most 2000 characters long. You can insert emojis with the emoji button. Pictures, files and voice messages cannot be sent at the moment.',
            ],
            'cannot-send' => [
                'question' => '“Failed to send the message.” What should I do?',
                'answer' => 'Check your internet connection and reload the page. If the error says you are not matched or that one of you has blocked the other, the match has ended in the meantime - then no more messages can be sent.',
            ],
            'read-receipts' => [
                'question' => 'Can the other person see that I have read their message?',
                'answer' => 'No, we do not show read receipts. Only you see the number of your unread messages on your side; when you open a conversation, its messages are marked as read.',
            ],
            'unread-badge' => [
                'question' => 'What does the number next to the Messages menu item mean?',
                'answer' => 'The number of your unread messages. When you open the conversation in question, the number goes down.',
            ],
            'online-status' => [
                'question' => 'What do “Online” and “Offline” mean?',
                'answer' => '“Online” means your match has the site open in a browser right now (on any page); a few minutes after they close it, it changes to “Offline”. Only your matches can see your status, and it cannot be hidden. If neither label is shown for a match, their status is unknown - for example because they use the app in another geographic region (e.g. outside Europe), or because the real-time service is temporarily unavailable.',
            ],
            'realtime-unavailable' => [
                'question' => '“The real-time service is currently unavailable.” What does it mean?',
                'answer' => 'Instant message delivery is temporarily unavailable. Messages can still be sent and do arrive, but the list refreshes about every 20 seconds instead of instantly, and online status is not shown. It usually recovers by itself - reload the page later.',
            ],
            'new-message-notification' => [
                'question' => 'Do I get notified about new messages when I am not on the site?',
                'answer' => 'Yes, if you have turned on push notifications (on the <strong>“Notifications and location sharing”</strong> page, or with the <strong>“Enable notifications”</strong> button on the Messages page). For one conversation we send at most one notification every :push_coalesce_seconds seconds so as not to flood you. New messages are not shown at the bell icon but as the number next to the Messages menu item.',
            ],
            'older-messages' => [
                'question' => 'How can I see earlier messages in a conversation?',
                'answer' => 'Scroll up in the conversation - earlier messages load automatically. Only messages that have not expired yet (newer than :chat_ttl_minutes minutes) are available.',
            ],
            'report-from-chat' => [
                'question' => 'How can I report or block someone from a conversation?',
                'answer' => 'Open the conversation menu in the header of the conversation and choose <strong>“Report”</strong> or <strong>“Block”</strong>. Details are in the “Safety: blocking and reporting” section.',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Notifications',
        'items' => [
            'bell' => [
                'question' => 'What does the bell icon show?',
                'answer' => 'Your unread notifications: new matches and messages from our team. Clicking a notification opens the related page, and the <strong>“Mark all as read”</strong> button marks them all as read at once. New chat messages are not shown here but as the number next to the Messages menu item.',
            ],
            'read-notifications' => [
                'question' => 'Where can I find notifications I have already read?',
                'answer' => 'We do not keep read notifications: as soon as you open a notification (or click <strong>“Mark all as read”</strong>), it is deleted. Unread notifications are deleted automatically after :notification_ttl_days days. You can always find your new matches on the <strong>“Matches”</strong> page.',
            ],
            'enable-push' => [
                'question' => 'How do I turn on push notifications?',
                'answer' => 'Click your name, open <strong>“Notifications and location sharing”</strong> and turn on the <strong>“Push notifications”</strong> switch; your browser asks for permission - choose “Allow”. The <strong>“Enable notifications”</strong> button on the Messages page does the same. The setting applies per browser, so you need to turn it on separately on each device.',
            ],
            'push-content' => [
                'question' => 'What do I get push notifications about?',
                'answer' => 'About new messages (at most one every :push_coalesce_seconds seconds per conversation), new matches and messages from our team - when the site is not open. If it is open, you see the news on the site right away, and we do not send a push notification.',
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
                'answer' => 'With the <strong>“Push notifications”</strong> switch on the <strong>“Notifications and location sharing”</strong> page: after that we no longer send push notifications to this device. The browser permission stays - if you also want to revoke it, use the padlock icon next to the address bar. If you block notifications in the browser, the switch follows this automatically.',
            ],
            'emails' => [
                'question' => 'What emails do you send?',
                'answer' => 'Only emails about your account: email confirmation, login link, password reset, email address change, confirmation codes, payment problems and payment confirmation, invoices, withdrawal confirmation, replies to your issue reports, the outcome of your reports, suspension and appeal decisions. These cannot be turned off. We may only send advertising emails if you have given separate marketing consent. You can withdraw your marketing consent at any time on the <strong>“My account”</strong> page.',
            ],
        ],
    ],

    'qr' => [
        'title' => 'QR code invitations',
        'items' => [
            'what-is-qr' => [
                'question' => 'What is a QR code invitation for?',
                'answer' => 'If you meet someone in person, you can show them your QR code: if they scan and accept it, you become a match immediately - Discover, distance and the “Who are you looking for?” setting do not matter.',
            ],
            'generate-qr' => [
                'question' => 'How do I create a QR code?',
                'answer' => 'Click your name, then <strong>“Invite with QR code”</strong>. Here you see how many codes you can still create today and this month; click <strong>“Yes, give me the QR code”</strong> and the code appears. The other person scans it with their phone camera.',
            ],
            'accept-qr' => [
                'question' => 'How do I accept a QR invitation?',
                'answer' => 'Scan the code with your phone camera and open the link. If you are not logged in, log in or register first - afterwards we take you back to the invitation. Click <strong>“Accept”</strong>: the match is created and you are taken to the Matches page.',
            ],
            'qr-validity' => [
                'question' => 'How long is a QR code valid?',
                'answer' => 'For 60 minutes, and it can be accepted only once. You can create a new one with the <strong>“Generate a new QR code”</strong> button - this also uses one from your allowance.',
            ],
            'qr-limits' => [
                'question' => 'How many QR codes can I create?',
                'answer' => 'Per plan:<ul><li>Free: :qr_daily_free per day, :qr_monthly_free per month,</li><li>Standard: :qr_daily_standard per day, :qr_monthly_standard per month,</li><li>Premium: :qr_daily_premium per day, :qr_monthly_premium per month,</li><li>Platinum: :qr_daily_platinum per day, unlimited per month.</li></ul>Every code you create (including regenerated ones) counts. The daily allowance resets at midnight, the monthly one on the first day of the month.',
            ],
            'qr-invalid' => [
                'question' => '“The QR code is invalid, or has already expired/been used.” What should I do?',
                'answer' => 'The code has expired (after 60 minutes), someone has already accepted it, or the inviter generated a new one instead. Ask them to create a new code.',
            ],
            'own-qr' => [
                'question' => '“This is your own QR code.” What does it mean?',
                'answer' => 'You scanned your own invitation - you need to show it to the person you want to connect with. You cannot accept your own invitation.',
            ],
            'qr-counts-to-limit' => [
                'question' => 'Does accepting a QR invitation count towards my monthly allowance?',
                'answer' => 'Yes, it uses one unit from the accepting person’s monthly allowance (the same one your likes use). If your allowance has run out, you cannot accept the invitation until it resets in the new month or you upgrade to a bigger plan.',
            ],
            'already-connected' => [
                'question' => '“You already connected with this user before.” What does it mean?',
                'answer' => 'You already have a match, so there is nothing to accept - find them on the Matches or Messages page.',
            ],
            'cannot-connect' => [
                'question' => '“A connection cannot be created with this user.” Why?',
                'answer' => 'One of you has blocked the other, or one of the accounts is restricted. For privacy reasons we do not reveal the exact reason.',
            ],
        ],
    ],

    'safety' => [
        'title' => 'Safety: blocking and reporting',
        'items' => [
            'how-to-block' => [
                'question' => 'How do I block someone?',
                'answer' => 'On the <strong>“Matches”</strong> page in the card’s menu, or in a conversation’s menu, choose <strong>“Block”</strong> and confirm.',
            ],
            'block-effects' => [
                'question' => 'What happens when I block someone?',
                'answer' => 'Your match ends, your conversation is deleted, and you can no longer message each other, appear in each other’s Discover, or match again - in both directions. They can no longer see your online status either. They receive no separate notification about the block. You can lift the block later in the <strong>“Blocked users”</strong> section of the <strong>“My account”</strong> page.',
            ],
            'unblock' => [
                'question' => 'Can I undo a block?',
                'answer' => 'Yes. Click your name, open the <strong>“My account”</strong> page, and on the <strong>“Blocked users”</strong> card click <strong>“Manage blocked users”</strong>. In the list, use the <strong>“Unblock”</strong> button next to the person. After that you may appear in each other’s Discover again, but the previous match and conversation are not restored.',
            ],
            'how-to-report' => [
                'question' => 'How do I report someone?',
                'answer' => 'On the <strong>“Matches”</strong> page with the <strong>“Report”</strong> option in the card’s menu, or with <strong>“Report”</strong> in a conversation’s menu. Choose the reason (spam, harassment, fake profile, inappropriate content, underage user, other), describe briefly what happened if you wish (at most 2000 characters), then click <strong>“Send report”</strong>.',
            ],
            'who-can-be-reported' => [
                'question' => 'Whom can I report?',
                'answer' => 'Someone you have a match with, or someone who can appear to you as a user in your area. Otherwise you get the message “You can only report someone you have matched with or who is in your area.”',
            ],
            'after-report' => [
                'question' => 'What happens after I report someone?',
                'answer' => 'Our moderators review it. So that there is evidence even if the messages are deleted automatically in the meantime, when you report we save the most recent messages between you (at most :evidence_limit) for the review. You will receive an email about the outcome: either we have taken action against the person, or we found no violation.',
            ],
            'is-report-anonymous' => [
                'question' => 'Will the reported person find out that I reported them?',
                'answer' => 'No. We do not reveal who made the report; in case of a suspension, the person only sees the category of the report’s reason.',
            ],
            'block-after-report' => [
                'question' => 'Does reporting also block the person?',
                'answer' => 'No, reporting does not block automatically. If you do not want to stay in contact, block them separately as well.',
            ],
            'when-reported' => [
                'question' => 'What happens if someone reports me?',
                'answer' => 'Our moderators review the report. If at least :auto_restrict_reporters different users report you within :auto_restrict_days days, or someone reports you as underage, your account is automatically restricted for the duration of the review: you cannot give new likes and no new match can be created, but your existing conversations keep working. If the report is unfounded, the restriction ends; if the rules were broken, we may suspend your account - you will receive an email about this.',
            ],
            'safety-tips' => [
                'question' => 'What safety tips should I follow?',
                'answer' => '<ul><li>Never give anyone your password, login link or code - we never ask for these either.</li><li>Do not send money or gift cards to someone you only know online.</li><li>Hold your first meeting in a public place and tell a friend where you are going.</li><li>Do not share personal details (home address, workplace) too early.</li><li>Report suspicious behaviour and block the person.</li></ul>',
            ],
            'in-danger' => [
                'question' => 'What should I do if I feel in danger?',
                'answer' => 'If you are in immediate danger, call the emergency number (112 in Europe) right away. Then report and block the user concerned so that we can investigate.',
            ],
            'scam-suspicion' => [
                'question' => 'What should I do if I suspect a fake profile or a scammer?',
                'answer' => 'Report them with the “fake profile” or “spam” reason and block them. Never send money, and do not click suspicious links sent by a stranger.',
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
                'answer' => 'With the <strong>“Download my data”</strong> button on the <strong>“My account”</strong> page you get a JSON file with the data stored for your account: profile, sign-in methods, accepted legal declarations, billing details, invoices, subscriptions, payment history, matches and the messages that still exist, as well as the likes you have given. It can be requested at most 3 times per hour.',
            ],
            'delete-account' => [
                'question' => 'How do I delete my account?',
                'answer' => 'At the bottom of the <strong>“My account”</strong> page, in the <strong>“Danger zone”</strong> section, click <strong>“Delete account”</strong>, read the information, tick that you understand it, and confirm (we may ask for your password or an email code). Your personal data (name, email address, phone number, profile, picture, location) is deleted or anonymised, your matches, messages and likes are deleted, and you can no longer log in. Deletion cannot be undone.',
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
            'pause-account' => [
                'question' => 'Can I pause my account instead of deleting it?',
                'answer' => 'There is no separate pause option, but you get a similar result if you turn off location sharing (so you disappear from other people’s Discover), turn off push notifications and cancel your subscription. Your account and your matches remain.',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Plans and subscription',
        'items' => [
            'plans' => [
                'question' => 'What plans are there, and what do they offer?',
                'answer' => '<ul><li><strong>Free:</strong> :limit_free likes per month, QR invitations :qr_daily_free per day and :qr_monthly_free per month.</li><li><strong>Standard:</strong> :limit_standard likes per month, QR invitations :qr_daily_standard per day and :qr_monthly_standard per month.</li><li><strong>Premium:</strong> :limit_premium likes per month, QR invitations :qr_daily_premium per day and :qr_monthly_premium per month.</li><li><strong>Platinum:</strong> unlimited likes, QR invitations :qr_daily_platinum per day and unlimited per month, plus manual location choice (you can search from another city too).</li></ul>You can see the current monthly prices in your own currency on the plans page.',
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
                'answer' => 'You go back to the allowances of the Free plan. Your matches and conversations remain. If you used a manual location with Platinum, your real location takes effect again with the next location update.',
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
                'answer' => 'You can only reach the appeal page: here you can submit an appeal, log out and, if you are entitled, withdraw from your subscription. While suspended, you do not appear in other people’s Discover and no new match can be created with you.',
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
            'restricted' => [
                'question' => 'I cannot give new likes (“A match cannot be created with this user.”), but my old conversations work. Why?',
                'answer' => 'Your account is probably under a temporary restriction because reports about you have been received and we are still reviewing them. During this time no new match can be created, but your existing conversations keep working. If the reports turn out to be unfounded, the restriction ends by itself.',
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
            'what-data' => [
                'question' => 'What data do you store about me?',
                'answer' => 'Your registration and profile data (name, email address, date of birth, gender, preference, profile picture, phone number if given), your location (if you share it), your matches, your likes, your messages that have not expired yet, your legal acceptances, and - if you make a purchase - your billing and payment data. You can find the exact list in the <strong>“Download my data”</strong> file and the details in the Privacy Policy.',
            ],
            'data-sharing' => [
                'question' => 'Do you share my data?',
                'answer' => 'We do not sell your data. To run the service we use contracted data processors (for example Stripe for card payments, an invoicing provider for invoices, and Amazon Web Services for delivering SMS messages). From Google and Facebook we only receive your ID and your email address, and we never post on your behalf. Details are in the Privacy Policy.',
            ],
            'gdpr-rights' => [
                'question' => 'How can I exercise my data protection rights?',
                'answer' => '<ul><li><strong>Access, data portability:</strong> “Download my data” on the My account page.</li><li><strong>Rectification:</strong> on the Profile and My account pages; anything you cannot change there, via the issue reporting page.</li><li><strong>Erasure:</strong> “Delete account” on the My account page.</li><li><strong>Objection, restriction, other requests:</strong> write to us on the issue reporting page.</li></ul>The details are in the Privacy Policy.',
            ],
            'message-privacy' => [
                'question' => 'Who can see my messages?',
                'answer' => 'Only you and the person you are chatting with. Messages are deleted automatically after :chat_ttl_minutes minutes. Exception: if one of you reports the other, at the time of the report we save the most recent messages (at most :evidence_limit) for the moderators.',
            ],
        ],
    ],

    'travel' => [
        'title' => 'Travel and region changes',
        'items' => [
            'temporary-or-permanent' => [
                'question' => 'I am abroad, and it asks whether I am staying here temporarily or permanently. What should I choose?',
                'answer' => 'Legal documents can differ by region, which is why we ask. If you are just travelling, choose <strong>“I am staying here temporarily.”</strong>: the documents of your own region continue to apply, and this is reset automatically when you get home. If you have moved here for good, choose <strong>“This is my permanent location.”</strong> - then the documents here apply to you, and you may need to accept them.',
            ],
            'region-blocked' => [
                'question' => '“This region is temporarily unavailable.” What does it mean?',
                'answer' => 'The app runs on separate servers in each geographic region (for example in Europe and America). If your account changes region faster than would be physically possible, as a precaution we restrict access from the new region for :region_cooldown_minutes minutes (counted from the last change). The page shows from when you can use it; until then you can use your previous region without restriction. This is often caused by a VPN - turn it off.',
            ],
            'vpn' => [
                'question' => 'Can I use a VPN?',
                'answer' => 'We do not forbid it, but we do not recommend it: because of a VPN we may detect the wrong country, which can lead to unnecessary region questions, different legal documents and currency, a temporary region restriction and an inaccurate location.',
            ],
            'discover-abroad' => [
                'question' => 'Who does Discover show while I am travelling?',
                'answer' => 'With location sharing turned on, people within :radius_km km of your current location. With the Platinum plan you can also set your destination city manually before the trip, in the <strong>“Change location”</strong> section of the <strong>“Notifications and location sharing”</strong> page.',
            ],
            'chat-other-region' => [
                'question' => 'Can I chat with a match who is in another region?',
                'answer' => 'Yes, messages arrive in this case too. Their online status, however, is not always shown.',
            ],
            'currency-abroad' => [
                'question' => 'Abroad I see the prices in a different currency. Why?',
                'answer' => 'As long as you have not entered a billing address, we choose the currency based on your current location. Once you save your billing details, the country of your billing address determines it from then on.',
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
