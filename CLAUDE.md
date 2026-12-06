# Enurus — CLAUDE.md

Application de suivi de musculation. Développeur solo (Misou). Symfony 7.4 / PHP 8.4.
**Toujours discuter et valider l'architecture avant d'écrire du code** — ne jamais coder
directement sur une demande de feature sans avoir fait valider l'approche.

## Docs par sujet — à lire seulement si le sujet est concerné
- Dashboard (widgets, déblocage progressif, visibilité, ordre) : pas de doc dédiée, partir de
  `DashboardWidgetEnum` (ordre par défaut + `inOrder()` pour l'ordre choisi en réglages),
  `DashboardViewDataBuilder` et `templates/dashboard/_dashboard_grid.html.twig`
- Avant toute création de fichier ou refactoring → lire `docs/consignes.md`
  (Clean Code, SOLID, tests TDD)

---

## Stack

PHP 8.4 (property hooks), Doctrine ORM, Twig, Tailwind CSS v4.1.11, Stimulus (Hotwired),
Symfony UX (LiveComponents, Twig Components), Symfony Messenger (transport Doctrine),
Symfony Mailer (Mailtrap en dev), SweetAlert2, SortableJS, AssetMapper (pas de Webpack Encore),
Flysystem (local dev → Scaleway S3 prod), PostgreSQL, KnpPaginatorBundle.

Qualité : PHPStan niveau 9 + dead-code-detector, ECS, TwigCS, PHPMND, ESLint, Doctrine Doctor,
Symfony LSP (`symfony lsp:check`, CLI Symfony), Captain Hook, PHPUnit 12.5.4, Castor comme task
runner.

---

## Règles non négociables

- `declare(strict_types=1)` sur tous les fichiers PHP.
- **Single Action Controllers** : `final class`, `__invoke()`, `#[IsGranted('ROLE_USER')]` au niveau
  classe, Voter métier au niveau route (`#[IsGranted(XxxVoter::EDIT, subject: 'xxx')]`). Sans le
  premier IsGranted, un anonyme atteint le Voter et `getUser()` retourne `null` → comportement indéfini.
- **Zéro logique métier en Twig.** Le controller orchestre, les services calculent, la vue affiche
  des données déjà prêtes.
- **Property hooks PHP 8.4, jamais de getters/setters.** Getter strictement typé, setter défensif
  nullable quand un champ peut arriver vide d'un formulaire :
  ```php
  set(?float $weight) {
      if (null === $weight || $weight <= 0) return;
      $this->weight = $weight;
  }
  ```
  Le pattern `$this->x = $x ?? $this->x` satisfait PHPStan (`propertySetHook.noAssign`).
- **`LogicException` + `throw`**, jamais `assert()`, pour les gardes de nullité. Dans les tests :
  `assertIsString()`/`assertIsArray()` plutôt que `assert()` brut — sauf si l'extension
  `phpstan-phpunit` est absente du projet, auquel cas type guards explicites + `throw`.
- **`{% include %}` toujours avec `only`.** Chaque nouvelle variable doit remonter dans TOUTE la
  chaîne d'inclusion, pas seulement le dernier maillon — piège récurrent.
- **Pas de `~` en clé de hash Twig.**
- **Domaine de traduction toujours explicite** dans les appels `trans()`. Format **ICU** (`{name}`),
  jamais `%name%` — sauf `validators.xx.yaml` qui garde `{{ limit }}` (format natif Symfony
  `ConstraintViolation`, différent du reste), et sauf les clés destinées à un remplacement
  **côté JS** après coup (`exercise.alert.duplicate_custom`/`duplicate_public` dans
  `navigation+intl-icu.xx.yaml`) : `trans({}, 'navigation')` est appelé avec des params vides en
  Twig, et c'est `assets/controllers/exercise/{create,edit}_controller.js`
  (`.replace('%name%', ...)`) qui substitue après réception — la traduction garde alors
  volontairement `%name%`, jamais `{name}`, pour rester un marqueur texte simple côté JS.
- **8 langues supportées** : fr, en, it, es, pt, de, nl, pl. Routes locale-préfixées **sur tous les
  endpoints, y compris les endpoints AJAX jamais vus par l'utilisateur** — la résolution de locale
  dépend du préfixe `_locale` de la route matchée (`RouterListener`), pas d'un mécanisme de session.
  `LoginSuccessListener` ne fixe la locale qu'une fois, au login — jamais `Request::setLocale()` sur
  les requêtes suivantes. `_locale` n'est jamais passé manuellement à `redirectToRoute()`.
- **Fixtures = dev only, destructives.** Données de référence métier (ex. `svgIds` de
  `MuscleGroup`) = migrations Doctrine, jamais fixtures.
- **Responsive et accessibilité pris en compte systématiquement.**
- **Code propre non négociable** : nommage explicite, fonctions courtes (~20 lignes,
  1 responsabilité, 0-2 arguments idéalement), SOLID appliqué systématiquement,
  règle du boy-scout à chaque passage dans un fichier. Détail complet dans
  `docs/consignes.md` — à lire avant toute création de fichier.

---

## Modèle de données (cœur)

```
User (alias, email, password, gender: GenderEnum, locale, unit_of_measure)
  ├── Workout (owner, performedAt: DateTimeImmutable, duration?, note?, photoPath?, routine?)
  │     └── WorkoutExercise (exercise, position)
  │           └── ExerciseSet (weight: float [TOUJOURS EN KG EN BASE], reps: int, position)
  ├── Exercise (name, description?, isPublic, owner? [null = public])
  │     └── ExerciseMuscle (muscleGroup, type: PRIMARY|SECONDARY)
  │           └── MuscleGroup (name, position, svgIds: array<string>)
  └── Routine (name, description?)
        └── RoutineExercise (exercise, position)
```

Règles :
- Poids **toujours en kg en base**. Conversion lbs↔kg = responsabilité de la couche
  affichage/soumission (`WeightConverterService`), jamais du stockage.
- `orphanRemoval: true` sur toutes les relations parent→enfant. `cascade: ['persist','remove']` pour les
  **compositions internes construites en mémoire puis flushées ensemble** (`Workout→WorkoutExercise→
  ExerciseSet`, `Routine→RoutineExercise` — ajoutées via `CollectionType`/DataTransformer, jamais
  persistées individuellement). `cascade: ['remove']` seul pour les relations `User→{Exercise,Workout,
  Routine,ContactThread}` : ces enfants sont toujours persistés indépendamment par leur propre service
  (ex. `ExerciseCreateService::create()` fait `$em->persist($exercise)` directement), le cascade persist
  depuis `User` ne servirait jamais — Doctrine Doctor flag ce cas comme "Bidirectional Association
  Inconsistency", c'est un faux positif connu du tool sur ce pattern.
- `performedAt` est `datetime_immutable`, sans timezone — **décision actée**, pas un oubli :
  `performedAt` représente une heure murale saisie par l'utilisateur ("séance à 8h"), pas un
  instant absolu. Passer en `datetimetz_immutable` ferait glisser la date d'un jour pour un
  utilisateur en fuseau extrême lors de la conversion UTC↔local. `datetimetz` reste réservé aux
  champs sécurité/audit (`lastLogin`, expiration de token) qui représentent un vrai instant
  absolu à comparer entre fuseaux. Doctrine Doctor signale ce mélange comme suspect
  ("Inconsistent Timezone Usage") — faux positif connu, ne pas y toucher. Traiter les nouvelles
  features de dates métier de la même façon (naive datetime), pour ne pas créer d'incohérence
  entre pages.
- Exercices publics (`isPublic = true`, `owner = null`) : jamais affectés par la cascade de
  suppression de compte utilisateur.
- **Routine utilisée = archivée, jamais supprimée** (`RoutineDeletionService`, même règle que
  `ExerciseDeletionService`) : ses séances gardent leur nom, l'historique n'est pas modifié. Une
  routine sans séance est réellement supprimée, et `onDelete: SET NULL` reste en filet (admin).
  Archivée : absente de « Mes routines » et du choix en création de séance, détail/édition en 404,
  visible dans l'onglet « Archivées » (présent seulement s'il en existe une, `?view=archived`) et le
  groupe du filtre de « Mes séances ». Son nom est libre (`UniqueEntity` inclut `archived`,
  `existsByNameForUser()` ne regarde que les actives) ; désarchiver est donc refusé (409) si une
  routine active porte ce nom (`RoutineRestoreService`), jamais de renommage automatique.

