<?php

namespace App\Listeners;

use App\Services\TrustedDeviceService;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class PurgeTrustedDevicesOnDisable
{
    /**
     * Handle the event.
     */
    public function handle(TwoFactorAuthenticationDisabled $event): void
    {
        app(TrustedDeviceService::class)->revokeAll($event->user);
    }
}
