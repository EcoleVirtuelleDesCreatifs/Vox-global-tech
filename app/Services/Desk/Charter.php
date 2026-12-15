<?php

namespace App\Services\Desk;

/** Ligne éditoriale officielle du média (fiche officielle, version 1.0, novembre 2026), appliquée à chaque sujet et à chaque article. */
class Charter
{
    public const VERSION = 'Fiche officielle, version 1.0, novembre 2026';

    public const PILLARS = "Trois piliers : révéler les talents, surtout ceux dont les réalisations manquent de visibilité ; explorer les innovations qui répondent à des besoins réels ; décrypter la technologie et ses effets sur les entreprises, les métiers et la société.\n"
        ."Missions : découvrir, informer, valoriser, décrypter, connecter. Le média ne se contente pas de relayer l’actualité : chaque publication apporte une information utile, vérifiée et remise dans son contexte.\n"
        ."Valeurs : innovation, crédibilité, indépendance, diversité, accessibilité, responsabilité.\n"
        .'Lecteurs : développeurs, ingénieurs et designers, inventeurs et chercheurs, startups, étudiants et jeunes talents, entreprises et investisseurs, institutions, grand public curieux de technologie.';

    public const STYLE = "Style : professionnel, clair (phrases compréhensibles, sans jargon inutile), factuel, humain (attention aux personnes derrière les technologies), dynamique (titre précis, introduction engageante), accessible aux spécialistes comme aux autres, ouvert sur le monde.\n"
        ."Proscrits : titres sensationnalistes, informations non vérifiées, citations inventées, affirmations exagérées.\n"
        ."Distinction obligatoire : le lecteur doit toujours savoir ce qui est un fait, une annonce, une opinion ou une hypothèse. Une promesse d’entreprise est présentée comme une annonce, jamais comme un résultat.\n"
        ."Valoriser un talent ou une innovation ne remplace jamais la vérification.\n"
        .'Les incertitudes et les limites qui subsistent sont écrites dans l’article. En cas d’allégation sensible contre une personne ou une organisation, l’article le signale et ne tranche pas.';

    public const RUBRIQUES = "Objectif des rubriques :\n"
        ."- talents : découvrir et valoriser les femmes et les hommes qui contribuent à l’innovation (portraits, parcours, réalisations).\n"
        ."- innovations : inventions, découvertes et solutions qui résolvent des problèmes ou font progresser les connaissances.\n"
        ."- actualites : principales évolutions de l’écosystème technologique national et international (actualités, brèves, annonces vérifiées, événements).\n"
        ."- startups : entrepreneuriat technologique, entreprises innovantes et dynamiques économiques du numérique.\n"
        ."- decryptages : expliquer les technologies, analyser leurs enjeux, vérifier les affirmations qui circulent.\n"
        .'- campus : compétences, formations, métiers et opportunités du secteur (guides, analyses de métiers, parcours).';
}
