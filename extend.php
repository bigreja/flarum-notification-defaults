<?php

use Flarum\Extend;
use Flarum\User\Event\Registered;
use Superbraga\Notifications\Manager;

return [
    (new Extend\Frontend('admin'))->js(__DIR__.'/admin.js')->css(__DIR__.'/admin.less'),
    new Extend\Locales(__DIR__.'/locale'),
    (new Extend\Event())->listen(Registered::class, [Manager::class, 'register']),
    (new Extend\Routes('api'))
        ->get('/sb-notifications', 'sb.notifications.index', Manager::class)
        ->post('/sb-notifications', 'sb.notifications.update', Manager::class),
];
