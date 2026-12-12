<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Leader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $leader = Leader::where('username', $request->username)
            ->where('is_active', true)
            ->first();

        if (! $leader || ! Hash::check($request->password, $leader->password)) {
            throw ValidationException::withMessages([
                'username' => ['The provided credentials are incorrect.'],
            ]);
        }

        // For the Oversight page's "never signed in". Quietly: not an edit.
        $leader->forceFill(['last_login_at' => now()])->saveQuietly();

        $token = $leader->createToken('api-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'leader' => $this->withRoles($leader),
            'token' => $token,
        ]);
    }

    /**
     * The signed-in leader again, in the same shape as login. The app keeps
     * what login gave it, so without this a group renamed, moved or deleted
     * after someone signed in stayed on their phone as it was, and a role
     * given to them later never appeared until they signed out and back in.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'leader' => $this->withRoles($request->user()),
        ]);
    }

    private function withRoles(Leader $leader): Leader
    {
        return $leader->load('member', 'leaderRoles.roleDefinition', 'leaderRoles.group.groupType');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'message' => 'Logged out']);
    }
}
