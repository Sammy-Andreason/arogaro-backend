<?php

namespace App\Providers;

use App\Enums\MessageType;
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

        RateLimiter::for('photo-uploads', fn (Request $request): Limit => $this->perMember(
            $request,
            'photo-upload',
            Limit::perMinute(config('profile.photo_uploads_per_minute')),
        ));

        RateLimiter::for('reports', fn (Request $request): Limit => $this->perMember(
            $request,
            'reports',
            Limit::perHour(config('safety.reports_per_hour')),
        ));

        RateLimiter::for('messages', fn (Request $request): Limit => $this->perMember(
            $request,
            'messages',
            Limit::perMinute(config('chat.messages_per_minute')),
        ));

        RateLimiter::for('chat-media', fn (Request $request): Limit => in_array($request->input('type'), [MessageType::Image->value, MessageType::Voice->value], true)
            ? $this->perMember($request, 'chat-media', Limit::perMinute(config('chat.media_messages_per_minute')))
            : Limit::none());

        RateLimiter::for('chat-reads', fn (Request $request): Limit => $this->perMember(
            $request,
            'chat-reads',
            Limit::perMinute(config('chat.chat_reads_per_minute')),
        ));

        Route::bind('conversation', fn (string $value): UserMatch => UserMatch::visibleTo(request()->user())->find($value)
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

    /**
     * Key a limit by the signed-in member (by IP when there is none), under the given prefix.
     */
    private function perMember(Request $request, string $name, Limit $limit): Limit
    {
        return $limit->by($name.':'.($request->user()?->id ?: $request->ip()));
    }
}
