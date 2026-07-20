<?php

namespace App\Services;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class TrustedDeviceService
{
    public function cookieName(User $user): string
    {
        return 'trusted_device_' . $user->getKey();
    }

    /**
     * Validate the trusted_device cookie against the database.
     */
    public function validateCookie(User $user, Request $request): ?TrustedDevice
    {
        $cookieValue = $request->cookie($this->cookieName($user));

        if (! $cookieValue || ! str_contains($cookieValue, '|')) {
            return null;
        }

        [$deviceId, $rawToken] = explode('|', $cookieValue, 2);

        if (! is_numeric($deviceId) || empty($rawToken)) {
            return null;
        }

        $device = TrustedDevice::find($deviceId);

        if (! $device) {
            return null;
        }

        if ($device->user_id !== $user->getKey()) {
            return null;
        }

        $tokenHash = hash('sha256', $rawToken);

        if (! hash_equals($device->token_hash, $tokenHash)) {
            return null;
        }

        return $device;
    }

    /**
     * Issue a new trusted device cookie and persist the token hash.
     */
    public function issue(User $user, Request $request): void
    {
        $rawToken = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);

        $device = TrustedDevice::create([
            'user_id' => $user->getKey(),
            'token_hash' => $tokenHash,
            'user_agent' => $this->formatUserAgent($request->userAgent()),
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
        ]);

        $cookieValue = $device->id . '|' . $rawToken;

        Cookie::queue(
            $this->cookieName($user),
            $cookieValue,
            minutes: 5 * 365 * 24 * 60, // 5 years
            path: config('session.path'),
            domain: config('session.domain'),
            secure: config('session.secure'),
            httpOnly: true,
            sameSite: config('session.same_site', 'lax'),
        );
    }

    /**
     * Get the current device ID from the cookie.
     */
    public function currentDeviceId(?User $user = null): ?int
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return null;
        }

        $cookieValue = request()->cookie($this->cookieName($user));

        if (! $cookieValue || ! str_contains($cookieValue, '|')) {
            return null;
        }

        [$deviceId] = explode('|', $cookieValue, 2);

        return is_numeric($deviceId) ? (int) $deviceId : null;
    }

    /**
     * Revoke a specific trusted device.
     */
    public function revoke(int $deviceId, User $user): void
    {
        $device = TrustedDevice::where('id', $deviceId)
            ->where('user_id', $user->getKey())
            ->first();

        if (! $device) {
            return;
        }

        $currentDeviceId = $this->currentDeviceId($user);

        $device->delete();

        if ($currentDeviceId === $deviceId) {
            Cookie::queue(Cookie::forget($this->cookieName($user)));
        }
    }

    /**
     * Revoke all trusted devices except the current one,
     * and also destroy other active sessions.
     */
    public function revokeAllExceptCurrent(User $user): void
    {
        $currentDeviceId = $this->currentDeviceId($user);

        TrustedDevice::where('user_id', $user->getKey())
            ->when($currentDeviceId, fn ($query) => $query->where('id', '!=', $currentDeviceId))
            ->delete();

        // Destroy other active sessions
        \DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', session()->getId())
            ->delete();
    }

    /**
     * Revoke all trusted devices for the user and forget the cookie.
     */
    public function revokeAll(User $user): void
    {
        TrustedDevice::where('user_id', $user->getKey())->delete();

        Cookie::queue(Cookie::forget($this->cookieName($user)));
    }

    /**
     * Format a user agent string into a readable browser/OS summary.
     */
    private function formatUserAgent(?string $userAgent): ?string
    {
        if (! $userAgent) {
            return null;
        }

        $browser = 'Unknown';
        $os = 'Unknown';

        if (preg_match('/Chrome\/[\d.]+/i', $userAgent)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Safari\/[\d.]+/i', $userAgent) && ! preg_match('/Chrome\/[\d.]+/i', $userAgent)) {
            $browser = 'Safari';
        } elseif (preg_match('/Firefox\/[\d.]+/i', $userAgent)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Edg\/[\d.]+/i', $userAgent)) {
            $browser = 'Edge';
        } elseif (preg_match('/Opera|OPR\/[\d.]+/i', $userAgent)) {
            $browser = 'Opera';
        }

        if (preg_match('/Windows/i', $userAgent)) {
            $os = 'Windows';
        } elseif (preg_match('/Macintosh|Mac OS X/i', $userAgent)) {
            $os = 'Mac';
        } elseif (preg_match('/Linux/i', $userAgent) && ! preg_match('/Android/i', $userAgent)) {
            $os = 'Linux';
        } elseif (preg_match('/Android/i', $userAgent)) {
            $os = 'Android';
        } elseif (preg_match('/iPhone|iPad|iPod/i', $userAgent)) {
            $os = 'iOS';
        }

        return "{$browser} on {$os}";
    }
}
