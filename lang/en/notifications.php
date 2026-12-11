<?php

return [
    'title' => 'Notifications',
    'nav_label' => 'Notifications',
    'bell_label' => 'Notifications',
    'settings_intro' => 'Here you can manage the notifications shown under the bell icon and browser push notifications. They cover events of your monitors (going down, recovery, SSL or domain expiry approaching) and messages from the operator. Account e-mails (e.g. billing, security) arrive by e-mail, not here.',
    'aside_what_title' => 'What are these notifications?',
    'aside_what_text' => 'You see them under the bell icon: events of your monitors (going down, recovery, SSL or domain expiry) and messages from the operator.',
    'aside_alerts_title' => 'Monitor alerts are set up elsewhere',
    'push_unavailable' => 'Your browser does not support push notifications, so there is nothing to set here. You can still see your notifications under the bell icon above.',
    'alert_channels_note' => 'Further recipients and channels for monitor alerts (extra e-mail addresses, Slack, Discord, webhooks) are not set here but under alert channels.',
    'alert_channels_link' => 'Open alert channels',
    'empty_recent' => 'You have no new notifications.',
    'mark_all_read' => 'Mark all as read',

    'push_title' => 'Push notifications',
    'push_intro' => 'Events of your monitors (going down, recovery, SSL or domain expiry approaching) and operator messages are also sent to this device as push notifications, even when the site is not open.',
    'unread_count_failed' => 'An unexpected error occurred while fetching the unread notification count.',
    'push_not_configured' => 'Push notifications require the VITE_FIREBASE_* keys to be configured, which are currently not set.',
    'push_denied' => 'You have blocked notifications for this site in your browser - to enable them, reset the permission in your browser\'s site settings.',
    'push_browser_hint' => 'After turning it off we no longer send push notifications to this device, but the browser permission stays - you can revoke it completely with the padlock icon next to the address bar.',
    'push_unsupported' => 'Push notifications require a secure (HTTPS) connection - you are currently viewing this page over an unencrypted (http://) connection, so your browser does not support this feature here.',
    'push_switch_label' => 'Push notifications',
    'push_enable_button' => 'Turn on push notifications',
    'push_disable_button' => 'Turn off push notifications',
    'push_error' => 'Could not change the push notification state. Please try again.',

];
