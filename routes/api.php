<?php

use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use Illuminate\Support\Facades\Route;

Route::post('auth/otp/request', RequestOtpController::class)
    ->middleware('throttle:otp-request')
    ->name('auth.otp.request');
