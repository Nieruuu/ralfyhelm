<?php

namespace App\Actions\Fortify;

use App\Services\TrustedDeviceService;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;
use Laravel\Fortify\TwoFactorAuthenticatable;

class RedirectIfTwoFactorAuthenticatable extends \Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable
{
    /**
     * The trusted device service instance.
     */
    protected TrustedDeviceService $trustedDeviceService;

    public function __construct(StatefulGuard $guard, LoginRateLimiter $limiter, TrustedDeviceService $trustedDeviceService)
    {
        parent::__construct($guard, $limiter);
        $this->trustedDeviceService = $trustedDeviceService;
    }

    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        // Determine if 2FA is required for this user
        $requiresTwoFactor = false;

        if (Fortify::confirmsTwoFactorAuthentication()) {
            if (optional($user)->two_factor_secret &&
                ! is_null(optional($user)->two_factor_confirmed_at) &&
                in_array(TwoFactorAuthenticatable::class, class_uses_recursive($user))) {
                $requiresTwoFactor = true;
            }
        } elseif (optional($user)->two_factor_secret &&
            in_array(TwoFactorAuthenticatable::class, class_uses_recursive($user))) {
            $requiresTwoFactor = true;
        }

        if ($requiresTwoFactor) {
            $trustedDevice = $this->trustedDeviceService->validateCookie($user, $request);

            if ($trustedDevice) {
                $trustedDevice->update(['last_used_at' => now()]);

                $this->guard->login($user, $request->boolean('remember'));

                return redirect()->intended(Fortify::redirects('login'));
            }
        }

        return parent::handle($request, $next);
    }
}
