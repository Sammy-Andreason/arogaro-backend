<?php

namespace App\Providers;

use App\Exceptions\ConversationUnavailable;
use App\Models\UserMatch;
use App\Rules\BhutanPhoneNumber;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('otp-request', fn (Request $request): array => $this->otpLimits(
            $request,
            Limit::perHour(config('otp.requests_per_phone_per_hour')),
            Limit::perHour(config('otp.requests_per_ip_per_hour')),
        ));

        RateLimiter::for('otp-verify', fn (Request $request): array => $this->otpLimits(
            $request,
            Limit::perMinute(config('otp.verifies_per_phone_per_minute')),
            Limit::perMinute(config('otp.verifies_per_ip_per_minute')),
        ));

        RateLimiter::for('photo-uploads', fn (Request $request): Limit => Limit::perMinute(config('profile.photo_uploads_per_minute'))
            ->by('photo-upload:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('reports', fn (Request $request): Limit => Limit::perHour(config('safety.reports_per_hour'))
            ->by('reports:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('messages', fn (Request $request): Limit => Limit::perMinute(config('chat.messages_per_minute'))
            ->by('messages:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('chat-reads', fn (Request $request): Limit => Limit::perMinute(config('chat.chat_reads_per_minute'))
            ->by('chat-reads:'.($request->user()?->id ?: $request->ip())));

        Route::bind('match', fn (string $value): UserMatch => UserMatch::visibleTo(request()->user())->find($value)
            ?? throw new ConversationUnavailable);
    }

    /**
     * Key the limits by phone (when the input is a valid number) and by IP, under distinct prefixes.
     *
     * @return array<int, Limit>
     */
    private function otpLimits(Request $request, Limit $perPhone, Limit $perIp): array
    {
        $phone = BhutanPhoneNumber::normalize($request->input('phone'));

        return array_filter([
            $phone === null ? null : $perPhone->by('phone:'.$phone),
            $perIp->by('ip:'.$request->ip()),
        ]);
    }
}
