<?php

use App\Models\TrustedDevice;
use App\Models\User;
use App\Services\TrustedDeviceService;
use Illuminate\Http\Request;

describe('TrustedDeviceService', function () {
    beforeEach(function () {
        $this->service = app(TrustedDeviceService::class);
        $this->user = User::factory()->create();
    });

    it('issues and validates a trusted device cookie', function () {
        $request = Request::create('/login', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Chrome/120.0 Windows NT 10.0',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        $this->service->issue($this->user, $request);

        $device = $this->user->trustedDevices()->first();
        expect($device)->not->toBeNull();
        expect($device->user_agent)->toBe('Chrome on Windows');

        // Retrieve the raw token from the queued cookie
        $queuedCookies = \Illuminate\Support\Facades\Cookie::getQueuedCookies();
        $queuedCookie = collect($queuedCookies)
            ->first(fn ($c) => $c->getName() === $this->service->cookieName($this->user));

        expect($queuedCookie)->not->toBeNull();

        $cookieValue = $queuedCookie->getValue();
        [$deviceId, $rawToken] = explode('|', $cookieValue, 2);

        expect((int) $deviceId)->toBe($device->id);

        // Validate with a new request carrying the cookie
        $request2 = Request::create('/login', 'POST', [], [
            $this->service->cookieName($this->user) => $device->id . '|' . $rawToken,
        ], [], [
            'HTTP_USER_AGENT' => 'Chrome/120.0 Windows NT 10.0',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        $validated = $this->service->validateCookie($this->user, $request2);
        expect($validated)->not->toBeNull();
        expect($validated->id)->toBe($device->id);
    });

    it('returns null when cookie token is tampered', function () {
        $this->service->issue($this->user, Request::create('/login'));
        $device = $this->user->trustedDevices()->first();

        $request = Request::create('/login', 'POST', [], [
            $this->service->cookieName($this->user) => $device->id . '|' . 'tampered-token',
        ]);

        expect($this->service->validateCookie($this->user, $request))->toBeNull();
    });

    it('revokes a specific device', function () {
        $this->service->issue($this->user, Request::create('/login'));
        $device = $this->user->trustedDevices()->first();

        $this->service->revoke($device->id, $this->user);

        expect($this->user->trustedDevices()->count())->toBe(0);
    });

    it('revokes all devices for a user', function () {
        $this->service->issue($this->user, Request::create('/login'));
        $this->service->issue($this->user, Request::create('/login'));

        expect($this->user->trustedDevices()->count())->toBe(2);

        $this->service->revokeAll($this->user);

        expect($this->user->trustedDevices()->count())->toBe(0);
    });

    it('current device id parses from request cookie', function () {
        $this->service->issue($this->user, Request::create('/login'));
        $device = $this->user->trustedDevices()->first();

        // Simulate cookie on global request
        request()->cookies->set($this->service->cookieName($this->user), $device->id . '|abc123');

        expect($this->service->currentDeviceId($this->user))->toBe($device->id);
    });
});
