<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Agents\Actions\RegisterAgentAction;
use App\Domain\Customers\Actions\RegisterCustomerAction;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use App\Domain\Identity\Services\OtpService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function registerCustomer(Request $request, RegisterCustomerAction $action): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'preferred_language' => ['nullable', 'in:sw,en'],
        ]);

        $result = $action->execute($validated);
        $token = $result['user']->createToken('mobile-app')->plainTextToken;

        return response()->json([
            'message' => 'Customer registered successfully. Please verify your phone number.',
            'token' => $token,
            'user' => $this->formatUser($result['user']),
            'customer' => [
                'uuid' => $result['customer']->uuid,
                'customer_code' => $result['customer']->customer_code,
            ],
            'otp_preview' => $result['otp'],
        ], 201);
    }

    public function registerAgent(Request $request, RegisterAgentAction $action): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'business_name' => ['required', 'string', 'max:150'],
            'tin_number' => ['nullable', 'string', 'max:50'],
            'nida_number' => ['nullable', 'string', 'max:50'],
            'region' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'ward' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $action->execute($validated);
        $token = $result['user']->createToken('mobile-app')->plainTextToken;

        return response()->json([
            'message' => 'Agent application submitted. Pending administrator approval.',
            'token' => $token,
            'user' => $this->formatUser($result['user']),
            'agent' => [
                'uuid' => $result['agent']->uuid,
                'agent_code' => $result['agent']->agent_code,
                'status' => $result['agent']->status->value,
            ],
            'otp_preview' => $result['otp'],
        ], 201);
    }

    public function login(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('phone', $validated['phone'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid phone number or password.',
            ], 401);
        }

        if ($user->status === UserStatus::Suspended) {
            return response()->json([
                'message' => 'Account is suspended. Please contact SmartCharge support.',
            ], 403);
        }

        $user->update(['last_login_at' => now()]);
        $token = $user->createToken($validated['device_name'] ?? 'mobile-app')->plainTextToken;

        $auditLogger->log(
            event: 'user.logged_in',
            actor: $user,
            auditable: $user,
            request: $request,
        );

        return response()->json([
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    public function sendOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'purpose' => ['nullable', 'in:phone_verification,password_reset'],
        ]);

        $user = User::where('phone', $validated['phone'])->first();
        $otp = $otpService->generate(
            $validated['phone'],
            $validated['purpose'] ?? 'phone_verification',
            $user,
        );

        return response()->json([
            'message' => 'Verification code sent.',
            'otp_preview' => app()->environment('local', 'testing') ? $otp : null,
        ]);
    }

    public function verifyOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'size:6'],
            'purpose' => ['nullable', 'in:phone_verification,password_reset'],
        ]);

        $verified = $otpService->verify(
            $validated['phone'],
            $validated['code'],
            $validated['purpose'] ?? 'phone_verification',
        );

        if (! $verified) {
            return response()->json([
                'message' => 'Invalid or expired verification code.',
            ], 422);
        }

        return response()->json([
            'message' => 'Phone number verified successfully.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $extra = [];

        if ($user->user_type->value === 'agent' && $user->agent) {
            $extra['agent'] = [
                'uuid'         => $user->agent->uuid,
                'agent_code'   => $user->agent->agent_code,
                'business_name'=> $user->agent->business_name,
                'status'       => $user->agent->status->value,
                'can_operate'  => $user->agent->canOperateDevices(),
            ];
        }

        if ($user->user_type->value === 'customer' && $user->customer) {
            $extra['customer'] = [
                'uuid'          => $user->customer->uuid,
                'customer_code' => $user->customer->customer_code,
            ];
        }

        return response()->json(array_merge(['user' => $this->formatUser($user)], $extra));
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'  => ['sometimes', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', 'unique:users,email,' . $request->user()->id],
        ]);

        $request->user()->update($validated);

        return response()->json([
            'message' => 'Profile updated.',
            'user'    => $this->formatUser($request->user()->fresh()),
        ]);
    }

    public function resetPassword(Request $request, OtpService $otpService): JsonResponse
    {
        $validated = $request->validate([
            'phone'                 => ['required', 'string', 'max:20'],
            'code'                  => ['required', 'string', 'size:6'],
            'password'              => ['required', 'confirmed', Password::min(8)],
        ]);

        $verified = $otpService->verify($validated['phone'], $validated['code'], 'password_reset');
        if (! $verified) {
            return response()->json(['message' => 'Invalid or expired verification code.'], 422);
        }

        $user = User::where('phone', $validated['phone'])->first();
        if (! $user) {
            return response()->json(['message' => 'No account found with this phone number.'], 404);
        }

        $user->update(['password' => $validated['password']]);

        // Revoke all existing tokens after password reset
        $user->tokens()->delete();

        return response()->json(['message' => 'Password reset successfully. Please log in again.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    private function formatUser(User $user): array
    {
        return [
            'uuid' => $user->uuid,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'user_type' => $user->user_type->value,
            'status' => $user->status->value,
            'phone_verified' => $user->phone_verified_at !== null,
        ];
    }
}
