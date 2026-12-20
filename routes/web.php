<?php

use Cottontail\StatamicKit\Http\Controllers\RobotsController;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', RobotsController::class)->name('cottontail-kit.robots');
