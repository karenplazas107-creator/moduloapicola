<?php

namespace Modules\Apicola\Entities;

/**
 * Responsable de lo que se registra en el módulo: siempre es la cuenta que está trabajando,
 * nadie lo elige a mano.
 */
class Responsable
{
    /** Nombre de la cuenta que tiene la sesión abierta. */
    public static function delUsuario(): string
    {
        $user = auth()->user();
        if (!$user) {
            return 'Usuario del sistema';
        }

        $nombre = $user->person
            ? trim($user->person->first_name . ' ' . $user->person->first_last_name)
            : '';

        return $nombre !== '' ? $nombre : (trim((string) $user->nickname) ?: 'Usuario del sistema');
    }
}
