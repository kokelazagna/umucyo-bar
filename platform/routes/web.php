<?php

use Illuminate\Support\Facades\Route;

/*
| Web routes. The business screens arrive with F1–F8 (D-019, D-054); `/` stays 404 until then.
|
| F0: the component gallery is a developer tool. It answers only when APP_ENV=local and is 404
| everywhere else, including production and the test suite (F0 acceptance criterion 8).
*/

Route::get('/_ui', function () {
    abort_unless(app()->isLocal(), 404);

    return view('dev.ui-gallery');
})->name('dev.ui-gallery');

// P-073: design reference gallery, pattern compositions (dashboard, inventory, POS, tables, cash). Local only.
Route::get('/_ui/reference', function () {
    abort_unless(app()->isLocal(), 404);

    return view('dev.ui-reference');
})->name('dev.ui-reference');
