@extends('layouts.admin')
@section('title', 'Rédaction de l’article')
@section('content')
@php($steps = array_keys(\App\Models\NewsTopic::STEPS))
@php($at = array_search($t->draft_state, $steps, true))
<div class="adm-head"><div><a class="meta" href="{{ route('admin.desk', ['onglet' => 'retenus']) }}">← Brouillons</a><h1 class="dk-wt">{{ $t->title }}</h1></div></div>
@if ($t->inProgress())
  <span data-reload="8" hidden></span>
  <section class="panel dk-w" role="status"><h2>L’article est en cours d’écriture</h2>
    <ol class="dk-steps">@foreach (['Recherche des sources', 'Rédaction de l’article complet en français', 'Contrôle des faits'] as $i => $l)<li class="{{ $i < $at ? 'ok' : ($i === $at ? 'now' : '') }}">{{ $l }}</li>@endforeach</ol>
    <p class="muted mb-0">Comptez quelques minutes. L’article complet s’ouvrira ici, prêt à modifier et à corriger. Vous pouvez aussi quitter cette page : il vous attendra dans « Brouillons ».</p></section>
@elseif (! $ready)
  <section class="panel dk-w"><h2>Une seule étape avant de voir l’article</h2>
    <p>Pour écrire l’article à votre place, le site a besoin de votre clé API Claude. Vous ne la donnez qu’une fois.</p>
    @can('settings')
    <ol class="dk-rules"><li>Ouvrez <a href="https://platform.claude.com/" target="_blank" rel="noopener noreferrer">platform.claude.com</a> et ajoutez du crédit, 5 $ au minimum.</li><li>Dans « API keys », créez une clé et copiez-la.</li><li>Collez-la ci-dessous : l’article se lance aussitôt.</li></ol>
    <form method="POST" action="{{ route('admin.desk.connect', $t) }}" autocomplete="off" class="mt-3">@csrf<label class="form-label" for="dw-k">Clé API Claude</label>
      <div class="d-flex gap-2 flex-wrap"><input id="dw-k" name="desk_key" type="password" class="form-control dk-key" required maxlength="300" autocomplete="new-password" spellcheck="false"><button class="btn btn-red" type="submit">Enregistrer et écrire l’article</button></div></form>
    <p class="note mt-2 mb-0">La clé est vérifiée, puis chiffrée. Elle n’est plus jamais affichée.</p>
    @else<p class="mb-0">Demandez à un administrateur de l’ajouter dans Desk VOX › Réglages.</p>@endcan</section>
@else
  <section class="panel dk-w"><h2>{{ $t->draft_state === 'echec' ? 'L’article n’a pas pu être écrit' : 'L’article n’est pas encore écrit' }}</h2>
    @if ($t->draft_error)<p class="dk-err">{{ $t->draft_error }}</p>@endif
    <form method="POST" action="{{ route('admin.desk.draft', $t) }}" class="d-flex gap-2 flex-wrap">@csrf<button class="btn btn-red" type="submit">{{ $t->draft_state === 'echec' ? 'Réessayer' : 'Écrire l’article' }}</button>@if ($t->article_id)<a class="btn btn-ghost" href="{{ route('admin.articles.edit', $t->article_id) }}">Ouvrir le brouillon</a>@endif</form></section>
@endif
@endsection
