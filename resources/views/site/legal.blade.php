@extends('layouts.site', ['page' => 'juridique'])
@section('content')
<div class="wrap narrow legal"><header class="page-head"><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>Mentions légales</span></nav>
  <h1>Mentions légales</h1><p class="lead-muted">Les informations officielles sur l’éditeur et l’hébergeur de {{ setting('name') }}.</p><p class="meta">Dernière mise à jour : 15 décembre 2026</p></header>
  <div class="prose">
  <h2>Éditeur du site</h2>
  <p>{{ setting('name') }} (VTG) est un média numérique francophone consacré aux talents, aux startups et aux innovations technologiques. Il est initié par l’École Virtuelle des Créatifs (EVC). Son site officiel est <a href="{{ route('home') }}">{{ parse_url(config('app.url'), PHP_URL_HOST) }}</a>.</p>
  <dl class="spec">
    @if (setting('legal_entity'))<div><dt>Structure éditrice</dt><dd>{{ setting('legal_entity') }}</dd></div>@endif
    @if (setting('legal_director'))<div><dt>Direction de la publication</dt><dd>{{ setting('legal_director') }}</dd></div>@endif
    @if (setting('legal_press'))<div><dt>Déclaration de publication</dt><dd>{{ setting('legal_press') }}</dd></div>@endif
    <div><dt>E-mail</dt><dd><a href="mailto:{{ setting('email_redaction') }}">{{ setting('email_redaction') }}</a></dd></div>
    @if (setting('phone'))<div><dt>Téléphone</dt><dd>{{ setting('phone') }}</dd></div>@endif
  </dl>
  <h2>Hébergement</h2><p>{{ setting('legal_host') }}</p>
  <h2>Propriété intellectuelle</h2>
  <p>Les textes, la mise en page, le logo et la marque {{ setting('name') }} sont protégés. Toute reproduction, totale ou partielle, demande l’accord écrit de la rédaction.</p>
  <p>Vous pouvez citer un court extrait d’un article si vous nommez {{ setting('name') }} et ajoutez un lien vers la page d’origine. Les photographies appartiennent à leurs auteurs : leur crédit et leur licence figurent sous l’image.</p>
  <h2>Publicité et contenus sponsorisés</h2>
  <p>Toute publicité est signalée par la mention « Publicité ». Tout article payé par un annonceur porte la mention « Contenu sponsorisé » ou « Partenariat ». Les talents sont présentés gratuitement, sur décision de la rédaction.</p>
  <h2>Correction et droit de réponse</h2>
  <p>Toute personne citée peut demander une correction ou un droit de réponse à <a href="mailto:{{ setting('email_redaction') }}">{{ setting('email_redaction') }}</a>. Indiquez l’adresse de l’article, le passage concerné et les éléments qui justifient votre demande. Les erreurs significatives sont corrigées de manière visible, selon notre <a href="{{ route('charte') }}#ab-charte">charte éditoriale</a>.</p>
  <h2>Signaler un contenu</h2>
  <p>Pour signaler un contenu illicite ou une atteinte à vos droits, écrivez à la même adresse ou utilisez la <a href="{{ route('contact') }}">page Contact</a>.</p>
  <h2>Droit applicable</h2><p>Le site est édité depuis la Côte d’Ivoire et soumis au droit ivoirien.</p>
  </div>
  @include('partials.legal-nav')</div>
@endsection
