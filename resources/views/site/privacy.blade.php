@extends('layouts.site', ['page' => 'juridique'])
@section('content')
<div class="wrap narrow legal"><header class="page-head"><nav class="crumbs" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a><span>/</span><span>Politique de confidentialité</span></nav>
  <h1>Politique de confidentialité</h1><p class="lead-muted">Quelles données nous utilisons, pourquoi, pendant combien de temps, et comment exercer vos droits.</p><p class="meta">Dernière mise à jour : 15 décembre 2026</p></header>
  <div class="prose">
  <p><strong>En bref :</strong> vous pouvez lire le site sans donner votre nom ni votre e-mail. Nous n’utilisons pas de cookie publicitaire et nous ne vendons aucune donnée.</p>
  <h2>Responsable des données</h2>
  <p>{{ setting('legal_entity') ?: setting('name').', média initié par l’École Virtuelle des Créatifs (EVC)' }}. Contact : <a href="mailto:{{ setting('email_redaction') }}">{{ setting('email_redaction') }}</a>.@if (setting('legal_data')) Déclaration auprès de l’ARTCI : {{ setting('legal_data') }}.@endif</p>
  <p>Vos données sont traitées selon la loi ivoirienne n° 2013-450 du 19 juin 2013 relative à la protection des données à caractère personnel.</p>
  <h2>Données, usages et durées</h2>
  <div class="table-wrap" tabindex="0"><table><thead><tr><th>Situation</th><th>Données</th><th>Pourquoi</th><th>Durée</th></tr></thead><tbody>
    <tr><td>Newsletter</td><td>E-mail, dates d’inscription et de confirmation</td><td>Vous envoyer la Newsletter VOX, avec votre accord</td><td>Jusqu’à votre désinscription ; 30 jours si l’inscription n’est pas confirmée</td></tr>
    <tr><td>Commentaire</td><td>Nom, e-mail, texte, empreinte de l’adresse IP</td><td>Publier et modérer les échanges</td><td>Tant que l’article est en ligne, ou jusqu’à votre demande de suppression</td></tr>
    <tr><td>Contact, proposition de talent, demande d’annonceur, commande</td><td>Nom, e-mail, message et informations saisies</td><td>Répondre à votre demande</td><td>Trois ans maximum</td></tr>
    <tr><td>Lecture du site</td><td>Page vue, durée, type d’appareil, pays approximatif, site d’origine</td><td>Mesurer l’audience et améliorer le site</td><td>Treize mois</td></tr>
    <tr><td>Recherche</td><td>Mots recherchés, sans lien avec votre identité</td><td>Améliorer les résultats</td><td>Treize mois</td></tr>
    <tr><td>Équipe de la rédaction</td><td>Nom, e-mail, rôle, connexions, actions réalisées</td><td>Sécuriser l’administration</td><td>Durée du compte</td></tr>
  </tbody></table></div>
  <h2>Mesure d’audience</h2>
  <p>La mesure est réalisée par notre propre outil, sans cookie et sans service tiers. Votre adresse IP n’est pas conservée : elle est transformée en une empreinte qui change chaque jour.</p>
  <h2>Newsletter</h2>
  <p>Nos envois mesurent les ouvertures et les clics, afin de savoir quels sujets intéressent les abonnés. Chaque message contient un lien de désinscription immédiate.</p>
  <h2>Cookies</h2>
  <p>Le site utilise deux cookies techniques indispensables : l’un maintient votre session, l’autre protège les formulaires. Votre choix d’affichage clair ou sombre est gardé dans votre navigateur. Aucun de ces éléments ne sert à la publicité.</p>
  <h2>Qui accède aux données</h2>
  <p>Seuls les membres habilités de la rédaction y accèdent. Notre hébergeur, dont les coordonnées figurent dans les <a href="{{ route('mentions') }}">mentions légales</a>, les stocke pour notre compte. Il est établi en France : vos données peuvent donc être traitées hors de Côte d’Ivoire.</p>
  <p>Si vous achetez une publication en ligne, votre nom, votre e-mail, votre pays et votre téléphone sont transmis au service qui encaisse le paiement : XPaye (Paiement Pro SA, Côte d’Ivoire) ou Chariow (Axa Zara LLC, États-Unis), selon le guichet indiqué au moment de l’achat. Votre adresse, demandée pour un livre imprimé, reste chez nous. Le site conserve la trace de la commande, jamais vos données bancaires.</p>
  <p>Les boutons de partage (Facebook, LinkedIn, WhatsApp, X) sont de simples liens. Ils ne transmettent rien tant que vous ne cliquez pas.</p>
  <h2>Sécurité</h2>
  <p>Les échanges avec le site sont chiffrés (HTTPS), les mots de passe de l’équipe sont stockés sous forme chiffrée irréversible et les accès sont limités selon le rôle de chacun.</p>
  <h2>Vos droits</h2>
  <p>Vous pouvez demander à consulter, corriger ou supprimer vos données, ou vous opposer à leur utilisation. Écrivez à <a href="mailto:{{ setting('email_redaction') }}">{{ setting('email_redaction') }}</a> en précisant votre demande ; une preuve d’identité peut être demandée en cas de doute.</p>
  <p>Si notre réponse ne vous convient pas, vous pouvez saisir l’Autorité de protection des données de Côte d’Ivoire, l’ARTCI (<a href="https://www.artci.ci" target="_blank" rel="noopener">artci.ci</a>).</p>
  <h2>Mineurs</h2>
  <p>La newsletter et les formulaires ne s’adressent pas aux enfants. Un parent peut nous demander la suppression des données de son enfant.</p>
  <h2>Évolution de cette page</h2><p>Toute modification importante sera indiquée ici, avec sa date.</p>
  </div>
  @include('partials.legal-nav')</div>
@endsection