---

## Sécurité

En-têtes de sécurité (`X-Frame-Options: DENY`, `frame-ancestors 'none'`, `nosniff`,
`Referrer-Policy`, `Permissions-Policy`) posés par `SecurityHeadersListener` ; pas encore de CSP
complète (scripts/styles inline). HSTS est géré par Cloudflare. `trusted_proxies` (prod) liste les
plages Cloudflare : sans elles, `getClientIp()` renvoie l'IP du nœud Cloudflare et tous les
limiteurs par IP sont partagés entre visiteurs. Les options de cookie de session
(`cookie_secure`, `cookie_samesite`) restent déclarées explicitement : le cookie remember-me ne les
hérite que si elles sont écrites.

Sentry (`config/packages/sentry.yaml`, prod) ignore les 404 (`NotFoundHttpException`) : bruit des
robots qui sondent le site. Les chemins de sondage courants (`.env`, `.git`, `wp-`, `.php`…) sont
aussi bloqués par une règle WAF Cloudflare, configurée dans le tableau de bord, hors dépôt.

Un Voter par entité avec attributs `_VIEW`/`_EDIT`/`_DELETE` (ex. `WorkoutVoter`, `RoutineVoter`,
`ExerciseVoter`). Règle unique et centralisée : `$entity->owner === $user`. Jamais de vérification
de propriété dupliquée dans un controller. Pas de voter `_LIST` : une liste n'est pas une ressource
individuelle, `#[IsGranted('ROLE_USER')]` + filtre `owner` en repository suffisent.

Endpoints XHR (delete, etc.) vérifient `$request->isXmlHttpRequest()` — protection faible (header
falsifiable) mais barrière de base contre les appels directs, doublée d'une vraie validation CSRF
(voir ci-dessous).

**CSRF sur les endpoints de suppression** : `App\Controller\Trait\ValidatesDeleteRequestTrait`
(`denyUnlessXmlHttpRequest()` + `denyUnlessValidCsrfToken()`) centralise les deux contrôles,
utilisé par tous les controllers de suppression (`RoutineDeleteController`, `WorkoutDeleteController`,
`ExerciseDeleteController`, `SettingsAvatarDeleteController`, `ContactThreadDeleteController`).
Le token est généré via `csrf_token('<entité>_delete_' ~ entity.id)` en Twig, transmis en header
`X-CSRF-Token` par `assets/utils/delete_confirmation.js` (`sendDeleteRequest()`). Même en-tête pour les
uploads en `fetch` (avatar, photo de séance) via `ValidatesCsrfHeaderTrait` (que
`ValidatesDeleteRequestTrait` utilise), avec un identifiant fixe (`settings_avatar_upload`,
`workout_photo_upload` — à la création la séance n'a pas encore d'id). En test, jamais
régénérer le token via `CsrfTokenManagerInterface::getToken()` hors requête
(`SessionNotFoundException`) — le lire depuis le DOM déjà rendu via `Crawler`
(`FunctionalTestTrait::csrfTokenFromPage()`).

