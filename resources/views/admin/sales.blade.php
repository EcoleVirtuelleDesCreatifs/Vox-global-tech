@extends('layouts.admin')
@section('title', 'Ventes')
@section('content')
<div class="adm-head"><div><h1>Ventes</h1><p class="muted mb-0">Publications achetées sur le guichet Chariow affiché dans le site.</p></div>
  <a class="btn btn-ghost" href="https://app.chariow.com" target="_blank" rel="noopener">Ouvrir Chariow</a></div>
<div class="kpis dk-kpis">
  <div class="kpi"><span>Guichet</span><strong>{{ setting('chariow_on') && $key ? 'Ouvert' : 'Fermé' }}</strong></div>
  <div class="kpi"><span>Ventes payées</span><strong>{{ nf($count) }}</strong><em>{{ nf($month) }} ce mois-ci</em></div>
  <div class="kpi"><span>Total encaissé</span><strong>{{ nf($total) }} F</strong><em>avant commission Chariow</em></div>
  <div class="kpi"><span>En attente</span><strong>{{ nf($pending) }}</strong></div>
</div>
@if ($key && ! $secret)<div class="dk-note warn"><b>Notifications non reliées.</b> Les ventes sont quand même vérifiées, mais avec quelques minutes de retard si le lecteur ferme la page. Suivez l’étape 3 ci-dessous.</div>@endif
@if ($key && $unlinked->count())<div class="dk-note"><b>Pas encore en vente sur le guichet :</b> {{ $unlinked->implode(', ') }}. Ajoutez leur identifiant Chariow dans <a href="{{ route('admin.library') }}">Bibliothèque</a>.</div>@endif

@can('settings')
<details class="panel mb-4" @if (! $key || ! $secret) open @endif><summary class="h-sm">Connexion à Chariow</summary>
  <form method="POST" action="{{ route('admin.sales.settings') }}" autocomplete="off" class="mt-3" style="max-width:780px">@csrf @method('PUT')
    <ol class="dk-rules"><li>Dans Chariow, créez le produit (fichier PDF, prix identique au site) et publiez-le. Les livres imprimés n’y sont pas autorisés.</li>
      <li>Dans <a href="https://app.chariow.com/settings/api" target="_blank" rel="noopener">Réglages › API</a>, créez une clé avec les autorisations <code>products.read</code>, <code>checkout.write</code> et <code>sales.read</code>.</li>
      <li>Dans Automation › Pulses, ajoutez l’adresse <code>{{ route('payment.webhook') }}</code> avec les événements <code>successful.sale</code>, <code>failed.sale</code> et <code>abandoned.sale</code>. Copiez son secret (<code>whsec_…</code>).</li>
      <li>Collez les deux clés ici, ouvrez le guichet, puis reliez chaque livre dans Bibliothèque › Modifier.</li></ol>
    <div class="row g-3 mt-1">
      <div class="col-md-6"><label class="form-label" for="ck-k">Clé API</label><input id="ck-k" name="chariow_key" type="password" class="form-control" autocomplete="new-password" maxlength="300" placeholder="{{ $key ? 'Enregistrée, se termine par '.$key : 'Collez la clé ici' }}"></div>
      <div class="col-md-6"><label class="form-label" for="ck-s">Secret des notifications</label><input id="ck-s" name="chariow_secret" type="password" class="form-control" autocomplete="new-password" maxlength="300" placeholder="{{ $secret ? 'Enregistré' : 'whsec_…' }}"></div>
      <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="ck-on" name="chariow_on" value="1" @checked(setting('chariow_on'))><label class="form-check-label" for="ck-on">Ouvrir le guichet de paiement sur le site</label></div>
        <p class="note mb-0">Les clés sont chiffrées et jamais réaffichées. Laissez un champ vide pour garder la clé enregistrée. Fermé, le site revient au formulaire de commande.</p></div>
    </div>
    <p class="d-flex gap-2 flex-wrap mt-3 mb-0"><button class="btn btn-red" type="submit">Enregistrer et vérifier</button>@if ($key)<button class="btn btn-ghost danger-t" type="submit" form="ck-del" data-confirm="Supprimer les clés Chariow ?" data-confirm-text="Le guichet ferme aussitôt.">Supprimer les clés</button>@endif</p></form>
  <form id="ck-del" method="POST" action="{{ route('admin.sales.forget') }}" hidden>@csrf @method('DELETE')</form>
</details>
@endcan

<div class="tabs" role="group" aria-label="Statut"><a href="{{ route('admin.sales') }}" @if (! $status) aria-current="true" @endif>Toutes</a>@foreach (\App\Models\Order::STATUSES as $s)<a href="{{ route('admin.sales', ['statut' => $s]) }}" @if ($status === $s) aria-current="true" @endif>{{ ucfirst($s) }}</a>@endforeach</div>
<div class="panel p-0"><div class="table-wrap" tabindex="0"><table class="tbl"><thead><tr><th>Date</th><th>Publication</th><th>Client</th><th class="num">Montant</th><th>Statut</th><th><span class="visually-hidden">Actions</span></th></tr></thead><tbody>
  @forelse ($orders as $o)<tr><td class="nowrap">{{ $o->created_at->format('d/m/Y H:i') }}</td><td>{{ $o->title }}</td><td>{{ $o->first_name }} {{ $o->last_name }}<div class="meta">{{ $o->email }} · {{ \App\Services\Chariow::COUNTRIES[$o->country][0] ?? $o->country }}</div></td><td class="num nowrap">{{ $o->price() }}</td>
    <td><span class="status {{ ['payée' => 'ok', 'en attente' => 'sched'][$o->status] ?? 'draft' }}">{{ ucfirst($o->status) }}</span></td>
    <td>@if (! $o->paid() && $o->sale_id)<form method="POST" action="{{ route('admin.sales.sync', $o) }}" class="inline-form">@csrf<button class="mini-btn" type="submit">Vérifier</button></form>@endif</td></tr>
  @empty<tr><td colspan="6" class="text-center muted py-4">Aucune vente pour l’instant.</td></tr>@endforelse
</tbody></table></div></div>
{{ $orders->links() }}
@endsection
