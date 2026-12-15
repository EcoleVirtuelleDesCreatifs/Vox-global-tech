<?php

namespace App\Support;

/** Mots de passe publiés par erreur (ancien README du dépôt GitHub) : refusés partout, même s'ils sont encore en base. */
class LeakedPassword
{
    protected const SHA256 = ['6f553e5e3bc7b6ed77dee0715f473aa9ae7ecf10f62ae01e8237e76c4b3de821'];

    public static function is(?string $password): bool
    {
        return $password !== null && in_array(hash('sha256', $password), self::SHA256, true);
    }

    /** Règle de validation pour un nouveau mot de passe. */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && self::is($value)) {
                $fail('Ce mot de passe a été publié sur Internet : choisissez-en un autre.');
            }
        };
    }
}
