<?php

namespace App\Listeners;

use App\Services\TrustedDeviceService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;

class IssueTrustedDeviceCookie
{
    /**
     * Handle the event.
     */
    public function handle(Login $event): void
    {
        $request = request();

        // Only issue when logging in via the 2FA challenge route
        if (! $request->routeIs('two-factor.login.store')) {
            return;
        }

        // Do not issue for recovery code logins
        if ($request->filled('recovery_code')) {
            return;
        }

        // Only if the user checked the trust device checkbox
        if (! $request->boolean('trust_device')) {
            return;
        }

        $service = app(TrustedDeviceService::class);

        // Avoid duplicates if a valid cookie already exists
        if ($service->validateCookie($event->user, $request)) {
            return;
        }

        // Laravel 11+ auto-discovers listeners in app/Listeners/, and this
        // listener is also manually registered in AppServiceProvider —
        // so the Login event can trigger it twice per request. Skip the
        // second run to prevent duplicate rows in trusted_devices.
        if (Cookie::hasQueued($service->cookieName($event->user))) {
            return;
        }

        $service->issue($event->user, $request);
    }
}
