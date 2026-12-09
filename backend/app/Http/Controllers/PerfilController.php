<?php

namespace App\Http\Controllers;

use App\Rules\ContrasenaSegura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * B11: acciones del propio usuario sobre su cuenta (no requieren gestionar_usuarios).
 * Solo modifican al usuario autenticado; nunca a otro.
 */
class PerfilController extends Controller
{
    /** Cambio de contraseña: exige la actual y cierra las demás sesiones abiertas. */
    public function contrasena(Request $request)
    {
        $datos = $request->validate([
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', new ContrasenaSegura],
        ], [
            'password_actual.required' => 'Escribe tu contraseña actual.',
            'password.required' => 'Escribe la contraseña nueva.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña nueva.',
        ]);

        $user = $request->user();

        if (! Hash::check($datos['password_actual'], $user->password)) {
            throw ValidationException::withMessages(['password_actual' => 'La contraseña actual no es correcta.']);
        }

        if (Hash::check($datos['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña nueva debe ser distinta de la actual.']);
        }

        $user->update(['password' => $datos['password']]);

        // Por seguridad se cierran las otras sesiones; la actual sigue abierta.
        $actual = $user->currentAccessToken();
        $user->tokens()->when($actual?->id, fn ($q, $id) => $q->where('id', '!=', $id))->delete();

        return response()->json(['message' => 'Contraseña actualizada. Se cerraron tus otras sesiones.']);
    }

    /** Registrar o actualizar el rostro para iniciar sesión sin código OTP. */
    public function rostro(Request $request)
    {
        $datos = $request->validate([
            'descriptor' => ['required', 'array', 'size:128'],
            'descriptor.*' => ['required', 'numeric', 'between:-5,5'],
            'foto' => ['required', 'string', 'max:700000', 'regex:/^data:image\/(jpeg|png);base64,[A-Za-z0-9+\/=]+$/'],
        ], [
            'descriptor.required' => 'No se pudo leer el rostro. Intenta de nuevo.',
            'descriptor.size' => 'No se pudo leer el rostro correctamente. Intenta de nuevo.',
            'foto.required' => 'Falta la foto del rostro. Intenta de nuevo.',
            'foto.max' => 'La foto es demasiado grande. Intenta de nuevo con menos luz de fondo.',
            'foto.regex' => 'La foto no tiene un formato válido (JPG o PNG).',
        ]);

        $user = $request->user();
        $teniaRostro = is_array($user->face_descriptor) && count($user->face_descriptor) === 128;

        $user->update([
            'face_descriptor' => array_map('floatval', $datos['descriptor']),
            'face_photo' => $datos['foto'],
        ]);

        return response()->json([
            'message' => $teniaRostro ? 'Rostro actualizado.' : 'Rostro registrado. Ya puedes iniciar sesión con tu rostro.',
            'tiene_rostro' => true,
            'face_photo' => $user->face_photo,
        ]);
    }
}
