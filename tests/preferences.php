<?php
require __DIR__.'/../src/Preferences.php';
use Superbraga\Notifications\Preferences;

$changes = ['notify_x_alert' => true, 'notify_x_email' => false];
$original = '{"notify_x_alert":false,"other":{"theme":"dark"}}';
foreach ([false, true] as $overwrite) {
    $result = Preferences::merge($original, $changes, $overwrite);
    $expected = ['notify_x_alert' => $overwrite, 'other' => ['theme' => 'dark'], 'notify_x_email' => false];
    if (json_decode($result, true) !== $expected || Preferences::merge($result, $changes, $overwrite) !== $result) {
        throw new RuntimeException('Unexpected merge or non-idempotent retry');
    }
}
foreach ([null, '[]', '{}'] as $raw) {
    if (json_decode(Preferences::merge($raw, $changes, false), true) !== $changes) {
        throw new RuntimeException('Empty account failed');
    }
}
foreach (['invalid', '[1]', 'null', '{"external":123456789012345678901}', '{"n":1e9999}', json_encode(['x'=>str_repeat('x', 65530)])] as $raw) {
    if (Preferences::merge($raw, $changes, true) !== null) {
        throw new RuntimeException('Invalid record overwritten');
    }
}
echo "Preference tests passed\n";
