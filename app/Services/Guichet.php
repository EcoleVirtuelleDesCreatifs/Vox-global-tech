<?php

namespace App\Services;

use App\Models\Publication;
use Illuminate\Support\Facades\Storage;

/** Choisit le guichet d'une publication : XPaye d'abord, sinon Chariow, sinon le formulaire de commande. */
class Guichet
{
    public static function for(Publication $p): ?string
    {
        if ($p->price <= 0) {
            return null;
        }
        // En mode test, seule l'équipe connectée voit le guichet : un lecteur ne doit pas obtenir le livre sans payer
        if (XPaye::ready() && self::deliverable($p) && (! XPaye::testMode() || auth()->user()?->active)) {
            return 'xpaye';
        }

        return Chariow::sells($p) ? 'chariow' : null;
    }

    /** Vendre un fichier suppose de l'avoir : sinon le lecteur paierait sans rien recevoir. */
    public static function deliverable(Publication $p): bool
    {
        return $p->delivery === 'imprime' || ($p->file_path && Storage::disk('local')->exists($p->file_path));
    }
}
