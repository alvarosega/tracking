<?php

declare(strict_types=1);

namespace App\Actions\Api\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginUserAction
{
    /**
     * @param array{username: string, password: string} $data
     * @return array{user: User, token: string}
     */
    public function execute(array $data): array
    {
        $username = trim((string) $data['username']);
        $user = User::where('username', $username)->first();

        if (!$user || !Hash::check($data['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Credenciales incorrectas.'],
            ]);
        }

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'username' => ['El usuario está inactivo.'],
            ]);
        }

        // Permite sesiones concurrentes (ej. pruebas o cambio de teléfono) sin revocar sincronizaciones pendientes,
        // conservando hasta los últimos 5 tokens activos por usuario para evitar acumulación indefinida.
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

