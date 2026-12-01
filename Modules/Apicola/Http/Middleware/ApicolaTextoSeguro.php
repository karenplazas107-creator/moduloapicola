<?php

namespace Modules\Apicola\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Evita que lo escrito en un formulario se interprete como código al mostrarlo. Los signos que
 * sirven para armar código (< > " ' ` \) se cambian por otros que se ven casi igual pero son
 * solo texto. Así "Cera d'abeja" se sigue leyendo bien y no rompe botones ni tablas.
 */
class ApicolaTextoSeguro
{
    private const CAMBIOS = [
        '<' => '‹',
        '>' => '›',
        '"' => '”',
        "'" => '’',
        '`' => '‘',
        '\\' => '/',
    ];

    /** Campos que no se tocan: credenciales y el token de seguridad. */
    private const EXCLUIDOS = ['password', 'password_confirmation', 'email', 'nickname', '_token', '_method'];

    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethodSafe()) {
            $datos = $request->isJson() ? $request->json() : $request->request;
            $datos->replace($this->limpiar($datos->all()));
        }

        return $next($request);
    }

    private function limpiar(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (in_array($clave, self::EXCLUIDOS, true)) {
                continue;
            }
            if (is_array($valor)) {
                $datos[$clave] = $this->limpiar($valor);
            } elseif (is_string($valor)) {
                $datos[$clave] = strtr($valor, self::CAMBIOS);
            }
        }

        return $datos;
    }
}
