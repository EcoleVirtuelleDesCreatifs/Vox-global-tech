@extends('layouts.admin')
@section('title', $c->exists ? 'Modifier la campagne' : 'Nouvelle campagne')
@section('content')
@php($fmt = old('format', $c->format ?: 'image'))
<div class="adm-head"><div><h1>{{ $c->exists ? 'Modifier la campagne' : 'Nouvelle campagne' }}</h1>
  <p class="muted mb-0">Plusieurs annonceurs peuvent partager un emplacement : leurs annonces défilent tour à tour selon la rotation de l’emplacement.</p></div>
  <a class="btn btn-ghost" href="{{ route('admin.ads') }}">Retour aux publicités</a></div>

<form class="ad-form" method="POST" action="{{ $c->exists ? route('admin.ads.update', $c) : route('admin.ads.store') }}" enctype="multipart/form-data" data-ad-form>@csrf @if ($c->exists) @method('PUT') @endif
  <div class="row g-4">
    <div class="col-lg-7">
      <div class="panel">
        <h2>Annonceur et emplacement</h2>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label" for="ad-a">Annonceur</label><input id="ad-a" name="advertiser" class="form-control @error('advertiser') is-bad @enderror" value="{{ old('advertiser', $c->advertiser) }}" required maxlength="120">@error('advertiser')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
          <div class="col-md-6"><label class="form-label" for="ad-e">E-mail de l’annonceur <span class="muted">(facultatif)</span></label><input id="ad-e" name="advertiser_email" type="email" class="form-control @error('advertiser_email') is-bad @enderror" value="{{ old('advertiser_email', $c->advertiser_email) }}" maxlength="190"><p class="note mt-1 mb-0">Reçoit la confirmation de programmation et le bilan avant la fin.</p>@error('advertiser_email')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
          <div class="col-md-8"><label class="form-label" for="ad-s">Emplacement</label>
            <select id="ad-s" name="slot" class="form-select" required data-ad-slot>@foreach ($slots as $s)<option value="{{ $s->code }}" data-size="{{ $s->size }}" data-px="{{ implode('x', $s->pixels() ?? []) }}" @selected(old('slot', $c->slot) === $s->code)>{{ $s->name }} ({{ $s->size }})</option>@endforeach</select></div>
          <div class="col-md-4"><label class="form-label" for="ad-w">Poids dans la rotation</label><input id="ad-w" name="weight" type="number" min="1" max="10" class="form-control @error('weight') is-bad @enderror" value="{{ old('weight', $c->weight ?? 5) }}" required><p class="note mt-1 mb-0">1 à 10 : plus le poids est élevé, plus l’annonce passe en premier.</p></div>
        </div>
      </div>

      <div class="panel mt-4">
        <h2>Format et visuel</h2>
        <fieldset class="mb-3"><legend class="form-label">Format</legend>
          <div class="d-flex flex-wrap gap-3">@foreach (\App\Models\Campaign::FORMATS as $k => $label)
            <label class="form-check"><input class="form-check-input" type="radio" name="format" value="{{ $k }}" @checked($fmt === $k) data-ad-format> {{ $label }}</label>
          @endforeach</div>
        </fieldset>
        <div data-show-format="image gif" @if ($fmt === 'texte') hidden @endif>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="ad-i">Visuel principal</label>
              <input id="ad-i" name="image" type="file" class="form-control @error('image') is-bad @enderror" accept=".jpg,.jpeg,.png,.webp,.gif" data-ad-file="main">
              <p class="note mt-1 mb-0" data-ad-hint>Taille conseillée : le double de l’emplacement pour les écrans haute définition. JPG/PNG/WebP 5 Mo max. (converti en WebP), GIF animé 2 Mo max.</p>
              @error('image')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="ad-im">Visuel mobile <span class="muted">(facultatif)</span></label>
              <input id="ad-im" name="image_mobile" type="file" class="form-control @error('image_mobile') is-bad @enderror" accept=".jpg,.jpeg,.png,.webp,.gif" data-ad-file="mobile">
              <p class="note mt-1 mb-0">Affiché sur les écrans de moins de 768 px, par exemple au format 640 × 200 px.</p>
              @if ($c->image_mobile_path)<label class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_mobile" value="1"> Retirer le visuel mobile actuel</label>@endif
              @error('image_mobile')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
            <div class="col-12"><label class="form-label" for="ad-alt">Texte alternatif</label><input id="ad-alt" name="alt" class="form-control @error('alt') is-bad @enderror" value="{{ old('alt', $c->alt) }}" maxlength="200" placeholder="Ex. : Wave, envoyez de l’argent sans frais"><p class="note mt-1 mb-0">Décrit le visuel aux lecteurs d’écran ; reprenez le message principal de l’image.</p>@error('alt')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
          </div>
        </div>
        <div data-show-format="texte" @if ($fmt !== 'texte') hidden @endif>
          <div class="row g-3">
            <div class="col-md-8"><label class="form-label" for="ad-t">Message</label><input id="ad-t" name="title" class="form-control @error('title') is-bad @enderror" value="{{ old('title', $c->format === 'texte' ? $c->title : '') }}" maxlength="160" data-ad-text>@error('title')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
            <div class="col-md-4"><label class="form-label" for="ad-c">Bouton</label><input id="ad-c" name="cta" class="form-control" value="{{ old('cta', $c->cta ?? 'Découvrir') }}" maxlength="40" data-ad-cta></div>
          </div>
        </div>
        <div class="mt-3"><label class="form-label" for="ad-u">Adresse de destination</label><input id="ad-u" name="url" type="url" class="form-control @error('url') is-bad @enderror" value="{{ old('url', $c->url) }}" placeholder="https://site-de-l-annonceur.com"><p class="note mt-1 mb-0">Les clics passent par un lien de suivi (<code>/pub/…/clic</code>) avant de rediriger vers cette adresse.</p>@error('url')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
      </div>

      <div class="panel mt-4">
        <h2>Diffusion et budget</h2>
        <div class="row g-3">
          <div class="col-md-3"><label class="form-label" for="ad-d1">Début</label><input id="ad-d1" name="starts_on" type="date" class="form-control" value="{{ old('starts_on', $c->starts_on?->format('Y-m-d')) }}" required></div>
          <div class="col-md-3"><label class="form-label" for="ad-d2">Fin</label><input id="ad-d2" name="ends_on" type="date" class="form-control @error('ends_on') is-bad @enderror" value="{{ old('ends_on', $c->ends_on?->format('Y-m-d')) }}" required>@error('ends_on')<p class="field-err mb-0">{{ $message }}</p>@enderror</div>
          <div class="col-md-3"><label class="form-label" for="ad-b">Budget (FCFA)</label><input id="ad-b" name="budget" type="number" min="0" step="1000" class="form-control" value="{{ old('budget', $c->budget ?? 0) }}"></div>
          <div class="col-md-3"><label class="form-label" for="ad-cap">Plafond d’impressions</label><input id="ad-cap" name="max_impressions" type="number" min="1" class="form-control" value="{{ old('max_impressions', $c->max_impressions) }}" placeholder="Illimité"></div>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4"><button class="btn btn-red" type="submit">{{ $c->exists ? 'Enregistrer' : 'Programmer la campagne' }}</button><a class="btn btn-ghost" href="{{ route('admin.ads') }}">Annuler</a></div>
    </div>

    <div class="col-lg-5">
      <div class="panel ad-preview-panel">
        <h2>Aperçu</h2>
        <p class="note">Rendu approximatif dans l’emplacement <strong data-ad-size>{{ $slots->firstWhere('code', old('slot', $c->slot))?->size ?? $slots->first()?->size }}</strong>.</p>
        <div class="ad ad-preview has-img" data-ad-preview>
          <span class="ad-tag">Publicité</span>
          <a class="ad-img" href="#" tabindex="-1" aria-label="Aperçu de l’annonce" data-prev-img @if ($fmt === 'texte') hidden @endif><img src="{{ $c->imageUrl() ?: '' }}" alt="" @unless ($c->image_path) hidden @endunless data-prev-src></a>
          <a class="ad-live" href="#" tabindex="-1" data-prev-txt @if ($fmt !== 'texte') hidden @endif><span class="adv" data-prev-adv>{{ $c->advertiser ?: 'Annonceur' }}</span><span class="ad-title" data-prev-title>{{ $c->format === 'texte' ? $c->title : 'Votre message' }}</span><span class="ad-cta" data-prev-cta>{{ $c->cta ?: 'Découvrir' }}</span></a>
        </div>
        @if ($c->exists && $c->hasVisual())<p class="note mt-2 mb-0">Visuel actuel : {{ $c->image_width }} × {{ $c->image_height }} px. Choisissez un fichier seulement pour le remplacer.</p>@endif
      </div>
    </div>
  </div>
</form>
@endsection
