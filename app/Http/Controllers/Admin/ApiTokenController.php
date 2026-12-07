<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;

class ApiTokenController extends Controller
{
    /**
     * Role names allowed to manage API tokens
     */
    const ALLOWED_ROLES = ['admin', 'staff', 'college-admin', 'super-admin', 'accountant'];

    public function index()
    {
        // Get all users who can have API tokens
        $existingRoles = Role::whereIn('name', self::ALLOWED_ROLES)->pluck('name')->toArray();

        if (empty($existingRoles)) {
            $users = collect();
        } else {
            $users = User::role($existingRoles)->orderBy('name')->get();
        }

        // Get all existing tokens with their associated users
        $tokens = PersonalAccessToken::with('tokenable')->latest()->get();
        $expiredCount = $tokens->filter(fn ($t) => $t->expires_at && $t->expires_at->isPast())->count();

        return view('admin.api_tokens.index', compact('users', 'tokens', 'expiredCount'));
    }

    /**
     * Store a newly created API token.
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'token_name' => 'required|string|max:255|unique:personal_access_tokens,name',
            'abilities' => 'nullable|array',
            'abilities.*' => 'string|max:64',
            'expires_at' => 'nullable|date|after:now',
        ]);

        $user = User::findOrFail($request->user_id);

        // Check if user has appropriate role
        if (! $user->hasAnyRole(self::ALLOWED_ROLES)) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected user does not have permission to create API tokens.']);
        }

        // Create token with abilities and expiration
        $abilities = $request->abilities ?: ['*'];
        $token = $user->createToken(
            $request->token_name,
            $abilities,
            $request->expires_at ? now()->parse($request->expires_at)->endOfDay() : null
        );

        // Flash the plain text token to session (only shown once for security)
        return redirect()->route('admin.api-tokens.index')
            ->with('success', 'New API token generated successfully!')
            ->with('token', $token->plainTextToken)
            ->with('token_name', $request->token_name);
    }

    /**
     * Update the specified API token.
     */
    public function update(Request $request, PersonalAccessToken $token)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:personal_access_tokens,name,'.$token->id,
            'abilities' => 'nullable|array',
            'abilities.*' => 'string|max:64',
            'expires_at' => 'nullable|date|after:now',
        ]);

        $token->update([
            'name' => $request->name,
            'abilities' => $request->abilities ?: ['*'],
            'expires_at' => $request->expires_at ? now()->parse($request->expires_at)->endOfDay() : null,
        ]);

        return redirect()->route('admin.api-tokens.index')
            ->with('success', 'API token updated successfully.');
    }

    /**
     * Remove the specified API token from storage.
     */
    public function destroy($tokenId)
    {
        try {
            $token = PersonalAccessToken::findOrFail($tokenId);
            $tokenName = $token->name;
            $userName = $token->tokenable->name ?? 'Unknown User';

            $token->delete();

            return redirect()->route('admin.api-tokens.index')
                ->with('success', "API token '{$tokenName}' for {$userName} has been revoked successfully.");
        } catch (\Exception $e) {
            return redirect()->route('admin.api-tokens.index')
                ->with('error', 'Failed to revoke API token. Please try again.');
        }
    }

    /**
     * Revoke all tokens for a specific user.
     */
    public function revokeUserTokens(User $user)
    {
        $tokenCount = $user->tokens()->count();
        $user->tokens()->delete();

        return redirect()->route('admin.api-tokens.index')
            ->with('success', "All {$tokenCount} API tokens for {$user->name} have been revoked.");
    }

    /**
     * Get token usage statistics.
     */
    public function usage()
    {
        $tokens = PersonalAccessToken::with('tokenable')->latest()->paginate(50);

        $stats = [
            'totalTokens' => PersonalAccessToken::count(),
            'activeTokens' => PersonalAccessToken::where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })->count(),
            'expiredTokens' => PersonalAccessToken::where('expires_at', '<', now())->count(),
            'recentlyUsedTokens' => PersonalAccessToken::where('last_used_at', '>=', now()->subDays(7))->count(),
        ];

        return view('admin.api_tokens.usage', array_merge($stats, ['tokens' => $tokens]));
    }

    /**
     * Export all tokens to CSV.
     */
    public function export()
    {
        $tokens = PersonalAccessToken::with('tokenable')->latest()->get();
        $filename = 'api_tokens_export_'.date('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($tokens) {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['ID', 'Token Name', 'User', 'User Email', 'Abilities', 'Last Used At', 'Expires At', 'Created At']);

            foreach ($tokens as $token) {
                fputcsv($handle, [
                    $token->id,
                    $token->name,
                    $token->tokenable->name ?? 'N/A',
                    $token->tokenable->email ?? 'N/A',
                    implode(', ', $token->abilities ?? []),
                    $token->last_used_at ? $token->last_used_at->toDateTimeString() : 'Never',
                    $token->expires_at ? $token->expires_at->toDateTimeString() : 'Never',
                    $token->created_at?->toDateTimeString() ?? 'N/A',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Clean up expired tokens.
     */
    public function cleanupExpired()
    {
        $expiredCount = PersonalAccessToken::where('expires_at', '<', now())->count();
        PersonalAccessToken::where('expires_at', '<', now())->delete();

        return redirect()->route('admin.api-tokens.index')
            ->with('success', "Cleaned up {$expiredCount} expired API tokens.");
    }

    /**
     * Regenerate an existing token (creates new token and deletes old one).
     */
    public function regenerate(PersonalAccessToken $token)
    {
        $user = $token->tokenable;
        if (! $user || ! method_exists($user, 'createToken')) {
            return redirect()->route('admin.api-tokens.index')
                ->with('error', 'Cannot regenerate token: owning user no longer exists.');
        }

        $name = $token->name;
        $abilities = $token->abilities ?? ['*'];
        $expiresAt = $token->expires_at;

        // Delete the old token
        $token->delete();

        // Create a new token with the same properties
        $newToken = $user->createToken($name, $abilities, $expiresAt);

        return redirect()->route('admin.api-tokens.index')
            ->with('success', 'API token regenerated successfully!')
            ->with('token', $newToken->plainTextToken)
            ->with('token_name', $name);
    }

    /**
     * Bulk actions on tokens.
     */
    public function bulkAction(Request $request)
    {
        $request->validate([
            'action' => 'required|in:delete,revoke',
            'token_ids' => 'required|array',
            'token_ids.*' => 'exists:personal_access_tokens,id',
        ]);

        $tokens = PersonalAccessToken::whereIn('id', $request->token_ids);
        $count = $tokens->count();

        switch ($request->action) {
            case 'delete':
            case 'revoke':
                $tokens->delete();
                $message = "Successfully revoked {$count} API tokens.";
                break;
            default:
                $message = 'Unknown action.';
        }

        return redirect()->route('admin.api-tokens.index')
            ->with('success', $message);
    }

    /**
     * Test an API token to see if it's working.
     */
    public function test(PersonalAccessToken $token)
    {
        $isValid = ! $token->expires_at || $token->expires_at->isFuture();

        $testResults = [
            'token_name' => $token->name,
            'user' => $token->tokenable?->name ?? 'Unknown',
            'is_valid' => $isValid,
            'last_used' => $token->last_used_at,
            'expires_at' => $token->expires_at,
            'abilities' => $token->abilities ?? [],
        ];

        return response()->json($testResults);
    }
}