**Trace de compte supprimé** : `AccountDeletionService::purgeExpired()` enregistre l'email et
son hash SHA-256 dans `DeletedAccountTrace`, à la suppression effective du compte (pas à la
demande). L'email sert uniquement à l'admin (« Comptes supprimés », qui n'affiche plus le hash) ;
la détection de réinscription compare le hash (les traces d'avant 2026-10-22 n'ont pas d'email). Purgé 6 mois après cette suppression effective par
`app:deleted-account-trace:purge` (`DeletedAccountTracePurgeCommand`) — délibérément plus long que
la rétention du compte lui-même (30 jours), pour une fenêtre de détection de réinscription
réaliste. À la confirmation d'email (pas à l'inscription, cf. ci-dessous),
`DeletedAccountReregistrationNotifierService::notifyIfReregistration()` (appelé depuis
`UserRegistrationService::completeRegistration()`) compare le hash du nouvel email à
`DeletedAccountTrace` et, en cas de correspondance, crée un `ContactThread` (message interne,
même mécanisme que `RegistrationWelcomeThreadService`) **appartenant au compte admin**
(`ADMIN_USER_EMAIL`, même paramètre env que le fil de bienvenue) plutôt qu'un email — apparaît
comme non lu dans la messagerie de l'admin. Ne bloque jamais l'inscription.

**Vérification d'email obligatoire** (`symfonycasts/verify-email-bundle`, pas de config dédiée —
contrairement à `reset-password-bundle`, ce bundle ne persiste rien en base, tout est dans un lien
signé avec expiration embarquée, 1h par défaut). `User::$isVerified` (défaut `false`) bloque le
login via `BlockedUserChecker::checkPreAuth()` (même classe que le blocage de compte, un seul
`user_checker` par firewall) — message dédié `security.account_not_verified`.
`UserRegistrationService::registerUser()` ne fait que créer le compte + envoyer l'email de
confirmation (`EmailVerificationService::sendConfirmationEmail()`) ; **aucune connexion auto**, pas
de fil de bienvenue, pas de check anti-réinscription à ce stade — tout ça est déplacé dans
`completeRegistration()`, déclenché uniquement par `EmailVerificationController` au clic sur le
lien. `VerifyEmailHelperInterface::validateEmailConfirmationFromRequest()` n'étant pas déclarée sur
l'interface (seulement `@method` sur la classe concrète `VerifyEmailHelper`, pour compat BC),
`EmailVerificationService` type-hint la classe concrète tout en forçant l'autowiring sur l'alias
public de l'interface via `#[Autowire(service: VerifyEmailHelperInterface::class)]` — évite
`validateEmailConfirmation()` (dépréciée depuis 1.17). `generateSignature()` a besoin de `'id'`
explicitement dans `$extraParams` (sinon absent de l'URL générée, faute d'erreur silencieuse à
l'usage) et de `'_locale'` pour respecter le préfixe de route obligatoire. Comptes fixtures créés
via `UserFixtures::createUser()` : toujours `isVerified = true` (jamais concernés par ce flux).

---

## Patterns transversaux éprouvés

### SEO
- `<html lang>` suit la locale de la requête (bloc `html_lang` de `base.html.twig`, surchargé par la
  page d'erreur avec sa locale résolue). Description + Open Graph (+ `og:locale`, `twitter:card`) dans
  le bloc `seo` (`partials/_common/_seo_meta.html.twig`), **jamais dans le bloc `meta`** : des pages le
  remplacent (ex. `turbo-cache-control` en création de séance). Description par défaut
  `seo.description` (domaine `brand`) ; une page donne la sienne en définissant le bloc
  `meta_description` (ex. inscription). Titres : filtre `format_title` (« Connexion | Enurus »).
- Fonctions Twig de `SeoExtension` : `canonical_url()` (bloc `canonical` : `<link rel="canonical">` +
  `og:url`, URL de route **sans paramètres de requête** — un lien `?invitation=` ne crée pas de
  doublon), `locale_alternates()` (bloc `hreflang`), `og_locale()`. Page d'erreur : blocs `canonical` et
  `hreflang` vidés. Calculs dans `LocaleAlternateUrlGenerator`, partagés avec le sitemap.
- `hreflang` : 8 langues + `x-default` (racine `/` pour l'accueil, version anglaise ailleurs).
- **Pages au contenu non traduit** (`LocaleAlternateUrlGenerator::FRENCH_ONLY_ROUTES`, les CGU) :
  servies dans les 8 langues mais `canonical` vers la version française, aucun `hreflang`, seule la
  version française au sitemap — sinon 8 pages identiques mal étiquetées pour Google.
- Bloc `robots` (vide par défaut) = `noindex` sur les pages de compte : connexion, vérification
  d'email, mot de passe oublié. L'inscription reste indexée.
- `public/robots.txt` statique (exclut `/admin` et `/*/_components`, pointe vers le sitemap de
  `https://enurus.com` en dur — fichier statique, il ne peut pas lire le domaine).
- `/sitemap.xml` (`SitemapController`, `src/Controller/Seo/`, **hors préfixe de locale** comme l'admin,
  cf. `config/routes.yaml`) : `SitemapController::PUBLIC_ROUTES` × 8 langues (une seule entrée pour
  une page non traduite). Nouvelle page publique à indexer = l'ajouter à cette liste ; jamais la
  connexion.
- **Paramètres de route différents selon la langue** (slug traduit) : implémenter
  `LocalizedRouteParameters` (tag auto) ; `LocaleAlternateUrlGenerator` l'applique au `hreflang`,
  au `x-default`, au sitemap et au sélecteur de langue public (`home/_language_menu`, qui suit
  `locale_alternates()`).

### Fiches exercices publiques (`/{_locale}/exercices`, chemin traduit)
- Pages publiques pour le SEO, hors bibliothèque privée : index par muscle principal
  (`ExerciseGuideIndexController`) et fiche par exercice (`ExerciseGuideShowController`), lien
  « Exercices » dans l'en-tête public (`home/_header`, aussi utilisé par l'accueil).
- **Structure** dans `ExerciseGuideCatalog` (étapes, erreurs, variantes), **textes** dans le domaine
  `exercise_guide` sous la clé de l'exercice (`bench_press_bar.steps.1`…), ×8 langues. Un exercice
  absent du catalogue n'a pas de page (404, absent du sitemap) : on publie par lots, jamais de page
  vide. `ExerciseGuideTranslationsTest` vérifie chaque clé déclarée dans les 8 langues **et rien de
  plus**, et l'unicité des slugs.
- **Slug = nom traduit passé au slugger** (`ExerciseGuideSlugger`, aucune traduction en plus) :
  renommer un exercice public change l'adresse de sa fiche. Un slug d'une autre langue = 404.
- Variante liée seulement si elle a sa propre fiche, sinon nom simple. Connecté : « Voir mon
  historique » (`app_exercise_history`) au lieu de l'inscription. Silhouette masculine (pas de genre
  sans compte), coloriée par `workout--show--muscles`.
- **Sentry rend les réponses privées en prod** : `Sentry\SentryBundle\EventListener\LoginListener` lit
  l'utilisateur connecté sur `kernel.request` (prod seulement, absent en test), la session est consultée
  et Symfony pose `Cache-Control: max-age=0, must-revalidate, private` même pour un visiteur anonyme.
  Toute réponse publique et cacheable (ex. `/sitemap.xml`) doit être sur une route `stateless: true`,
  que ce listener ignore. Invisible en test : vérifier l'option de route, pas seulement l'en-tête.

### Page d'accueil publique
- `/{_locale}/` = `HomeController` (`app_home`), public, redirige vers le dashboard si connecté ;
  `/` y mène via `LocaleRedirectListener` (langue du navigateur). La connexion (`app_login`) a un
  chemin traduit (`/login`, `/connexion`, `/anmelden`…) : en test, jamais `/fr/` pour la connexion.
- Templates `home/*`, domaine de traduction `home`. Sections : `_hero`, `_features` (une carte par
  clé, visuel dans `home/feature/_<clé>.html.twig`, textes `home.features.<clé>.*`), `_levels`,
  `_faq`, `_call_to_action`. Visuels = données fictives ; silhouettes coloriées par le contrôleur
  `workout--show--muscles`. Ajouter une fonctionnalité = une clé dans la liste de `_features` + son
  visuel + ses textes ×8 langues.
- Ne promettre dans le texte que ce qui existe (ex. aucun signal de décharge/deload n'est envoyé).
- Sélecteur de langue avec drapeaux **SVG** (`assets/images/flags/`, copiés de `flag-icons`, MIT,
  licence à côté), jamais en emoji : Windows et certains Firefox/LibreWolf ne les affichent pas.
  Pays du drapeau = `LocaleAllowedEnum::flagCountryCode()` (`en` → `gb`).

### Email de nouveau message
- `AdminMessageEmailNotifier` : un seul email, sans sujet ni contenu du message, pour une diffusion, un
  sondage, un message direct ou une réponse de l'admin (pas une réponse dans son propre fil, ni le fil
  de bienvenue). Coupé par `User::$emailOnAdminMessage` (Réglages › Notifications, actif par défaut).
  Rien pour un compte non vérifié, bloqué ou en suppression, ni pour un admin (carte absente, route
  en 404). Il ne laisse remonter **aucune** exception :
  dans `SendContactBroadcastMessageHandler`, un retry Messenger après le flush recréerait tous les fils.
- `LoginSuccessListener` mène au tableau de bord, sauf si la page demandée était un fil
  (`ContactThreadLoginTarget`, lien de l'email). Symfony a retiré la page de la session quand
  `LoginSuccessEvent` est émis : elle se lit dans la redirection de `$event->getResponse()`.
- Transport `async` limité à 5 messages/seconde (`rate_limiter: messenger_async`) : Resend refuse au-delà
  de 10 requêtes/seconde par équipe, et 3 retries rapprochés enverraient les emails dans la file `failed`.

### Formulaires
- FormType Symfony complet pour toute validation non-triviale ou réutilisée (mot de passe, workout).
- Pas de FormType pour des scalaires uniques auto-save en AJAX (ex. champs du profil réglages) —
  validation manuelle via `ValidatorInterface`, `csrf_token()` généré statiquement en Twig.
- **Toute la config structurelle d'un formulaire** (action, `csrf_token_id`, attributs Stimulus)
  vit dans `configureOptions()`, jamais répétée en Twig.
- `mapped: false` + DataTransformer pour les inputs complexes (JSON caché → Collection d'entités).
  Le hidden input ne reçoit **jamais** de valeur pré-remplie via l'option `'data'` en édition — le
  JS l'initialise seul depuis le DOM existant, pour éviter les doubles appels `transform()`.
- `PRE_SUBMIT` listener sur `CollectionType` pour peupler dynamiquement les entrées ajoutées en JS
  (Symfony ignore ce qu'il ne connaît pas à l'init du form). Vérifier `has()` avant `add()` en édition.
- `render_rest: false` supprime le token CSRF → toujours `{{ form_row(form._token) }}` explicite
  avant `form_end`.
- `csrf_token_id` fixe et identique entre form et JS quand un controller Stimulus (Symfony UX)
  remplace le token de façon asynchrone — sinon vérif serveur KO sur soumission `fetch`.

### Upload de fichiers
- `ImageUploadService` générique (ne connaît ni Workout ni User), paramétré par `$context`
  (sous-dossier) + `$ownerId`. UUID v4 comme nom de fichier stocké (empêche collision et path
  traversal). `writeStream`, jamais `write` (fichiers 5 Mo).
- Toute image uploadée est ré-encodée par `ImageMetadataStripper` (GD) avant stockage : plus
  aucune métadonnée (EXIF/GPS des photos de téléphone) dans des fichiers publics, orientation EXIF
  appliquée aux pixels. `ext-gd` et `ext-exif` sont donc des dépendances de prod (`require`).
- Service métier dédié par entité (`WorkoutPhotoService`, `UserAvatarService`) qui orchestre :
  remplace, persiste le nouveau chemin, **supprime l'ancien fichier après le flush** (si le flush
  échoue, l'ancien fichier est préservé).
- Validation double couche : front (MIME `file.type` + taille `file.size`, jamais codés en dur —
  dérivés de `data-*` attributes) et back (`#[MapUploadedFile]` + `Assert\File`, MIME réel via
  `finfo`, pas l'extension).
- `ImageConstraints` : constantes partagées back/front (taille max, MIME autorisés), single source
  of truth — jamais de valeur dupliquée en dur côté Twig.
- Chemins stockés en base = **relatifs**, jamais une URL publique.
- **Photo de séance coupée par défaut** (`FeatureSetting::workoutPhotoUploadEnabled`, ligne unique
  seedée à `false` par migration, interrupteur admin « Fonctionnalités ») : personne ne l'utilisait,
  le code reste actif et testé. Coupé → zone photo absente en création/édition, upload en 404,
  point de l'Aide sans la photo (ICU `select` sur `photo`) ; une photo existante reste affichée et
  supprimable. Nouvelle fonctionnalité à rendre pilotable = nouvelle colonne de `FeatureSetting`.
  En test : `SwitchesFeatureSettingTrait::switchWorkoutPhotoUpload()`.
- `AttachesContactImageTrait` (`src/Service/Contact/`) : logique d'attache d'image optionnelle à
  un `ContactThreadMessage`, partagée entre `ContactThreadService::create()` et
  `ContactThreadReplyService::reply()` — la garde de nullité sur l'id de l'auteur reste dans
  chaque service appelant (le trait reçoit `$ownerId` déjà résolu, pas l'entité `User`).

### Requêtes Doctrine
- **Ne jamais `setMaxResults()` sur une requête avec JOIN sur une collection one-to-many** — le
  LIMIT s'applique aux lignes SQL, pas aux entités → perte silencieuse de données. Utiliser une
  sous-requête DQL corrélée à la place (déjà fait pour le tonnage).
- **Tout l'historique d'un utilisateur (export CSV/JSON) = lecture par lots**
  (`WorkoutExportRepository::iterateByUser()` : identifiants d'abord, puis lots de 100 chargés par
  `IN`, `clear()` après chaque lot), jamais un `getResult()` global : mémoire constante, sinon la
  limite PHP de Scalingo (196 Mo) saute avec quelques années d'historique. Fichier préparé en entier
  dans un fichier temporaire (`WorkoutExportFileGenerator`) avant l'envoi : une erreur donne une
  vraie 500, jamais un fichier coupé. Mesuré sur 1 000 séances / 24 000 séries : ~4,5 s (hydratation
  Doctrine), ~10 Mo au-dessus du noyau (contre 60-75 Mo en lecture globale).
- PR (poids max) calculé sur `weight` seul, jamais `weight × reps` — convention musculation.
- Requêtes PR/reps liées au poids (`ExerciseSetRepository::findMaxWeight...`, `findMaxReps...`)
  filtrent sur `e.measurementType = :weightRepsType` (jamais `!= :timeType`) — depuis l'ajout de
  `DISTANCE`, exclure uniquement `TIME` laisserait passer les exercices `DISTANCE` à tort, le poids
  y étant lui aussi une charge additionnelle optionnelle, pas la métrique de record.
- Muscles d'un workout dédupliqués en PHP : `PRIMARY` si primaire dans au moins un exercice.
  Tri primaires→secondaires en repository.
- Toutes les données lourdes précalculées dans le controller, passées à la vue en maps indexées —
  zéro requête N+1, zéro logique de calcul en Twig.
- **`WorkoutRepository` scindé par responsabilité** (ex-625 lignes/15 méthodes) : `WorkoutRepository`
  garde le cœur entité (`countByUser`, `findLatestByUser`, `findByUserPaginated`) et reste seul
  `ServiceEntityRepository<Workout>` ; `WorkoutMuscleRepository` (muscles sollicités + SVG,
  non-final car stubbé par `DashboardMuscleDistributionServiceTest`), `WorkoutTonnageRepository`
  (tonnage) et `WorkoutStatsRepository` (comptages/dates/totaux exercices-reps) sont de simples
  services injectés avec `WorkoutRepository` pour réutiliser `createQueryBuilder('w')` — pas de
  vrais repositories Doctrine, la convention de nom `...Repository` est gardée par cohérence.

### Pagination (KnpPaginatorBundle)
- Composant Twig partagé `templates/_pagination/_pagination.html.twig` (+ `_selector`,
  `_previous_page`, `_page_number`, `_next_page`) utilisé par Mes séances, Mes routines et
  Messagerie — mêmes variables partout : `pagination` (`PaginationInterface`), `route` (nom de
  route), `routeParams` (map de paramètres additionnels, ex. filtres date/type ; `{}` si aucun),
  `limitAllowed` (int[] du sélecteur "par page"). Fenêtre glissante native de Knp
  (`pagination.paginationData`, `page_range: 5` dans `config/packages/knp_paginator.yaml`), pas de
  calcul d'ellipsis fait main.
- Boutons "première page"/"dernière page" affichés uniquement quand la fenêtre glissante ne couvre
  pas déjà cette borne (`data.firstPageInRange > 1` / `data.lastPageInRange < data.last`, valeurs
  déjà fournies par `paginationData` — aucun changement de repository/controller nécessaire). Même
  logique côté JS Bibliothèque (`firstBtnTarget.hidden` / `lastBtnTarget.hidden`).
- Les repositories exposant une liste paginable retournent un `QueryBuilder` (jamais `getResult()`),
  y compris quand la requête fait un `JOIN` `addSelect` sur une collection one-to-many (ex.
  `ContactThreadRepository::findByOwnerOrderedByActivity` avec les messages) : le subscriber
  Doctrine ORM de Knp enveloppe la query dans `Doctrine\ORM\Tools\Pagination\Paginator` avec
  `fetchJoinCollection: true` par défaut, qui gère correctement LIMIT/OFFSET sur les lignes jointes
  — contrairement à un `setMaxResults()` manuel (règle ci-dessus).
- Bibliothèque (Exercise) reste une exception volontaire : pagination client-side en JS
  (`assets/controllers/exercise/list_controller.js`), dataset borné (référentiel public + exercices
  perso d'un seul user). Le rendu de sa fenêtre de pages (`#computePagesInRange`) reproduit à la
  main l'algorithme de `SlidingPagination::getPaginationData()` (même fenêtre de 5, même
  comportement aux bornes) pour une cohérence visuelle avec les 3 listes server-side, sans
  dupliquer leur mécanisme serveur.

### SVG / silhouette musculaire
- Composant : `{% include 'SVG_BODY/' ~ gender.value ~ '/front.html.twig' %}` (+ `/back.html.twig`).
- Couleurs réelles du projet (celles de la création d'exercice, **source de vérité**) : primaire
  `#f43f5e` (rose), secondaire `#06b6d4` (cyan, `rgb(6,182,212)` — même token que `--color-cyan-ft`,
  pas de 3ᵉ teinte dédiée). Posées en CSS sémantique, pas inline.
- Coloriage piloté par un controller Stimulus recevant les `svgIds` en `data-*-value` JSON
  (ex. `workout--show--muscles` : `data-...-primary-value` / `-secondary-value`).
- **3 propriétés CSS obligatoires** sur le `g` SVG : `fill`, `stroke`, ET `color` (les SVG utilisent
  `fill: currentColor`, sans `color` explicite l'héritage ne marche pas).
- Fichiers SVG female contiennent des typos connues dans leurs ids (`later-head-triceps`,
  `upper-trapzeius`) — ne pas "corriger" innocemment sans vérifier tous les usages.

### Frontend / Stimulus
- Classe JS pure (non-Stimulus) plutôt qu'un controller surchargé, quand une logique complexe doit
  être extraite (ex. `NoteModalManager` reçoit `application` Stimulus en constructeur).
- Membres privés ES2022 (`#methode`) pour l'encapsulation stricte.
- Bouton hors de la hiérarchie DOM d'un controller Stimulus → `data-action` ne fonctionne pas.
  Attacher un listener par `id` dans `connect()`, ré-attacher via l'event `turbo:load`.
- Sélecteurs DOM sur des conteneurs dont les enfants portent le même `data-*` qu'un sous-élément
  → toujours `:scope > [data-x]`, jamais `querySelectorAll` nu.
- `form.reportValidity()` explicite en tout début de handler si une soumission passe par
  `fetch`/`FormData` manuel — ce chemin contourne toujours la validation HTML5 native.
- Toute mutation d'état partagé (ex. état `disabled` d'un bouton selon plusieurs conditions) doit
  passer par un point central unique — jamais plusieurs endroits qui écrasent l'état indépendamment.
- Messages d'erreur/succès toujours transmis en `data-*-value` traduits depuis Twig, jamais codés
  en dur dans le JS (compatibilité i18n).
- Toast SweetAlert2 (`assets/utils/toast.js`, `showSuccessToast()`) plutôt qu'un feedback visuel
  DOM custom — pattern uniforme sur tout le projet.
- Cache AssetMapper : si un `console.log` fraîchement ajouté n'apparaît jamais malgré un controller
  qui se connecte bien, suspecter le cache avant la logique (`asset-map:compile` + vidage cache navigateur).
- **flatpickr** (`assets/controllers/workout/date-picker_controller.js`) pose `readonly` sur l'input
  tant que `allowInput` n'est pas explicitement activé (comportement par défaut, volontaire pour
  forcer la saisie via calendrier) — un champ `readonly` est barré de la validation de contrainte
  HTML5 par la spec W3C, donc `required` + `form.reportValidity()` ne s'y déclenchent jamais, même
  si le HTML généré côté serveur ne montre pas `readonly` (ajouté par flatpickr au runtime, invisible
  en vue source). Pour tout champ requis piloté par flatpickr : garde JS explicite (SweetAlert dédiée,
  même pattern que `workout.error.no_exercise`) plutôt que de compter sur la validation native. Idem
  côté Playwright : `.fill()` échoue son check d'editability sur ce champ — utiliser
  `input._flatpickr.setDate(date, true)` (cf. `tests/e2e/helpers.ts:fillDatePicker()`), qui déclenche
  un vrai `change`/`input` DOM comme une sélection manuelle.
- Thème CSS d'une lib importée en JS (ex. `import 'flatpickr/dist/flatpickr.min.css'`, même pattern
  que Quill) : ce CSS s'injecte après les `<link>` statiques du `<head>`, donc après tout thème
  custom qui le précède — à spécificité égale, la lib gagne la cascade. Surcharges en `!important`
  dans le fichier de thème custom (`assets/styles/date-picker.css`), pas de contournement plus propre
  trouvé pour ce cas précis.

### Performance (chargement des pages)
- Contrôleurs Stimulus **chargés à la demande** (`/* stimulusFetch: 'lazy' */` en 1re ligne, ou
  `"fetch": "lazy"` dans `assets/controllers.json` pour les paquets UX) dès qu'ils tirent une grosse
  bibliothèque (Quill, SortableJS, flatpickr, driver.js, html-to-image, Chart.js, Live) ou ne servent
  qu'à l'admin : sinon toute l'application est chargée sur chaque page, accueil compris.
- **Exception** : un contrôleur qui écoute sur `window` un événement émis par un autre contrôleur dès
  sa connexion reste chargé d'emblée (ex. `exercise-controller.js`, `workout/edit/exercise_controller.js`
  écoutent `exercise:selected` de `workout/draft_controller.js`) — chargé à la demande, il n'est pas
  encore branché et l'événement est perdu (séance en cours non restaurée, vu en e2e).
- Polices **hébergées sur le site** (`assets/fonts/`, `assets/styles/fonts.css`, issues de
  `@fontsource`, OFL), jamais Google Fonts : bloquant, et adresse IP des visiteurs envoyée à Google.
  Latin + latin-ext (polonais) ; les deux polices du premier écran préchargées dans `base.html.twig`.
- Logos affichés à l'écran en **WebP** redimensionné au double de leur taille d'affichage
  (`enurus_logo.webp`, `enurus_logo_horizontal.webp`) ; le PNG reste pour `og:image`, les emails et
  les images partagées (capture html-to-image). Drapeau espagnol = drapeau civil (sans armoiries,
  80 Ko → 181 o).

### CSS / Tailwind v4
- `!important` = **suffixe** (`hidden!`), pas préfixe (`!hidden` = syntaxe v3 invalide).
- Toute classe arbitraire avec une **virgule** (`grid-cols-[minmax(0,1fr)_380px]`, certains
  `rgba()`) casse le parser de candidats Tailwind v4 → fragile, à vérifier immédiatement (`grep`
  dans `var/tailwind/app.built.css`, pas le fichier source `assets/styles/app.css`).
- Classes Tailwind avec variables CSS custom non résolues en JIT dans ce contexte → classes
  sémantiques dans un `.css` dédié avec valeurs hex directes.
- **Jamais de classe Tailwind construite par interpolation Twig** (`class="w-{{ width|default(5) }}"`,
  `class="text-{{ color }}"`) — Tailwind scanne le texte source des fichiers, il ne peut pas
  résoudre une variable Twig, donc la classe finale (`w-3.75`, `text-[#4a5568]`, etc.) n'apparaît
  jamais comme chaîne littérale contiguë et n'est **jamais générée** dans le CSS compilé. Symptôme :
  élément (souvent une icône SVG) à la taille par défaut du navigateur (~300×150px), cassant toute
  la mise en page — `rm -rf var/cache` / `castor assets` / redémarrage du serveur ne corrigent rien
  car le bug est dans la détection de candidats Tailwind, pas dans un cache. Déjà rencontré sur
  `templates/partials/_svg/*.html.twig` (props `width`/`height`/`color`) : corrigé via
  `@source inline("...")` dans `assets/styles/app.css` qui force la génération des classes
  utilisées dynamiquement. Toute nouvelle valeur numérique ajoutée à un de ces partials doit être
  ajoutée à la liste `@source inline(...)`, sinon même symptôme.
- Fichier `.css` dédié réservé aux pseudo-éléments, keyframes, états dynamiques JS — sinon
  Tailwind-first partout.
- `_base_dashboard.html.twig` pose volontairement `overflow-hidden` deux fois (wrapper + `<main>`)
  — chaque page doit fournir son propre scroll via un wrapper `<div class="flex-1 overflow-y-auto">`
  dans son bloc `state`.
- **Padding bas mobile d'une page = `max-md:pb-4`**, `max-md:pb-20` si la page a une barre d'action
  fixe au-dessus de la barre du bas (création/édition de séance). `<main>` réserve déjà la place de
  la barre du bas (`max-md:pb-20`) : l'ancien `max-md:pb-[160px]` s'y ajoutait et laissait ~170 px de
  vide. Garde-fou dans les deux sens (rien de masqué, pas de grand vide) :
  `tests/e2e/bottom-space-mobile.spec.ts`.
- **Input `peer sr-only` (interrupteurs, radios custom) → toujours `relative` sur son `<label>`
  parent.** `sr-only` = `position: absolute` : sans parent positionné, l'input se positionne par
  rapport au `<main class="overflow-hidden relative">` et ne suit pas le scroll du wrapper
  `overflow-y-auto`. Au clic, le focus fait défiler `<main>` (un `overflow-hidden` reste défilable
  par le focus) : écran noir sur mobile, seule la barre du bas fixe reste visible. Test de
  non-régression : `tests/e2e/settings-toggle-mobile.spec.ts`.

### Tests
- Pattern `FunctionalTestTrait`, un seul `static::createClient()`/`login()` par test, jamais deux.
  `static::getContainer()` **toujours après**, jamais avant.
- Fixtures dédiées par scénario de test, via `getReference()` + `UserFixtures::REFERENCE_PREFIX`.
- `createMock()` uniquement si on vérifie un appel précis (`expects(self::once())`), `createStub()`
  sinon.
- CSRF en test : lire le token depuis le DOM déjà rendu via le Crawler, jamais régénérer via
  `CsrfTokenManagerInterface::getToken()` hors requête (`SessionNotFoundException`).
- Rate limiter en test : `ArrayAdapter` avec déclaration de service manuelle + `autoconfigure:
  false` — sinon Symfony le reset après **chaque requête** en env test via `ResetInterface`.
- `ImageTestHelper` : toujours créer de vrais fichiers image (`imagecreatetruecolor`) dans les
  tests d'upload — Symfony valide le MIME réel via `finfo`.
- **Jamais `findOneBy(..., ['performedAt' => 'DESC'])` pour retrouver "le workout qu'on vient de
  créer".** `performedAt` est une donnée métier saisie par l'utilisateur, pas un horodatage de
  création — un `Workout` fixture peut porter la même date (voire une heure plus tardive) que celui
  tout juste soumis par le test, et passer devant en tri `DESC` (piège déjà documenté côté fixtures :
  `WorkoutFixtures::generateDates()` pioche des jours **aléatoires**, dont potentiellement
  aujourd'hui). Un tri secondaire `'id' => 'DESC'` ne corrige rien tant que `performedAt` reste la
  clé primaire du tri : il ne s'applique qu'en cas d'égalité stricte sur `performedAt`, jamais entre
  `2026-07-14 00:00:00` (soumis par le test) et `2026-07-14 15:30:00` (fixture du jour). La seule
  clé fiable pour "le plus récemment créé" est `'id' => 'DESC'` **seul** : les entités utilisent
  `UuidGenerator` configuré en **UUIDv7** (chronologiquement ordonnable), donc l'`id` reflète l'ordre
  réel d'insertion indépendamment de `performedAt`.
- **Ne jamais mettre `final` sur une classe stubbée/mockée via `createStub()`/`createMock()`** dans
  un test unitaire — PHPUnit génère un double en sous-classant la classe cible, ce qui échoue
  silencieusement (`unresolvableReturnType` côté PHPStan) si elle est `final`. Vérifier
  `grep -rn "createStub(\|createMock(" tests` avant d'ajouter `final` à un repository ou service.
- **`messenger.transport.async` (route de `SendEmailMessage`) n'est pas fiable à interroger dans un
  test fonctionnel** : le DSN pointe une vraie table Doctrine (`doctrine://default?auto_setup=0`,
  aucun override en `.env.test`), pas un `InMemoryTransport` — un worker `messenger:consume`
  concurrent sur la machine peut déjà avoir consommé le message avant l'assertion, rendant le
  compte de messages instable. Tester la logique métier d'envoi au niveau du service (mock
  `EmailInterface`) plutôt qu'en comptant les messages du transport dans un test d'intégration.

### PHPStan (niveau 9)
- `json_encode(..., JSON_THROW_ON_ERROR)` plutôt que `if (false === ...)`.
- `json_decode()` + usage direct → type guards explicites (`is_array`/`is_string` + `throw new
  \LogicException`) plutôt que `assertIsArray()` si l'extension `phpstan-phpunit` est absente.
- Jamais de `@phpstan-ignore`. Objets de vue lus **uniquement** par Twig (Twig Components, écrans
  `src/Service/YearInReview/Screen/*`) : exemptés de « Property is never read » dans
  `tools/phpstan/phpstan.dist.neon` (le dead-code detector ne lit pas les templates).
- Enum backed n'a **pas** de `__toString()` — toujours `.value` explicite en Twig.

### Symfony LSP (`castor symfony-lsp`)
- Détecte ce que PHPStan ne peut pas voir : noms de route, templates Twig, clés de traduction,
  bus/transport Messenger, entrypoints AssetMapper, options de FormType — toutes des strings
  résolues à l'exécution. Intégré dans `qa()` (donc pre-commit Captain Hook + CI), boot complet de
  l'appli (pas `--source-only`, plus précis), traductions activées (`.symfony-lsp.json`,
  `translationDiagnostics: true`).
- **`translation.domain_not_found` exclu du `--fail-on`** (visible mais non bloquant) : faux
  positif systématique sur tous les `Admin/*CrudController.php`, qui appellent une méthode privée
  `trans(string $key, array $params = [])` (domaine fixé en dur, ex.
  `DashboardController::trans()`) que l'outil ne résout pas statiquement — il suppose le domaine
  par défaut `messages`, inexistant dans ce projet (un fichier de traduction = un domaine). Ne pas
  ajouter `translation.domain_not_found` au `--fail-on` de `castor.php::symfonyLsp()` tant que ce
  pattern de wrapper `trans()` existe dans les CRUD admin.
- **Annotation d'ignore ponctuelle** : `# @symfony-lsp-ignore <code>` (YAML/PHP) ou
  `{# @symfony-lsp-ignore <code> #}` (Twig) juste au-dessus de la ligne concernée — pour un faux
  positif isolé, jamais pour un pattern récurrent (auquel cas exclure le code du `--fail-on`
  plutôt que multiplier les annotations). Utilisé sur `config/packages/messenger.yaml` (transport
  `broadcast_test` déclaré sous `when@test`, non résolu par l'outil en environnement `dev` — bug
  connu de non-respect des blocs `when@env`) et sur les 4 appels `trans({}, 'navigation')` de
  `exercise/{create,edit}/index.html.twig` (cf. règle ICU ci-dessous).
- Fichier de config du binaire : `.symfony-lsp.json` (avec le point, pas `symfony-lsp.json`).

---

## Fixtures existantes (`UserFixtures` / `WorkoutFixtures`)

```php
WORKOUT_USERS = [
    ['email' => 'user-fixture-11-workout@test.com', 'count' => 11, 'spreadDays' => 42],
    ['email' => 'user-fixture-26-workout@test.com', 'count' => 26, 'spreadDays' => 90],  // female
    ['email' => 'user-fixture-51-workout@test.com', 'count' => 51, 'spreadDays' => 180], // unit = LBS
]
```
Mot de passe fixture universel : `pass_1234`. Référence : `UserFixtures::REFERENCE_PREFIX . email`.
`WorkoutFixtures::generateDates()` pioche des jours **aléatoires** dans la fenêtre `spreadDays` —
rien ne garantit qu'une séance tombe pile à la date la plus ancienne. Pour tester une frontière de
palier précise, préférer des dates fixes en dur.

---

## Roadmap V1 (feature-complete pour lancement public)

Chantiers à discuter/planifier avant l'annonce publique. Pas d'ordre de priorité figé.

**Chantier en cours : résumé annuel « Ton année »** (5 PR : données/calcul → page + nav → écrans →
email + bandeau → partage mobile). Règles actées :
- **Chiffres figés** : `YearInReview` (une ligne par user et par année) stocke un snapshot JSON de valeurs
  brutes (kg, ids, clés d'enum, noms d'exercices — clé de traduction si public), calculé **une seule fois**
  le 16 décembre à 00h heure de Paris (`MaintenanceSchedule` → `GenerateYearInReviewsMessage`), sur les
  séances du 1er janvier au 15 décembre. Jamais recalculé ensuite (`YearInReviewGenerator` idempotent),
  éligibilité (≥ 5 séances, `YearInReview::MINIMUM_WORKOUT_COUNT`) comprise. Langue et unité à l'affichage.
- **Annonce** : email sans aucun chiffre le 16 décembre **à 7h** Paris (`AnnounceYearInReviewsMessage`,
  `YearInReviewAnnouncer` : une fois, `emailedAt`, opt-out `User::$emailOnYearInReview`), rattrapé par le
  handler de génération si 7h est passé ; `app:year-in-review:announce` pour le manuel/dev. Bandeau du
  dashboard propre (`YearInReviewBannerState`) jusqu'au 31 janvier, masqué à l'ouverture ou à la croix.
- **Toute date du résumé passe par `YearInReviewCalendar`** (`FIRST_YEAR = 2026`, pas de rétroactif).
  Avant publication, rien n'existe côté utilisateur : lien absent, routes en **404**, section d'Aide
  masquée. Écrans : `/mes-resumes/{year}` (404 si non publié, sans résumé ou non éligible ; 1re
  ouverture = `seenAt`), un objet de vue par écran (`YearInReviewScreensBuilder`, écran sans donnée
  omis), un partial `year_in_review/show/_screen_<type>`. Navigation story : contrôleur
  `year-in-review--story` + classe pure `StoryTimer` (5 s/écran, `SCREEN_DURATION_MS`), mode story
  posé par `data-story="on"` sur la racine → variantes `group-data-[story=on]:` (descendants) et
  `data-[story=on]:` (racine elle-même) ; sans JS, écrans empilés. Partage (mobile seulement, `(pointer: coarse)` +
  fichier partageable) : `year-in-review--share` copie l'écran courant dans un cadre hors-écran
  405 × 720 (capturé à ×8/3 → 1080 × 1920, défs SVG des badges incluses dans le cadre), aperçu puis
  partage au 2e tap (Safari exige un geste juste avant `navigator.share`) ; capture/partage communs
  avec la carte de séance dans `assets/utils/share_image.js`. Lien « Mes résumés » et point bleu (cyan, résumé éligible non ouvert : `seenAt` null) :
  `YearInReviewNavigationState`, seul point de vérité pour la sidebar, le panneau « Plus » et les 404.
- **Prévisualisation en dev** : `YEAR_IN_REVIEW_FAKE_NOW="2026-12-17 10:00"` dans `.env.local` (lu
  uniquement sous `when@dev`, via `YearInReviewClockFactory` → service `app.year_in_review.clock`), puis
  `app:year-in-review:generate 2026 --user=user-fixture-year-in-review@test.com`. Fixture
  `YearInReviewFixtures` = dev only (séances futures volontaires, jamais chargées en test). En test :
  `ClockSensitiveTrait::mockTime()`.

#24 (page d'historique par exercice) a été implémenté —
`ExerciseVoter::VIEW`, `ExerciseSetRepository::findSessionHistoryForExerciseAndUser()`,
`ExerciseHistoryDataService`/`ExerciseHistoryChartBuilder`, `ExerciseHistoryController` (route
`/bibliotheque/exercice/{id}/historique`, 8 locales), templates `exercise/history/*`, traductions
`exercise.history.*`.

---

## Backlog (post-V1 / infra)

| # | Item |
|---|------|
| 23 | Résilience afflux massif (scénario "influenceur", ~100k inscriptions/jour) — décision actée : palier payant Resend dès le lancement (le gratuit, 3000 emails/mois, bloquerait la vérification d'email obligatoire en cas de pic). À anticiper le moment venu : dimensionnement Postgres Scalingo, nombre de workers `messenger:consume` (un seul actuellement), scaling des containers. |
| 25 | **Images redimensionnées (perf mobile)** — photos de séance et avatars servis en taille originale, sans `srcset`/thumbnail. Mis de côté (2026-08-19) : Cloudflare Image Resizing (`/cdn-cgi/image/`) nécessite le plan Pro (~20$/mois), pas justifié à la volumétrie actuelle. À reconsidérer si la base d'utilisateurs grossit — soit repasser sur Cloudflare Pro (archi déjà pensée : filtre Twig `storage_url_resized` à côté de `storage_url` dans `StorageUrlExtension`), soit resize à l'upload dans `ImageUploadService`/`WorkoutPhotoService`. |

---

## Traductions — pièges connus

- `#` dans une valeur YAML démarre un commentaire → **toujours quoter** (`"..."`) toute valeur
  contenant `#`. À vérifier systématiquement dans les 8 fichiers de langue.
- Format ICU partout (`{name}`), sauf `validators.xx.yaml` qui garde `{{ limit }}`.
- Apostrophe juste avant une variable ICU (`d'{brand}`) : elle désactive la variable, qui s'affiche
  telle quelle. Toujours la doubler (`d''{brand}`).
- Polonais : 4 formes de pluriel requises (`=1`, `few`, `many`, `other`).
- Clés alphabétiquement triées.

---

## Commandes utiles

- Projet Composer/AssetMapper pur.
- `php bin/console asset-map:compile` — recompiler après modif JS non détectée (cache AssetMapper).
- Castor comme task runner pour PHPUnit (vérifier `castor.php` pour les tâches exactes).
- PHPStan niveau 9 obligatoire avant toute PR — jamais de `@phpstan-ignore`.

## Commits

- **Gitmoji obligatoire** : chaque commit commence par un emoji gitmoji pertinent
  (ex. `✨` feature, `🐛` fix, `♻️` refactor, `✅` tests, `📝` docs, `🔧` config).
- **Titre** : 48 caractères maximum (emoji inclus), toujours en anglais, commence par une majuscule.
- **Message de corps** : optionnel, à ajouter si le commit nécessite un contexte
  que le titre seul ne porte pas (raison d'un choix, effet de bord, breaking change).
  En anglais également.
