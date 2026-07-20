<?php

use App\Actions\Fortify\RedirectIfTwoFactorAuthenticatable;
use App\Listeners\IssueTrustedDeviceCookie;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Services\TrustedDeviceService;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable as RedirectsIfTwoFactorAuthenticatableContract;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Features;

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Trusted device integration', function () {
    it('binds custom redirect if two factor authenticatable action', function () {
        $resolved = app(RedirectsIfTwoFactorAuthenticatableContract::class);

        expect($resolved)->toBeInstanceOf(RedirectIfTwoFactorAuthenticatable::class);
    });

    it('issues trusted device cookie on login event from 2fa challenge', function () {
        $user = User::factory()->withTwoFactor()->create();

        // Simulate request coming from the 2FA challenge route with trust_device checked
        $request = Request::create(
            route('two-factor.login.store'),
            'POST',
            ['code' => '123456', 'trust_device' => '1'],
            [],
            [],
            ['HTTP_USER_AGENT' => 'Chrome/120.0 Windows NT 10.0', 'REMOTE_ADDR' => '127.0.0.1']
        );
        $request->setRouteResolver(fn () => tap(new Illuminate\Routing\Route(['POST'], route('two-factor.login.store'), []), fn ($route) => $route->name('two-factor.login.store')));

        // Bind the simulated request into the container so the listener can access it
        app()->instance('request', $request);

        $listener = new IssueTrustedDeviceCookie();
        $listener->handle(new Login('web', $user, false));

        expect($user->trustedDevices()->count())->toBe(1);

        $device = $user->trustedDevices()->first();
        expect($device->user_agent)->toBe('Chrome on Windows');
    });

    it('does not issue trusted device cookie for recovery code login', function () {
        $user = User::factory()->withTwoFactor()->create();

        $request = Request::create(
            route('two-factor.login.store'),
            'POST',
            ['recovery_code' => 'abc-def-123', 'trust_device' => '1'],
            [],
            [],
            ['HTTP_USER_AGENT' => 'Chrome/120.0 Windows NT 10.0']
        );
        $request->setRouteResolver(fn () => tap(new Illuminate\Routing\Route(['POST'], route('two-factor.login.store'), []), fn ($route) => $route->name('two-factor.login.store')));
        app()->instance('request', $request);

        $listener = new IssueTrustedDeviceCookie();
        $listener->handle(new Login('web', $user, false));

        expect($user->trustedDevices()->count())->toBe(0);
    });

    it('purges trusted devices when two factor is disabled', function () {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => false,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $service = app(TrustedDeviceService::class);
        $service->issue($user, request());

        expect($user->trustedDevices()->count())->toBe(1);

        event(new TwoFactorAuthenticationDisabled($user));

        expect($user->trustedDevices()->count())->toBe(0);
    });

    it('renders trusted devices settings page for authenticated user', function () {
        $user = User::factory()->withTwoFactor()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([\App\Http\Middleware\EnsureTwoFactorEnrolled::class])
            ->get(route('trusted-devices.edit'));

        // If password confirm is enabled, we may get a 302 to password confirm
        if ($response->isRedirect()) {
            $response->assertRedirect(route('password.confirm'));
        } else {
            $response->assertOk();
            $response->assertSee('Perangkat Terpercaya');
        }
    });
});
