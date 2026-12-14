<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\VoxMail;
use App\Models\ActivityLog;
use App\Models\AdSlot;
use App\Models\Campaign;
use App\Services\AdCreative;
use App\Services\Notifier;
use App\Support\SiteCache;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdController extends Controller
{
    public function index()
    {
        $slots = AdSlot::orderBy('position')->get();
        $campaigns = Campaign::with('adSlot')->latest()->get();
        $revenue = $slots->map(fn ($s) => ['s' => $s, 'v' => $campaigns->where('slot', $s->code)->sum('budget')]);

        return view('admin.ads', ['slots' => $slots, 'campaigns' => $campaigns, 'revenue' => $revenue, 'running' => Campaign::running()->get()->groupBy('slot')]);
    }

    public function create(Request $r)
    {
        return view('admin.ad-form', ['c' => new Campaign(['slot' => $r->query('emplacement'), 'format' => 'image', 'weight' => 5, 'cta' => 'Découvrir',
            'starts_on' => now(), 'ends_on' => now()->addDays(30)]), 'slots' => AdSlot::orderBy('position')->get()]);
    }

    public function edit(Campaign $campaign)
    {
        return view('admin.ad-form', ['c' => $campaign, 'slots' => AdSlot::orderBy('position')->get()]);
    }

    public function store(Request $r, AdCreative $creative)
    {
        $c = new Campaign(['active' => true]);
        $this->save($r, $c, $creative);
        ActivityLog::record('a activé la campagne '.$c->advertiser.' ('.$c->adSlot?->name.')');
        if ($c->advertiser_email) {
            Notifier::send($c->advertiser_email, new VoxMail('Votre campagne est programmée sur '.setting('name'), 'Votre campagne est programmée', [
                'Bonjour,', 'Votre campagne **'.e($c->title).'** est enregistrée sur l’emplacement « '.e($c->adSlot->name).' » de '.e(setting('name')).'.',
                'Elle partage cet espace avec les autres annonceurs en rotation : chaque annonce s’affiche à tour de rôle pendant '.$c->adSlot->rotation_seconds.' secondes.',
            ], ['label' => 'Voir le site', 'url' => route('home')], ['Pour toute modification, répondez simplement à cet e-mail.'],
                [['Annonceur', $c->advertiser], ['Emplacement', $c->adSlot->name.' · '.$c->adSlot->size], ['Format', Campaign::FORMATS[$c->format]],
                    ['Diffusion', $c->starts_on->format('d/m/Y').' → '.$c->ends_on->format('d/m/Y')], ['Destination', $c->url ?: '—']],
                setting('email_partners') ?: null, setting('name')));
        }

        return redirect()->route('admin.ads')->with('ok', setting('ads_on')
            ? 'Campagne enregistrée. Elle tourne avec les autres annonces de l’emplacement.'
            : 'Campagne enregistrée, mais la diffusion des publicités est désactivée : activez-la pour l’afficher sur le site.');
    }

    public function update(Request $r, Campaign $campaign, AdCreative $creative)
    {
        $this->save($r, $campaign, $creative);
        ActivityLog::record('a modifié la campagne '.$campaign->advertiser);

        return redirect()->route('admin.ads')->with('ok', 'Campagne mise à jour.');
    }

    private function save(Request $r, Campaign $c, AdCreative $creative): void
    {
        $r->mergeIfMissing(['format' => 'texte', 'weight' => 5]);
        $needsImage = fn () => in_array($r->input('format'), ['image', 'gif'], true) && ! ($c->image_path && $c->format === $r->input('format'));
        $mime = $r->input('format') === 'gif' ? ['mimetypes:image/gif', 'max:2048'] : ['mimes:jpg,jpeg,png,webp', 'max:5120'];
        $d = $r->validate([
            'advertiser' => 'required|string|max:120', 'advertiser_email' => 'nullable|email|max:190',
            'slot' => 'required|exists:ad_slots,code', 'format' => ['required', Rule::in(array_keys(Campaign::FORMATS))],
            'image' => [Rule::requiredIf($needsImage), 'nullable', 'file', ...$mime], 'image_mobile' => ['nullable', 'file', ...$mime],
            'remove_mobile' => 'nullable|boolean',
            'alt' => [Rule::requiredIf(fn () => $r->input('format') !== 'texte'), 'nullable', 'string', 'max:200'],
            'title' => [Rule::requiredIf(fn () => $r->input('format') === 'texte'), 'nullable', 'string', 'max:160'],
            'cta' => 'nullable|string|max:40', 'url' => 'nullable|url:https,http|max:250',
            'weight' => 'required|integer|min:1|max:10', 'budget' => 'nullable|integer|min:0', 'max_impressions' => 'nullable|integer|min:1',
            'starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on',
        ], [
            'ends_on.after_or_equal' => 'La fin doit suivre le début.', 'url.url' => 'Adresse de destination invalide (https://…).',
            'image.required' => 'Ajoutez le visuel de l’annonce.', 'image.max' => 'Visuel trop lourd (5 Mo max., 2 Mo pour un GIF).', 'image.mimetypes' => 'Le fichier doit être un GIF.',
            'image.mimes' => 'Formats acceptés : JPG, PNG ou WebP.', 'alt.required' => 'Décrivez le visuel pour les lecteurs d’écran.', 'title.required' => 'Le message est obligatoire pour une annonce texte.',
        ]);
        $slot = AdSlot::findOrFail($d['slot']);

        $files = [];
        if ($r->hasFile('image')) {
            $img = $creative->store($r->file('image'), $slot, $d['format'], 'image');
            $files = ['image_path' => $img['path'], 'image_width' => $img['width'], 'image_height' => $img['height']];
        }
        if ($r->hasFile('image_mobile')) $files['image_mobile_path'] = $creative->store($r->file('image_mobile'), $slot, $d['format'], 'image_mobile', false)['path'];

        $old = array_filter(['image_path' => isset($files['image_path']) || $d['format'] === 'texte' ? $c->image_path : null,
            'image_mobile_path' => isset($files['image_mobile_path']) || $r->boolean('remove_mobile') || $d['format'] === 'texte' ? $c->image_mobile_path : null]);
        if ($d['format'] === 'texte') $files += ['image_path' => null, 'image_mobile_path' => null, 'image_width' => null, 'image_height' => null];
        if ($r->boolean('remove_mobile') && ! isset($files['image_mobile_path'])) $files['image_mobile_path'] = null;

        $c->fill(array_merge(collect($d)->except(['image', 'image_mobile', 'remove_mobile'])->all(), $files, [
            'title' => ($d['title'] ?? null) ?: ($d['alt'] ?? $d['advertiser']), 'cta' => ($d['cta'] ?? null) ?: 'Découvrir', 'budget' => $d['budget'] ?? 0,
        ]));
        if ($c->isDirty('ends_on')) $c->expiry_notified_at = null;
        $c->save();
        foreach ($old as $path) if ($path) \Storage::disk('public')->delete($path);
        SiteCache::flush();
    }

    public function slot(Request $r, AdSlot $slot)
    {
        $d = $r->validate(['rotation_seconds' => 'required|integer|min:3|max:60', 'rotation_order' => ['required', Rule::in(array_keys(AdSlot::ORDERS))],
            'max_ads' => 'required|integer|min:1|max:12']);
        $slot->update($d);
        SiteCache::flush();
        ActivityLog::record('a réglé la rotation de l’emplacement '.$slot->name);

        return back()->with('ok', 'Rotation de « '.$slot->name.' » enregistrée.');
    }

    public function broadcast(Request $r)
    {
        $on = $r->boolean('on');
        app(\App\Support\Settings::class)->set(['ads_on' => $on]);
        SiteCache::flush();
        ActivityLog::record(($on ? 'a activé' : 'a désactivé').' la diffusion des publicités');

        return back()->with('ok', $on ? 'Diffusion activée : les campagnes en cours s’affichent sur le site.' : 'Diffusion désactivée : aucune publicité ne s’affiche sur le site.');
    }

    public function toggle(Campaign $campaign)
    {
        $campaign->update(['active' => ! $campaign->active]);
        SiteCache::flush();
        ActivityLog::record(($campaign->active ? 'a activé' : 'a mis en pause').' la campagne '.$campaign->advertiser);

        return back()->with('ok', $campaign->active ? 'Campagne réactivée.' : 'Campagne en pause.');
    }

    public function destroy(Campaign $campaign)
    {
        $campaign->deleteFiles();
        $campaign->delete();
        SiteCache::flush();
        ActivityLog::record('a supprimé la campagne '.$campaign->advertiser);

        return back()->with('ok', 'Campagne supprimée.');
    }
}
