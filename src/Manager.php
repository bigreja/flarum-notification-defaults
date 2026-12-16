<?php

namespace Superbraga\Notifications;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Event\Saving;
use Flarum\User\User;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class Manager implements RequestHandlerInterface
{
    private const KEY = 'superbraga-notification-defaults.rules';

    public function __construct(private SettingsRepositoryInterface $settings) {}

    private function matrix(): array
    {
        $registered = (new User())->preferences;
        $matrix = [];
        foreach (resolve('flarum.notification.blueprints') as $class => $_) {
            $type = $class::getType();
            foreach (resolve('flarum.notification.drivers') as $driver => $_driver) {
                $key = User::getNotificationPreferenceKey($type, $driver);
                if (array_key_exists($key, $registered)) {
                    $matrix[$key] = [$type, $driver, (bool) $registered[$key]];
                }
            }
        }
        return $matrix;
    }

    private function rules(array $matrix): array
    {
        $saved = json_decode($this->settings->get(self::KEY, '{}'), true);
        return array_intersect_key(array_filter((array) $saved, 'is_bool'), $matrix);
    }

    public function register(Saving $event): void
    {
        $user = $event->user;
        if ($user->exists || !($rules = $this->rules($this->matrix()))) {
            return;
        }
        $raw = $user->getAttributes()['preferences'] ?? null;
        $json = Preferences::merge($raw, $rules, true);
        if ($json !== null) {
            $user->preferences = json_decode($json);
        }
    }

    public function handle(ServerRequestInterface $request): JsonResponse
    {
        RequestUtil::getActor($request)->assertAdmin();
        $matrix = $this->matrix();
        if ($request->getMethod() === 'GET') {
            return new JsonResponse(['matrix' => $matrix, 'rules' => $this->rules($matrix)]);
        }
        $body = (array) $request->getParsedBody();
        $mode = $body['mode'] ?? '';
        $changes = $body['changes'] ?? null;
        if (!is_array($changes) || array_diff_key($changes, $matrix)
            || count(array_filter($changes, 'is_bool')) !== count($changes)) {
            return new JsonResponse(['error' => 'Invalid preferences'], 422);
        }
        if ($mode === 'save') {
            $this->settings->set(self::KEY, json_encode($changes, JSON_THROW_ON_ERROR));
            return new JsonResponse(['saved' => true]);
        }
        $cursor = $body['cursor'] ?? 0;
        if (!$changes || !in_array($mode, ['missing', 'overwrite'], true)
            || !is_int($cursor) || $cursor < 0 || ($body['confirm'] ?? null) !== $mode) {
            return new JsonResponse(['error' => 'Invalid batch'], 422);
        }

        $db = (new User())->getConnection();
        return $db->transaction(function () use ($db, $mode, $changes, $cursor) {
            $rows = $db->table('users')->where('id', '>', $cursor)->orderBy('id')
                ->limit(100)->lockForUpdate()->get(['id', 'preferences']);
            $updated = $skipped = 0;
            foreach ($rows as $row) {
                $cursor = (int) $row->id;
                $json = Preferences::merge($row->preferences, $changes, $mode === 'overwrite');
                if ($json === null) {
                    $skipped++;
                } elseif ($json !== $row->preferences) {
                    $updated += $db->table('users')->where('id', $cursor)->update(['preferences' => $json]);
                }
            }
            return new JsonResponse(compact('cursor', 'updated', 'skipped') + ['done' => count($rows) < 100]);
        });
    }
}
