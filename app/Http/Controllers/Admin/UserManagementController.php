<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Mail\AccountActivationMail;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class UserManagementController extends Controller
{
    /**
     * Display corporate user accounts management index.
     */
    public function userManagementIndex()
    {
        $users = User::orderBy('name', 'asc')->paginate(10)->withQueryString();
        return view('manager.user_management', compact('users'));
    }

    /** Invite a staff or finance user and retain a copyable activation link if email delivery fails. */
    public function invite(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'role' => 'required|in:Staff,Finance',
        ]);

        $email = strtolower(trim($validated['email']));
        if (User::where('email', $email)->exists()) {
            return redirect()->back()->withErrors(['email' => 'An account already exists for this email address.'])->withInput();
        }

        $token = Str::random(64);
        DB::table('pending_registrations')->updateOrInsert(
            ['email' => $email],
            [
                'name' => 'Invited User',
                'bank_name' => '',
                'bank_account_no' => '',
                'bank_account_holder' => null,
                'role' => $validated['role'],
                'activation_token' => $token,
                'created_at' => Carbon::now(),
            ]
        );

        $activationUrl = url('/setup-password/' . $token);
        try {
            $pendingUser = (object) ['name' => 'Invited User', 'email' => $email];
            Mail::to($email)->send(new AccountActivationMail($pendingUser, $activationUrl));
            $message = 'Invitation email sent. The activation link is available below for offline demos.';
        } catch (\Throwable $exception) {
            report($exception);
            $message = 'Email delivery failed. Share the activation link below with the invitee.';
        }

        return redirect()->route('manager.user_management')
            ->with('invitation_status', $message)
            ->with('activation_url', $activationUrl)
            ->with('invited_email', $email);
    }

    /**
     * Toggle active/inactive status of corporate user.
     */
    public function toggleUserStatus(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->user_id === auth()->id()) {
            return redirect()->back()->with('error', 'You cannot deactivate your own account.');
        }

        $oldStatus = $user->is_active;
        $user->is_active = !$user->is_active;
        $user->save();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $user->is_active ? 'Activated User' : 'Deactivated User',
            'model_type' => 'User',
            'model_id' => $user->user_id,
            'old_values' => json_encode(['is_active' => (bool) $oldStatus]),
            'new_values' => json_encode(['is_active' => (bool) $user->is_active]),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'event_category' => 'USER_MANAGEMENT'
        ]);

        return redirect()->back()->with('success', 'User status updated successfully.');
    }
}
