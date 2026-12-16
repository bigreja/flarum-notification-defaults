# Notification Defaults for Flarum 2

Manage notification defaults in **Administration → Notification Defaults**. Requires PHP 8.3+ and Flarum 2.0.2 or newer in the 2.x series. Includes European Portuguese and English. The JavaScript and LESS load through Flarum's asset compiler with no separate build.

## Usage

1. Set each notification channel to **On**, **Off** or **Inherit**. The inherited value accounts for core driver defaults and FoF Default User Preferences. A dash means that the driver has no registered preference. Registered types may include notifications specific to roles or extensions.
2. **Save registration defaults** changes what future accounts receive. It does not update existing accounts. The extension runs on the Registered event after FoF Default User Preferences. Imports that bypass this event are excluded. Users retain control of their preferences.
3. For an independent one-time update, tick only the cells you want to apply to existing users. The displayed On/Off values are used even before saving registration defaults.
4. Choose **Fill missing values only** to keep every stored value, including explicit opt-outs. Flarum sometimes saves an entire preference set when a user changes a single item. Stored defaults cannot reliably be distinguished from explicit choices.
5. **Overwrite selected preferences** also replaces saved choices for the selected cells. Review consent before enabling email or push. Back up the database before applying changes.
6. Preview the account counts, review your selection, then confirm. All existing accounts up to the preview's highest ID are eligible, including administrators. The estimate can change with concurrent edits. The preview does not lock or change accounts.

Keep the tab open. Each write request commits at most 100 accounts. Leaving the page stops subsequent batches. After an interruption, preview again and retry the same selection. Committed batches remain in effect. Unreadable preference records, oversized results and unsafe numeric conversions are skipped. Restore a backup to undo bulk changes.

The matrix uses Flarum's registered notification blueprints and drivers. Newly enabled extensions appear automatically and unknown labels fall back to their identifiers. Rules for disabled extensions remain dormant. The extension does not follow discussions, subscribe devices, grant permissions or send test notifications. Push also requires an active driver, a subscribed device and browser permission.

## Install from GitHub

From the Flarum root, using Composer credentials with read access to the private repository, run

```sh
composer config repositories.sb-notifications vcs https://github.com/bigreja/flarum-notification-defaults.git
composer require superbraga/flarum-notification-defaults:dev-main
php flarum extension:enable superbraga-notification-defaults
```

For a local development checkout, use a Composer path repository pointing to the package directory instead. If the checkout has no Git metadata, set its path repository version to dev-main. After changing files, refresh Flarum's asset cache. To stop applying defaults, disable the extension. Disabling it leaves stored preferences intact.

## Verification

Run the following inside this repository.

```sh
composer validate --strict
php tests/preferences.php
node --check admin.js
```

The optional integration suite runs from the Superbraga Dev Flarum root with the extension enabled, FoF Default User Preferences, Mentions, Subscriptions, PWA and Byobu installed, and PDO SQLite available.

```sh
php vendor/superbraga/flarum-notification-defaults/tests/dev.php
```

It boots Flarum and checks its routes using synthetic actors. It isolates the notification listeners and uses in-memory SQLite for write tests. It skips unrelated site middleware and sends no mail. The admin test requires Node.js with jsdom 25 available and a directory containing the compiled admin.js, admin-pt.js and admin-en.js bundles. Run it from this repository with the assets path as the last argument.

```sh
node tests/admin.cjs /path/to/flarum/public/assets
```

The admin test uses Flarum's compiled component and translations with simulated API responses. No authenticated browser session is required.
