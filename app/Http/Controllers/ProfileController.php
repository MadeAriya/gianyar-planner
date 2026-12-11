<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->update([
            'nama' => $validated['nama'],
            'no_hp' => $validated['no_hp'],
        ]);

        AuditLog::record($user->id, 'update_profile', 'User', $user->id, [
            'changed' => array_values(array_diff(array_keys($user->getChanges()), ['updated_at'])),
        ]);

        $request->session()->put('user', $user->fresh()->toArray());

        return redirect()->route('profile.edit')->with('success', 'Profil berhasil diperbarui. Nomor kontak terbaru akan dipakai pada pesanan berikutnya.');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Cast `password` => `hashed` pada model User akan meng-hash nilai ini.
        $user->update(['password' => $request->validated('password')]);

        AuditLog::record($user->id, 'update_password', 'User', $user->id);

        return redirect()->route('profile.edit')->with('success', 'Kata sandi berhasil diperbarui.');
    }
}
