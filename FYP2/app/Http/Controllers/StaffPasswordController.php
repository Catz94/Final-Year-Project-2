<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class StaffPasswordController extends Controller
{
    public function requestForm(Request $request): View
    {
        $role = in_array($request->query('role'), ['doctor', 'admin'], true)
            ? $request->query('role')
            : 'doctor';

        return view('staffPasswordRequest', compact('role'));
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'in:doctor,admin'],
            'email' => ['required', 'email', 'max:100'],
        ]);

        $table = $validated['role'] === 'doctor' ? 'doctor' : 'admin';
        $email = trim($validated['email']);
        $accountExists = DB::table($table)->where('email', $email)->exists();

        if ($accountExists) {
            $token = Str::random(64);
            DB::table('staff_password_reset_tokens')->updateOrInsert(
                ['email' => $email, 'role' => $validated['role']],
                ['tokenHash' => hash('sha256', $token), 'created_at' => now()],
            );

            $resetUrl = route('staff.password.reset.form', [
                'token' => $token,
                'email' => $email,
                'role' => $validated['role'],
            ]);

            try {
                Mail::raw(
                    "A password reset was requested for your SmartHealth staff account.\n\n"
                    . "Open this one-time link within 60 minutes to choose a new password:\n{$resetUrl}\n\n"
                    . "If you did not request this, you can ignore this email.",
                    function ($message) use ($email): void {
                        $message->to($email)->subject('SmartHealth staff password reset');
                    }
                );
            } catch (Throwable $exception) {
                DB::table('staff_password_reset_tokens')->where('email', $email)
                    ->where('role', $validated['role'])->delete();
                Log::error('Staff password reset email could not be sent.', [
                    'role' => $validated['role'],
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return back()->with('status', 'If the staff account matches that email, password reset instructions have been sent.');
    }

    public function resetForm(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:100'],
            'role' => ['required', 'in:doctor,admin'],
        ]);

        if (! $this->findValidReset($validated['email'], $validated['role'], $validated['token'])) {
            return redirect()->route('staff.password.request')
                ->withErrors(['email' => 'This reset link is invalid or has expired. Request a new one.']);
        }

        return view('staffPasswordReset', $validated);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:100'],
            'role' => ['required', 'in:doctor,admin'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        if (! $this->findValidReset($validated['email'], $validated['role'], $validated['token'])) {
            return redirect()->route('staff.password.request')
                ->withErrors(['email' => 'This reset link is invalid or has expired. Request a new one.']);
        }

        $table = $validated['role'] === 'doctor' ? 'doctor' : 'admin';
        $passwordColumn = $validated['role'] === 'doctor' ? 'doctorPassword' : 'adminPassword';
        DB::table($table)->where('email', $validated['email'])->update([
            $passwordColumn => Hash::make($validated['password']),
        ]);
        DB::table('staff_password_reset_tokens')->where('email', $validated['email'])
            ->where('role', $validated['role'])->delete();

        return redirect()->route('staff-login')
            ->with('status', 'Password updated. You can now sign in with your new password.');
    }

    private function findValidReset(string $email, string $role, string $token): ?object
    {
        $record = DB::table('staff_password_reset_tokens')
            ->where('email', $email)
            ->where('role', $role)
            ->first();

        if (! $record || Carbon::parse($record->created_at)->addMinutes(60)->isPast()) {
            return null;
        }

        return hash_equals($record->tokenHash, hash('sha256', $token)) ? $record : null;
    }
}
