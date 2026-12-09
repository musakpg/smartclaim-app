<?php

namespace App\Http\Controllers;

use App\Mail\PasswordResetSuccessMail;
use App\Mail\ResetPasswordMail;
use App\Models\User;
use App\Services\EmailDeliveryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Render the secure login form authentication view interface.
     */
    public function showLogin()
    {
        // If the user session is already authenticated, redirect them automatically based on role matrix
        if (Auth::check()) {
            $user = Auth::user();
            $normalizedRole = strtolower(trim($user->role ?? ''));

            if ($normalizedRole === 'manager') {
                return redirect()->route('manager.dashboard');
            } elseif ($normalizedRole === 'finance' || $normalizedRole === 'fin') {
                return redirect()->route('finance.dashboard');
            }
            
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    /**
     * Process authentication credentials and handle institutional routing handshakes.
     * Hardened with dynamic role parsing for Staff vs Finance Auditor vs Executive Manager routing.
     */
    public function processLogin(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email|string',
            'password' => 'required|string',
        ]);

        // Official Laravel authentication mechanism integrated with Bcrypt hashing
        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            // Check if user account is deactivated
            if (isset($user->is_active) && !$user->is_active) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('account_inactive', true);
            }

            $request->session()->regenerate();

            $normalizedRole = strtolower(trim($user->role ?? ''));
            $defaultDashboard = match ($normalizedRole) {
                'manager' => route('manager.dashboard'),
                'finance', 'fin' => route('finance.dashboard'),
                default => route('dashboard'),
            };
            $redirectTarget = $this->safePostLoginTarget($request, $defaultDashboard);

            // TIER 1 EXECUTIVE GATEWAY: Redirects authenticated users matching the Manager role pattern
            if ($normalizedRole === 'manager') {
                return redirect()->to($redirectTarget)
                    ->with('success', 'Executive management session initialized. Welcome back, Manager!');
            }

            // TIER 2 FINANCE GATEWAY: Matches shortened or standard role mappings for Finance accounts
            if ($normalizedRole === 'finance' || $normalizedRole === 'fin') {
                return redirect()->to($redirectTarget)
                    ->with('success', 'Finance portal active. Welcome back, Auditor Officer!');
            }

            // Default fallback routing handler for standard Aero Art staff accounts
            return redirect()->to($redirectTarget)
                ->with('success', 'Authentication handshake verified. Welcome back, ' . $user->name . '!');
        }

        // Authentication failure routine boundary
        return redirect()->back()
            ->withInput($request->only('email'))
            ->withErrors([
                'loginError' => 'SECURITY REJECTION: Invalid email or password combination details found.',
            ]);
    }

    /**
     * Public self-registration is disabled; accounts are provisioned by Managers.
     */
    public function showRegister()
    {
        abort(404);
    }

    /**
     * Keep old route targets closed if called directly.
     */
    public function processRegister(Request $request)
    {
        abort(404);
    }

    /**
     * Display the setup form for a Manager invitation.
     */
    public function showSetupPassword($token)
    {
        $pending = DB::table('pending_registrations')->where('activation_token', $token)->first();

        if (!$pending) {
            return redirect()->route('login')->withErrors([
                'loginError' => 'This invitation link is invalid or has already been used. Please ask your Manager for a new invitation.',
            ]);
        }

        // Invitation links remain usable for one day to support delayed email and demo handoff.
        if (Carbon::parse($pending->created_at)->addHours(24)->isPast()) {
            DB::table('pending_registrations')->where('activation_token', $token)->delete();
            return redirect()->route('login')->withErrors([
                'loginError' => 'Your invitation link has expired. Please ask your Manager to send a new invitation.',
            ]);
        }

        $user = (object)[
            'name'  => $pending->name,
            'email' => $pending->email,
            'role' => $pending->role ?? 'Staff',
        ];

        return view('auth.setup-password', compact('user', 'token'));
    }

    /**
     * Process password setup from the activation link.
     * Inserts the verified record into the official users table and activates the account.
     */
    public function processSetupPassword(Request $request, $token)
    {
        $pending = DB::table('pending_registrations')->where('activation_token', $token)->first();

        if (!$pending || Carbon::parse($pending->created_at)->addHours(24)->isPast()) {
            if ($pending) {
                DB::table('pending_registrations')->where('activation_token', $token)->delete();
            }
            return redirect()->route('login')->withErrors([
                'loginError' => 'Your invitation link is invalid or has expired. Please ask your Manager to send a new invitation.',
            ]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // NOW insert the user into the real users table with chosen password and role=Staff
        $user = User::create([
            'name'                => trim($request->input('name')),
            'email'               => $pending->email,
            'password'            => Hash::make($request->password),
            'role'                => in_array($pending->role ?? 'Staff', ['Staff', 'Finance'], true) ? $pending->role : 'Staff',
            'is_active'           => true,
            'bank_name'           => $pending->bank_name,
            'bank_account_no'     => $pending->bank_account_no,
            'bank_account_holder' => $pending->bank_account_holder ?: $pending->name,
        ]);

        // Delete from pending registrations queue
        DB::table('pending_registrations')->where('activation_token', $token)->delete();

        // Dispatch official Account Activated confirmation email to user's inbox
        try {
            \App\Services\EmailDeliveryService::sendMailable(
                $user->email,
                new \App\Mail\AccountActivatedConfirmationMail($user, url('/'))
            );
        } catch (\Throwable $e) {
            Log::warning("Failed to dispatch account activated confirmation email to {$user->email}: " . $e->getMessage());
        }

        Log::info("SmartClaim: User {$user->email} successfully activated their account and created password.");

        return redirect()->route('login')->with('success', 'Your account has been successfully activated and password configured! You may now log in.');
    }

    /**
     * Render the forgot password request view.
     */
    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    /**
     * Process forgot password request and send reset link email.
     */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|string',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if ($user) {
            $token = Str::random(64);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token'      => $token,
                    'created_at' => Carbon::now(),
                ]
            );

            $resetUrl = url('/reset-password/' . $token . '?email=' . urlencode($email));

            Log::info("SmartClaim: Password reset requested for {$email}.");

            $mailable = new ResetPasswordMail($user, $resetUrl);
            \App\Services\EmailDeliveryService::sendMailable($user->email, $mailable);
        }

        return redirect()->back()->with('status', 'If your email is registered in our system, a password reset link has been dispatched to your inbox.');
    }

    /**
     * Render the reset password form view from email link.
     */
    public function showResetPassword(Request $request, $token)
    {
        $email = $request->query('email');

        $record = DB::table('password_reset_tokens')->where('token', $token)->first();

        if (!$record) {
            return redirect()->route('password.request')->withErrors([
                'email' => 'This password reset link is invalid or has already been used. Please request a new one.',
            ]);
        }

        // Check if token has expired (valid for 60 minutes)
        if (Carbon::parse($record->created_at)->addMinutes(60)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $record->email)->delete();
            return redirect()->route('password.request')->withErrors([
                'email' => 'This password reset link has expired. Please request a new one.',
            ]);
        }

        $email = $record->email;

        return view('auth.reset-password', compact('token', 'email'));
    }

    /**
     * Process password reset form submission.
     */
    public function processResetPassword(Request $request)
    {
        $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email|exists:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $email = strtolower(trim($request->email));
        $record = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->where('token', $request->token)
            ->first();

        if (!$record || Carbon::parse($record->created_at)->addMinutes(60)->isPast()) {
            return redirect()->route('password.request')->withErrors([
                'email' => 'The password reset token is invalid or has expired. Please request a new link.',
            ]);
        }

        $user = User::where('email', $email)->first();
        if ($user) {
            $user->password = Hash::make($request->password);
            $user->save();

            DB::table('password_reset_tokens')->where('email', $email)->delete();

            // Clear any lingering session to ensure clean login handshake with success flash
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Log::info("SmartClaim: User {$email} successfully reset their password.");

            // Dispatch security confirmation email to user's registered Gmail
            try {
                EmailDeliveryService::sendMailable($user->email, new PasswordResetSuccessMail($user));
            } catch (\Throwable $e) {
                Log::warning("Failed to dispatch password reset confirmation email to {$email}: " . $e->getMessage());
            }

            return redirect()->route('login')->with('success', 'Your password has been reset successfully! You can now log in with your new password.');
        }

        return redirect()->route('login')->withErrors([
            'loginError' => 'Unable to locate user account for password reset.',
        ]);
    }

    /**
     * Terminate the active authenticated session context safely (Sign Out).
     */
    public function logout(Request $request)
    {
        // Clear corporate user state from authentication guard memory context
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Session terminated successfully. Securely logged out.');
    }

    /**
     * Consume Laravel's intended URL only when it is a same-host HTML page.
     * API endpoints must never become the post-login destination.
     */
    private function safePostLoginTarget(Request $request, string $fallback): string
    {
        $intended = $request->session()->pull('url.intended');
        if (!is_string($intended) || trim($intended) === '') {
            return $fallback;
        }

        $parts = parse_url($intended);
        if ($parts === false) {
            return $fallback;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host !== '' && $host !== strtolower($request->getHost())) {
            return $fallback;
        }

        $path = strtolower((string) ($parts['path'] ?? ''));
        if ($path === '' || $path === '/api' || str_starts_with($path, '/api/')) {
            return $fallback;
        }

        return $intended;
    }
}
