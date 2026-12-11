<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ChangePasswordResetRequest;
use App\Http\Requests\Auth\VerifyPasswordResetRequest;
use App\Models\AccountVerificationToken;
use App\Models\PasswordResetToken;
use App\Models\User;
use App\Notifications\AccountVerificationRequested;
use App\Notifications\PasswordResetRequested;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\RefreshTokenRepository;
use Laravel\Passport\TokenRepository;

/**
 * @group Autenticação
 *
 * Login, logout, verificação de conta e recuperação de senha.
 */
class AuthController extends Controller
{
    /**
     * @unauthenticated
     */
    public function sendVerificationEmail(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);
    
        $token = AccountVerificationToken::where('email', $request->input('email'))->first();

        if (!$token) {
            $token = new AccountVerificationToken([
                'email' => $request->input('email'),
                'token' => 0,
            ]);
        }

        $token->token = rand(100000, 999999);
        $token->save();

        $user = User::where('email', $request->input('email'))->first();

        $user->notify(new AccountVerificationRequested($token));
    
        return response()->json([
            'message' => "OK",
        ]);
    }

    /**
     * @unauthenticated
     */
    public function verifyEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'code' => 'required|string|size:6',
        ]);

        $token = AccountVerificationToken::where('email', $request->input('email'))->first();
        if (!$token) {
            return response()->json([
                'message' => 'Sem código de verificação',
            ], 400);
        }

        if ($token->token != $request->input('code')) {
            return response()->json([
                'message' => 'Código de verificação inválido',
            ], 400);
        }

        $user = User::where('email', $request->input('email'))->first();
        $user->email_verified_at = now();
        $user->save();

        return response()->json([
            'message' => "OK",
        ]);
    }

    /**
     * @unauthenticated
     */
    public function passwordResetEmail(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);
    
        $token = PasswordResetToken::where('email', $request->input('email'))->first();

        if (!$token) {
            $token = new PasswordResetToken([
                'email' => $request->input('email'),
                'token' => 0,
                'created_at' => now(),
            ]);
        }

        $token->token = rand(100000, 999999);
        $token->created_at = now();
        $token->save();

        $user = User::where('email', $request->input('email'))->first();

        $user->notify(new PasswordResetRequested($token));
    
        return response()->json([
            'message' => "OK",
        ]);
    }

    /**
     * @unauthenticated
     */
    public function verifyPasswordReset(VerifyPasswordResetRequest $request)
    {
        $message = $this->passwordResetTokenValidation($request->input('email'), $request->input('code'));
        if ($message) {
            return response()->json([
                'message' => $message,
            ], 400);
        }

        return response()->json([
            'message' => "OK",
        ], 200);
    }

    /**
     * @unauthenticated
     */
    public function changePasswordReset(ChangePasswordResetRequest $request)
    {
        $message = $this->passwordResetTokenValidation($request->input('email'), $request->input('code'));
        if ($message) {
            return response()->json([
                'message' => $message,
            ], 400);
        }

        $user = User::where('email', $request->input('email'))->first();
        $user->password = Hash::make($request->input('password'));
        $user->save();

        return response()->json([
            'message' => "OK",
        ], 200);
    }

    /**
     * Preferência de avisos por e-mail
     *
     * Liga ou desliga os avisos por e-mail do usuário logado. O valor atual vem em `GET /me`
     * (`user.email_notifications`). Os e-mails de verificação de conta e de senha são sempre enviados.
     *
     * @authenticated
     * @bodyParam email_notifications boolean required Receber avisos por e-mail. Example: false
     * @response 200 {"email_notifications": false}
     */
    public function updateNotificationPreference(Request $request)
    {
        $data = $request->validate(['email_notifications' => 'required|boolean']);

        $user = $request->user();
        $user->email_notifications = $data['email_notifications'];
        $user->save();

        return response()->json(['email_notifications' => $user->email_notifications]);
    }

    public function me()
    {
        // Única resposta que mostra o e-mail: é o do próprio usuário logado.
        $loggedUser = Auth::user()
            ->load('collectives')
            ->makeVisible(['email', 'email_verified_at', 'email_notifications']);

        return response()->json([
            'user' => $loggedUser,
        ]);
    }

    public function logout()
    {
        $loggedUser = Auth::user();
        $tokenRepository = app(TokenRepository::class);
        $refreshTokenRepository = app(RefreshTokenRepository::class);
        
        $currentToken = $tokenRepository->forUser($loggedUser->id)->first();
        // Revoke an access token
        $tokenRepository->revokeAccessToken($currentToken->id);
        // Revoke all of the token's refresh tokens
        $refreshTokenRepository->revokeRefreshTokensByAccessTokenId($currentToken->id);

        return response()->json([
            'message' => "OK",
        ]);
    }

    private function passwordResetTokenValidation($email, $code)
    {
        $token = PasswordResetToken::where('email', $email)->first();

        if (!$token) {
            return 'Sem código de recuperação';
        }

        if ($token->created_at->diffInMinutes(now()) > 15) {
            return 'Código de recuperação expirado';
        }

        if ($token->token != $code) {
            return 'Código de recuperação inválido';
        }

        return null;
    }
}
