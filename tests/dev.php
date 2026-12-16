<?php
// Run from the Dev Flarum root in a fresh CLI process, with this extension enabled.
use Flarum\Api\Client;
use Flarum\Settings\DatabaseSettingsRepository;
use Flarum\User\Event\Registered;
use Flarum\User\Guest;
use Flarum\User\User;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Events\Dispatcher;
use Superbraga\Notifications\Manager;

if (PHP_SAPI !== 'cli') {
    exit;
}
function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
    echo "PASS $test\n";
}

require_once 'vendor/autoload.php';
$app = (require 'site.php')->bootApp()->getContainer();
$admin = new class extends User {
    public function isAdmin(): bool { return true; }
};
// Exercise Flarum routing without running unrelated device tracking for a synthetic actor.
$client = new Client(new Flarum\Api\ClientMiddlewarePipe($app, [
    'flarum.api.route_resolver', Flarum\Http\Middleware\ExecuteRoute::class
]));
$url = '/sb-notifications';
$guest = $client->withActor(new Guest());
check(in_array($guest->get($url)->getStatusCode(), [401, 403]), 'Guest denied');
$client = $client->withActor($admin);
$res = $client->get($url);
check($res->getStatusCode() === 200, 'Admin API');
$data = json_decode((string) $res->getBody(), true, 512, JSON_THROW_ON_ERROR);
$matrix = $data['matrix'];
echo count($matrix)." registered preferences, ".count($data['rules'])." live overrides\n";
echo implode(', ', array_unique(array_column($matrix, 0)))."\n";
$email = 'notify_userMentioned_email';
$push = 'notify_newPost_push';
$web = 'notify_postMentioned_alert';
check(isset($matrix[$email], $matrix[$push], $matrix[$web], $matrix['notify_byobuPrivateDiscussionCreated_alert']), 'Email, FoF push, web, Byobu');
check(!isset($matrix['notify_discussionRenamed_email']), 'Unsupported channel excluded');

// Only the GET above uses the real manager. All writes below use in-memory fixtures.
$db = new SQLiteConnection(new PDO('sqlite::memory:'));
$db->statement('CREATE TABLE settings ("key" TEXT PRIMARY KEY, value TEXT)');
$db->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, preferences TEXT)');
$settings = new DatabaseSettingsRepository($db);
$manager = new Manager($settings, $db);
$app->instance(Manager::class, $manager);
check($app->make(Manager::class) === $manager, 'Test manager isolated');
$member = new class extends User {
    public function isAdmin(): bool { return false; }
    public function hasPermission(string $permission): bool { return false; }
};
$denied = $client->withActor($member)->withBody(['mode'=>'save','changes'=>[]])->post($url);
check($denied->getStatusCode() === 403, 'Ordinary member cannot save defaults');
$post = function ($payload, $status = 200) use ($client, $url) {
    $res = $client->withBody($payload)->post($url);
    if ($res->getStatusCode() !== $status) {
        throw new RuntimeException("Expected $status, received ".$res->getStatusCode());
    }
    return json_decode((string) $res->getBody(), true, 512, JSON_THROW_ON_ERROR);
};
$changes = [$email => !$matrix[$email][2], $push => true, $web => false];
$post(['mode'=>'save', 'changes'=>['isAdmin'=>true]], 422);
$post(['mode'=>'save', 'changes'=>[$web=>'false']], 422);
$post(['mode'=>'overwrite', 'changes'=>$changes, 'end'=>100, 'preview'=>false], 422);
check(!$settings->all(), 'Bad keys, non-booleans and unconfirmed writes rejected');
$post(['mode'=>'save', 'changes'=>$changes]);
check(json_decode((string) $client->get($url)->getBody(), true)['rules'] === $changes, 'Save and reload defaults');
$events = new Dispatcher($app);
$registered = $app->make('events')->getRawListeners()[Registered::class];
$names = [];
foreach ($registered as $listener) {
    $class = is_array($listener) ? $listener[0] : $listener;
    if (in_array($class, [Manager::class, FoF\DefaultUserPreferences\Listeners\ApplyDefaultPreferences::class], true)) {
        $names[] = $class;
        $events->listen(Registered::class, $listener);
    }
}
check(end($names) === Manager::class && count($names) === 2, 'Registered listener follows FoF');
$db->table('users')->insert(['id'=>1, 'preferences'=>null]);
$resolver = new Illuminate\Database\ConnectionResolver(['fixtures' => $db]);
$resolver->setDefaultConnection('fixtures');
User::setConnectionResolver($resolver);
$user = new User();
check($user->getConnection() === $db, 'User model bound to isolated SQLite database');
$user->setRawAttributes(['id'=>1], true);
$user->exists = true;
User::withoutEvents(fn () => $events->dispatch(new Registered($user)));
$read = fn ($id) => $db->table('users')->where('id', $id)->value('preferences');
$prefs = json_decode($read(1), true);
check(array_replace($changes, array_intersect_key($prefs, $changes)) === $changes && count(array_intersect_key($prefs, $changes)) === 3 && isset($prefs['followAfterReply']), 'Registration overrides plus unrelated FoF settings');
$post(['mode'=>'save','changes'=>[]]);
check(json_decode((string) $client->get($url)->getBody(),true)['rules'] === [], 'Clear defaults');
$db->table('users')->delete();
$original = json_encode([$push=>false,'other'=>['theme'=>'dark']]);
for ($i=1; $i<=205; $i++) {
    $db->table('users')->insert(['id'=>$i,'preferences'=>match ($i) {1=>$original, 2=>'corrupt', default=>null}]);
}
$batch = function ($mode, $preview, $end=null) use ($post, $push) {
    $cursor = $changed = $skipped = $scanned = 0;
    do {
        $r = $post(compact('cursor','mode','preview','end') + ['changes'=>[$push=>true],'confirm'=>$mode]);
        if (!$r['done'] && $cursor >= $r['cursor']) throw new RuntimeException('Stalled cursor');
        $cursor = $r['cursor'];
        $end = $r['end'];
        $changed += $r['changed'];
        $skipped += $r['skipped'];
        $scanned += $r['scanned'];
    } while (!$r['done']);
    return [$end,$scanned,$changed,$skipped];
};
$preview = $batch('missing',true);
check($preview === [205,205,203,1] && $read(3) === null, 'Read-only preview');
$db->table('users')->insert(['id'=>206, 'preferences'=>null]);
check($batch('missing',false,205) === $preview && $read(1) === $original && $read(206) === null, 'Three batches, opt-out preserved, later signup excluded');
check($batch('overwrite',false,205) === [205,205,1,1] && $read(2) === 'corrupt' && json_decode($read(1),true) === [$push=>true,'other'=>['theme'=>'dark']], 'Selective overwrite and malformed record protection');
check($batch('overwrite',false,205)[2] === 0, 'Idempotent retry');
