<?php

namespace App\Services\Payments;

/** Lecture tolérante des réponses JSON des prestataires (objets parfois enveloppés : {"v1/transaction": {...}}). */
final class Json
{
    /** L'objet « $name » d'une réponse, enveloppé ou non. */
    public static function object(?array $json, string $name): array
    {
        $json ??= [];
        foreach (["v1/$name", $name] as $k) {
            if (isset($json[$k]) && is_array($json[$k])) {
                $v = $json[$k];

                return array_is_list($v) ? (is_array($v[0] ?? null) ? $v[0] : []) : $v;
            }
        }

        return array_is_list($json) ? [] : $json;
    }

    /** La liste d'objets « $name » (pluriel avec s), enveloppée ou non. */
    public static function list(?array $json, string $name): array
    {
        $json ??= [];
        foreach (["v1/{$name}s", "{$name}s", "v1/$name", $name] as $k) {
            if (isset($json[$k]) && is_array($json[$k])) {
                return array_is_list($json[$k]) ? $json[$k] : [$json[$k]];
            }
        }

        return array_is_list($json) ? $json : [];
    }

    /** Message d'erreur lisible d'une réponse HTTP d'échec. */
    public static function error(?array $json, int $status): string
    {
        $json ??= [];
        $msg = $json['message'] ?? $json['response_text'] ?? $json['error'] ?? $json['description'] ?? null;
        if (isset($json['errors']) && is_array($json['errors'])) {
            $msg = trim(($msg ? $msg.' — ' : '').json_encode($json['errors'], JSON_UNESCAPED_UNICODE));
        }

        return mb_substr(is_string($msg) && $msg !== '' ? $msg : 'réponse invalide', 0, 300).' (HTTP '.$status.')';
    }
}
