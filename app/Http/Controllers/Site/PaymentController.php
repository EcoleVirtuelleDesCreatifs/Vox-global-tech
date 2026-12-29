<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Publication;
use App\Services\Chariow;
use App\Services\Guichet;
use App\Services\XPaye;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Achat d'une publication sur le guichet XPaye ou Chariow. */
class PaymentController extends Controller
{
    public function start(Request $r, Publication $publication, Chariow $chariow, XPaye $xpaye)
    {
        abort_unless($by = Guichet::for($publication), 404);
        $print = $by === 'xpaye' && ($publication->delivery === 'imprime' || ($publication->delivery === 'choix' && $r->input('format') === 'imprime'));
        $d = $r->validateWithBag('order', ['first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:80', 'email' => 'required|email:rfc|max:160',
            'country' => ['required', Rule::in(array_keys(Chariow::COUNTRIES))], 'phone' => ['required', 'string', 'max:30', 'regex:/^[\d\s().+-]{6,}$/']] + ($print ? ['address' => 'required|string|max:300'] : []),
            ['required' => 'Ce champ est obligatoire.', 'email' => 'Adresse e-mail invalide.', 'max' => 'Texte trop long.', 'in' => 'Choisissez un pays.', 'phone.regex' => 'Numéro de téléphone invalide.']);
        if (filled($r->input('website'))) { // pot de miel
            return redirect()->to($publication->url());
        }
        $extra = $by === 'xpaye' ? ['provider' => 'xpaye', 'test' => XPaye::testMode(), 'format' => $print ? 'imprime' : 'fichier'] : [];
        $order = Order::create($extra + ['token' => Str::random(40), 'publication_id' => $publication->id, 'title' => $publication->title, 'amount' => $publication->price, 'currency' => 'XOF', 'phone' => Chariow::phone($d['phone'], $d['country'])] + $d);
        try {
            $step = $by === 'xpaye' ? $xpaye->checkout($order, $publication) : $chariow->checkout($order, $publication);
        } catch (RuntimeException $e) {
            $order->delete();

            return redirect()->to($publication->url().'#obtenir')->withInput()->with('pay_err', $e->getMessage());
        }
        if ($step === 'already_purchased') {
            $order->delete();

            return redirect()->to($publication->url().'#obtenir')->with('pub_ok', 'Vous avez déjà acheté cette publication avec cette adresse. Retrouvez-la grâce à l’e-mail envoyé par Chariow lors de l’achat.');
        }

        return redirect()->route('payment', $order)->with('pay_go', $by === 'xpaye');
    }

    public function show(Order $order, Seo $seo, Request $r)
    {
        $seo->title($order->paid() ? 'Merci pour votre achat' : 'Paiement')->noindex();
        $r->attributes->set('vox.frames', $order->pending() && $order->embedded); // seule page autorisée à afficher le guichet

        return response()->view('site.payment', ['o' => $order, 'pub' => $order->publication])->header('Cache-Control', 'no-store, private');
    }

    /** Retour du guichet, souvent dans le cadre : on vérifie la vente puis on rend toute la page au site. */
    public function back(Order $order)
    {
        $order->sync();
        session()->flash('pay_back', true);

        return response()->view('site.payment-back', ['url' => route('payment', $order)])->header('Cache-Control', 'no-store, private');
    }

    public function state(Order $order)
    {
        $order->sync();

        return response()->json(['status' => $order->status])->header('Cache-Control', 'no-store, private');
    }

    /** Fichier acheté : réservé au client qui a payé, avec un nombre de téléchargements limité. */
    public function file(Order $order)
    {
        abort_unless($order->paid() && $order->hasFile(), 404);
        if (! $path = $order->filePath()) {
            report(new RuntimeException('Fichier introuvable pour la commande payée VTG-'.$order->id.'.'));

            return redirect()->route('payment', $order)->with('pay_err', 'Le fichier est momentanément indisponible. Écrivez-nous : votre achat est bien enregistré.');
        }
        if (! Order::whereKey($order->id)->where('downloads', '<', Order::MAX_DOWNLOADS)->increment('downloads')) {
            return redirect()->route('payment', $order)->with('pay_err', 'Ce lien a atteint sa limite de téléchargements. Écrivez-nous pour en recevoir un nouveau.');
        }

        return Storage::disk('local')->download($path, $order->publication->slug.'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    /** Notification signée de XPaye. Elle sert de signal : l'état est toujours relu chez XPaye. */
    public function xpaye(Request $r)
    {
        abort_unless(XPaye::validSignature($r->getContent(), $r->header('Xpaye-Signature')), 401);
        $object = (array) data_get(json_decode($r->getContent(), true), 'data.object', []);
        $ids = array_filter([$object['id'] ?? null, $object['payment'] ?? null, $object['payment_id'] ?? null], 'is_string'); // un remboursement cite son paiement
        $order = $ids ? Order::where('provider', 'xpaye')->whereIn('sale_id', $ids)->first() : null;
        if ($order && ! $order->sync(true)) {
            return response()->json(['ok' => false], 503); // XPaye renverra la notification
        }

        return response()->json(['ok' => true]);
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
