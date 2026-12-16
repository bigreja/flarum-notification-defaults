# Notification Defaults

Admin extension for Flarum 1.8 on PHP 8.1+. Ships plain JavaScript with no build step.

## Install

Back up your database and test on staging first. From the forum directory, point Composer at a local checkout (or configure a VCS repository using its authenticated Git URL).

    composer config repositories.sb-notifications path /absolute/path/to/flarum-notification-defaults
    composer require superbraga/flarum-notification-defaults:dev-main
    php flarum cache:clear

Enable Notification Defaults in Administration. Check that the matrix matches your enabled drivers and notification types. A dash means no corresponding preference is registered. Extension-specific labels may appear as identifiers. Push requires a compatible driver and browser permission. This extension never subscribes devices or follows discussions.

## Operation

- Save registration defaults stores the complete displayed rule set. Inherit removes an override. The Saving listener applies rules on creation via Flarum's registration handler. Imports bypassing that handler are excluded. Avoid conflicting registration extensions.
- Select individual On/Off cells for a one-time bulk action. Fill missing values preserves all stored keys, even defaults previously written by Flarum. Overwrite selected values also replaces explicit choices, including opt-outs. Review consent before enabling email or push. Users can change their preferences afterwards.
- Keep the tab open. Each request locks and commits up to 100 accounts in ID order, including admins. Invalid records are skipped. A failure leaves earlier commits intact. Retrying is idempotent for unchanged accounts. Avoid concurrent edits or registrations during a rollout.
- Disabling the extension stops future application. Restore from backup to undo bulk changes.

## Checks

Run php tests/preferences.php and node --check admin.js. On staging verify non-admin API denial, create a new account, compare two existing accounts with missing and explicit settings, then test both bulk modes on a disposable database.
