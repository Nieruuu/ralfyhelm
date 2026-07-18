<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VerifyNewEmailController extends Controller
{
    public function __invoke(Request $request, User $user, string $hash): RedirectResponse
    {
        $email = (string) $request->query('email', '');

        abort_unless(hash_equals($hash, sha1($email)), 403);

        $emailTaken = User::query()
            ->where('email', $email)
            ->whereKeyNot($user->id)
            ->exists();

        if ($emailTaken) {
            return redirect()->route(Auth::check() ? 'profile.edit' : 'login')
                ->with('status', 'Email baru sudah digunakan oleh akun lain.');
        }

        $user->forceFill([
            'email' => $email,
            'email_verified_at' => now(),
        ])->save();

        event(new Verified($user));

        return redirect()->route(Auth::check() ? 'profile.edit' : 'login')
            ->with('status', 'Email baru berhasil diverifikasi.');
    }
}
