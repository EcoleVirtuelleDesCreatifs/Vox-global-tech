@extends('layouts.admin')
@section('title', 'Rédaction de l’article')
@section('content')
@php($steps = array_keys(\App\Models\NewsTopic::STEPS))
@php($at = array_search($t->draft_state, $steps, true))
<div class="adm-head"><div><a class="meta" href="{{ route('admin.desk', ['onglet' => 'retenus']) }}">← Brouillons</a><h1 class="dk-wt">{{ $t->title }}</h1></div></div>
@if ($t->inProgress())
  <span data-poll="{{ route('admin.desk.writing', $t) }}" data-state="{{ $t->draft_state }}" hidden></span>
  <section class="panel dk-w" role="status"><h2>L’article est en cours d’écriture</h2>
    <ol class="dk-steps">@foreach (['Recherche des sources', 'Rédaction de l’article complet en français', 'Contrôle des faits, pendant votre relecture'] as $i => $l)<li class="{{ $i < $at ? 'ok' : ($i === $at ? 'now' : '') }}">{{ $l }}</li>@endforeach</ol>
    <p class="muted mb-0">L’article s’ouvrira ici dès qu’il est écrit ; le contrôle des faits se termine pendant que vous le relisez. Vous pouvez aussi quitter cette page : il vous attendra dans « Brouillons ».</p></section>
@elseif (! $ready)
  <section class="panel dk-w"><h2>Une seule étape avant de voir l’article</h2>
    <p>Le site cherche et lit les sources tout seul. Pour écrire en français, il lui faut un moteur de rédaction. Celui de Google est <b>gratuit et sans carte bancaire</b>.</p>
    @can('settings')
    <ol class="dk-rules"><li>Ouvrez <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">aistudio.google.com/apikey</a> et connectez-vous avec votre compte Google.</li><li>Cliquez sur « Create API key » (créer une clé), puis copiez-la.</li><li>Collez-la ci-dessous : l’article se lance aussitôt.</li></ol>
    <form method="POST" action="{{ route('admin.desk.connect', $t) }}" autocomplete="off" class="mt-3">@csrf<input type="hidden" name="desk_provider" value="gemini"><label class="form-label" for="dw-k">Clé gratuite Google Gemini</label>
      <div class="d-flex gap-2 flex-wrap"><input id="dw-k" name="desk_key" type="password" class="form-control dk-key" required maxlength="300" autocomplete="new-password" spellcheck="false"><button class="btn btn-red" type="submit">Enregistrer et écrire l’article</button></div></form>
    <p class="note mt-2 mb-0">À faire une seule fois. La clé est vérifiée, puis chiffrée. N’activez pas la facturation chez Google pour rester en gratuit. Autres moteurs : <a href="{{ route('admin.desk', ['onglet' => 'reglages']) }}">Réglages</a>.</p>
    @else<p class="mb-0">Demandez à un administrateur de le connecter dans Desk VOX › Réglages.</p>@endcan</section>
@else
  <section class="panel dk-w"><h2>{{ $t->draft_state === 'echec' ? 'L’article n’a pas pu être écrit' : 'L’article n’est pas encore écrit' }}</h2>
    @if ($t->draft_error)<p class="dk-err">{{ $t->draft_error }}</p>@endif
    <form method="POST" action="{{ route('admin.desk.draft', $t) }}" class="d-flex gap-2 flex-wrap">@csrf<button class="btn btn-red" type="submit">{{ $t->draft_state === 'echec' ? 'Réessayer' : 'Écrire l’article' }}</button>@if ($t->article_id)<a class="btn btn-ghost" href="{{ route('admin.articles.edit', $t->article_id) }}">Ouvrir le brouillon</a>@endif</form></section>
@endif
@endsection
