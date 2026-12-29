<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Publication;
use App\Services\Chariow;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Achat d'une publication sur le guichet Chariow, affiché dans le site. */
class PaymentController extends Controller
{
    public function start(Request $r, Publication $publication, Chariow $chariow)
    {
        abort_unless(Chariow::sells($publication), 404);
        $d = $r->validateWithBag('order', ['first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:80', 'email' => 'required|email:rfc|max:160',
            'country' => ['required', Rule::in(array_keys(Chariow::COUNTRIES))], 'phone' => ['required', 'string', 'max:30', 'regex:/^[\d\s().+-]{6,}$/']],
            ['required' => 'Ce champ est obligatoire.', 'email' => 'Adresse e-mail invalide.', 'max' => 'Texte trop long.', 'in' => 'Choisissez un pays.', 'phone.regex' => 'Numéro de téléphone invalide.']);
        if (filled($r->input('website'))) { // pot de miel
            return redirect()->to($publication->url());
        }
        $order = Order::create(['token' => Str::random(40), 'publication_id' => $publication->id, 'title' => $publication->title, 'amount' => $publication->price, 'currency' => 'XOF', 'phone' => Chariow::phone($d['phone'], $d['country'])] + $d);
        try {
            $step = $chariow->checkout($order, $publication);
        } catch (RuntimeException $e) {
            $order->delete();

            return redirect()->to($publication->url().'#obtenir')->withInput()->with('pay_err', $e->getMessage());
        }
        if ($step === 'already_purchased') {
            $order->delete();

            return redirect()->to($publication->url().'#obtenir')->with('pub_ok', 'Vous avez déjà acheté cette publication avec cette adresse. Retrouvez-la grâce à l’e-mail envoyé par Chariow lors de l’achat.');
        }

        return redirect()->route('payment', $order);
    }

    public function show(Order $order, Seo $seo, Request $r)
    {
        $seo->title($order->paid() ? 'Merci pour votre achat' : 'Paiement')->noindex();
        $r->attributes->set('vox.frames', $order->pending() && $order->embedded); // seule page autorisée à afficher le guichet

        return response()->view('site.payment', ['o' => $order, 'pub' => $order->publication])->header('Cache-Control', 'no-store, private');
    }

    /** Retour du guichet, souvent dans le cadre : on vérifie la vente puis on rend toute la page au site. */
    public function back(Order $order, Chariow $chariow)
    {
        $chariow->sync($order);

        return response()->view('site.payment-back', ['url' => route('payment', $order)])->header('Cache-Control', 'no-store, private');
    }

    public function state(Order $order, Chariow $chariow)
    {
        $chariow->sync($order);

        return response()->json(['status' => $order->status])->header('Cache-Control', 'no-store, private');
    }

    /** Notification signée de Chariow (Pulse). */
    public function webhook(Request $r)
    {
        abort_unless(Chariow::validSignature($r->getContent(), $r->header('x-chariow-signature')), 401);
        $delivery = (string) $r->header('x-pulse-delivery-id');
        $d = json_decode($r->getContent(), true) ?: [];
        $sale = $d['sale'] ?? null;
        if (is_array($sale) && ! ($delivery !== '' && Cache::has('vox.pulse.'.sha1($delivery)))) {
            $o = Order::where('sale_id', (string) ($sale['id'] ?? ''))->first();
            $token = (string) data_get($sale, 'custom_metadata.commande');
            if (! $o && $token !== '' && ! empty($sale['id'])) {
                $o = Order::where('token', $token)->whereNull('sale_id')->first();
                $o?->update(['sale_id' => $sale['id']]);
            }
            $o?->applySale($sale); // vente faite ailleurs que sur le site : rien à suivre ici
        }
        if ($delivery !== '') {
            Cache::put('vox.pulse.'.sha1($delivery), 1, 86400);
        }

        return response()->json(['ok' => true]);
    }
}
