<?php

/*
| Only the keys that differ from Laravel's defaults (the framework merges the rest).
|
| D-025 / B3 decision report §8: no automatic rehash on login until the cutover.
| A rehash would rewrite `users.password_hash` (Laravel's bcrypt cost differs from
| the legacy PASSWORD_DEFAULT cost), i.e. a write the legacy app never makes.
*/

return [
    'rehash_on_login' => false,
];
