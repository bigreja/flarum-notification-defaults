<?php

namespace Superbraga\Notifications;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Event\Registered;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class Manager implements RequestHandlerInterface
{
    private const KEY = 'superbraga-notification-defaults.rules';

    public function __construct(
        private SettingsRepositoryInterface $settings,
        private ConnectionInterface $db
    ) {}

    private function matrix(): array
    {
        $registered = (new User())->preferences;
        $matrix = [];
        $drivers = resolve('flarum.notification.drivers');
        foreach (resolve('flarum.notification.blueprints') as $class => $_) {
            $type = $class::getType();
            foreach ($drivers as $driver => $_driver) {
                $key = User::getNotificationPreferenceKey($type, $driver);
                if (array_key_exists($key, $registered)) {
                    $matrix[$key] = [$type, $driver, (bool) $registered[$key]];
                }
            }
        }
        // FoF writes these defaults during Registered, after the core fallbacks.
        if (\Illuminate\Container\Container::getInstance()->bound('fof-default-user-preferences')) {
            foreach (resolve('fof-default-user-preferences') as $entry) {
                $name = $entry['key'];
                $key = str_ends_with($name, 'Mentioned') ? User::getNotificationPreferenceKey($name, 'email') : $name;
                if (isset($matrix[$key])) {
                    $matrix[$key][2] = (bool) $this->settings->get('fof-default-user-preferences.'.$name, $entry['value']);
                }
            }
        }
        return $matrix;
    }

    private function rules(): array
    {
        $saved = json_decode((string) $this->settings->get(self::KEY, '{}'), true);
        return array_filter((array) $saved, 'is_bool');
    }

    public function register(Registered $event): void
    {
        $rules = $this->rules();
        if (!$rules || !($changes = array_intersect_key($rules, $this->matrix()))) {
            return;
        }

        $user = $event->user;
        $raw = $user->getAttributes()['preferences'] ?? null;
        $json = Preferences::merge($raw, $changes, true);
        if ($json !== null && $json !== $raw) {
            $user->preferences = (array) json_decode($json);
            $user->saveQuietly();
        }
    }

    public function handle(ServerRequestInterface $request): JsonResponse
    {
        RequestUtil::getActor($request)->assertAdmin();
        $matrix = $this->matrix();
        if ($request->getMethod() === 'GET') {
            return new JsonResponse(['matrix' => $matrix, 'rules' => array_intersect_key($this->rules(), $matrix)]);
        }
        $body = (array) $request->getParsedBody();
        $mode = $body['mode'] ?? '';
        $changes = $body['changes'] ?? null;
        if (!is_array($changes) || array_diff_key($changes, $matrix)
            || count(array_filter($changes, 'is_bool')) !== count($changes)) {
            return new JsonResponse(['error' => 'Invalid preferences'], 422);
        }
        if ($mode === 'save') {
            // Keep rules for temporarily disabled drivers and extensions dormant.
            $rules = $changes + array_diff_key($this->rules(), $matrix);
            $this->settings->set(self::KEY, json_encode($rules, JSON_THROW_ON_ERROR));
            return new JsonResponse(['saved' => true]);
        }

        $cursor = $body['cursor'] ?? 0;
        $end = $body['end'] ?? null;
        $preview = ($body['preview'] ?? null) === true;
        if (!$changes || !in_array($mode, ['missing', 'overwrite'], true)
            || !is_int($cursor) || $cursor < 0
            || (!$preview && (($body['confirm'] ?? null) !== $mode || ($body['preview'] ?? null) !== false))
            || (!(is_int($end) && $end >= $cursor) && !($preview && $end === null && $cursor === 0))) {
            return new JsonResponse(['error' => 'Invalid batch'], 422);
        }
        $end ??= (int) $this->db->table('users')->max('id');
        $batch = function () use ($mode, $changes, $cursor, $end, $preview) {
            $limit = $preview ? 1000 : 100;
            $query = $this->db->table('users')->where('id', '>', $cursor)
                ->where('id', '<=', $end)->orderBy('id')->limit($limit);
            if (!$preview) {
                $query->lockForUpdate();
            }
            $rows = $query->get(['id', 'preferences']);
            $changed = $skipped = 0;
            foreach ($rows as $row) {
                $cursor = (int) $row->id;
                $json = Preferences::merge($row->preferences, $changes, $mode === 'overwrite');
                if ($json === null) {
                    $skipped++;
                } elseif ($json !== $row->preferences) {
                    if (!$preview) {
                        $this->db->table('users')->where('id', $cursor)->update(['preferences' => $json]);
                    }
                    $changed++;
                }
            }
            $scanned = count($rows);
            $done = $cursor >= $end || $scanned < $limit;
            return new JsonResponse(compact('cursor', 'end', 'changed', 'skipped', 'scanned', 'done'));
        };
        return $preview ? $batch() : $this->db->transaction($batch);
    }
}
