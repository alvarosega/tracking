<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginUserAction
{
    public function execute(array $data): array
    {
        $user = User::where('ruta', $data['username'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Credenciales incorrectas.'],
            ]);
        }

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'username' => ['El usuario está inactivo.'],
            ]);
        }

        // Permite sesiones concurrentes sin revocar sincronizaciones pendientes en otros teléfonos,
        // conservando hasta los últimos 5 tokens activos por usuario.
        $token = $user->createToken('auth_token')->plainTextToken;
        $tokensVigentesIds = $user->tokens()->latest('id')->take(5)->pluck('id');
        if ($tokensVigentesIds->isNotEmpty()) {
            $user->tokens()->whereNotIn('id', $tokensVigentesIds)->delete();
        }
        $user->load('role');

        if (empty($user->username)) {
            $user->username = $user->ruta ?? '';
        }

        return [
            'user' => $user,
            'token' => $token,
        ];
    }
}
