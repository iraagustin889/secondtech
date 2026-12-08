<?php

return [
    'proxies' => env('APP_BEHIND_PROXY', false) ? '*' : null,
];
