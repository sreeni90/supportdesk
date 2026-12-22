<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/',
    'middleware' => ['web', 'throttle:30,1'],
    'limiters' => ['login' => 'login'],
    'views' => true,
    'features' => array_filter([
        env('SUPPORTDESK_REGISTRATION', true) ? Features::registration() : null,
        Features::resetPasswords(),
        Features::emailVerification(),
    ]),
];
