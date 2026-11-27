<?php

return [
    'password_hash' => env('CATASTRO_PASSWORD_HASH'),
    'tile_url' => env('CATASTRO_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
];
