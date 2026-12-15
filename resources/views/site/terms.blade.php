@extends('layouts.site', ['page' => 'juridique'])
@section('content')
<div class="wrap narrow legal"><header class="page-head"><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>Conditions d’utilisation</span></nav>
  <h1>Conditions d’utilisation</h1><p class="lead-muted">Les règles simples à respecter pour lire, commenter et participer à {{ setting('name') }}.</p><p class="meta">Dernière mise à jour : 15 décembre 2026</p></header>
  <div class="prose">
  <h2>Objet</h2><p>Ces conditions s’appliquent à toute personne qui consulte le site ou utilise ses formulaires. En l’utilisant, vous les acceptez.</p>
  <h2>Accès au site</h2><p>La lecture des articles est gratuite et sans inscription. L’accès peut être interrompu pour une maintenance ou en cas d’incident technique.</p>
  <h2>Utilisation des contenus</h2>
  <p>Vous pouvez lire, partager par lien et citer brièvement nos articles en nommant la source. Vous ne pouvez pas les republier en entier, les revendre ou les présenter comme les vôtres sans accord écrit.</p>
  <p>Les moteurs de recherche et les assistants d’intelligence artificielle peuvent consulter les pages autorisées dans notre fichier <a href="{{ route('robots') }}">robots.txt</a>, à condition de citer {{ setting('name') }} et de renvoyer vers l’article.</p>
  <h2>Commentaires</h2>
  <p>Les commentaires peuvent être relus avant publication. Sont refusés ou supprimés :</p>
  <ul><li>les propos injurieux, diffamatoires, haineux ou discriminatoires ;</li><li>les menaces et le harcèlement ;</li><li>les données privées d’autres personnes ;</li><li>la publicité, les arnaques et les messages répétés ;</li><li>les contenus contraires à la loi.</li></ul>
  <p>Vous restez responsable de ce que vous écrivez.</p>
  <h2>Propositions de talents et de projets</h2>
  <p>Proposer un talent ou un projet est gratuit et ne garantit pas une publication. La rédaction choisit librement ses sujets. Vous confirmez que les informations transmises sont exactes et que vous avez le droit de les partager, y compris les images.</p>
  <h2>Opportunités et liens externes</h2>
  <p>Les offres d’emploi, formations et appels à candidatures sont publiés à titre d’information. Vérifiez toujours les conditions auprès de l’organisateur. Nous ne maîtrisons pas le contenu des sites vers lesquels nous renvoyons.</p>
  <h2>Publicité et commandes</h2>
  <p>Une campagne publicitaire fait l’objet d’un accord écrit qui précise le prix, les dates et les supports. Une commande passée dans la bibliothèque est confirmée par notre équipe, qui vous indique les modalités de paiement et de livraison.</p>
  <h2>Responsabilité</h2>
  <p>La rédaction vérifie ses informations, mais une erreur reste possible : <a href="{{ route('contact') }}">signalez-la-nous</a>. Nos articles informent ; ils ne remplacent pas un conseil juridique, financier ou médical.</p>
  <h2>Données personnelles</h2><p>Le traitement de vos données est expliqué dans notre <a href="{{ route('confidentialite') }}">politique de confidentialité</a>.</p>
  <h2>Droit applicable et contact</h2><p>Ces conditions sont soumises au droit ivoirien. En cas de désaccord, écrivez d’abord à <a href="mailto:{{ setting('email_redaction') }}">{{ setting('email_redaction') }}</a> : nous chercherons une solution amiable.</p>
  </div>
  @include('partials.legal-nav')</div>
@endsection
