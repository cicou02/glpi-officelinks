# OfficeLinks — plugin GLPI

🇬🇧 [English version](README.md)

OfficeLinks ajoute à la fiche **Document** de GLPI un champ « Chemin réseau »
qui contient le chemin UNC d'un fichier sur le partage DFS de l'entreprise.
À l'affichage, le plugin génère des liens d'ouverture native :

- **fichiers Office** (Word, Excel, PowerPoint, Visio) : bouton « Ouvrir dans
  Word » (protocole `ms-word:` et équivalents), qui ouvre le fichier **en
  édition, directement sur le DFS** ;
- **tous les fichiers** : bouton « Copier le chemin ».

Aucun fichier n'est stocké dans GLPI : le plugin indexe les documents,
accélère les recherches et centralise les points d'accès.

Depuis la version 2.0, les chemins réseau sont **confidentiels** : chiffrés en
base, jamais écrits dans les pages (seul le nom du fichier est affiché),
absents de l'historique, et la page de configuration affiche les racines
autorisées partiellement masquées. Voir [Protection des données](#protection-des-données).

> **Statut du projet.** OfficeLinks a été conçu pour les besoins internes
> d'une organisation (postes Windows, Microsoft Edge, Microsoft 365, espace
> de noms DFS) et il est partagé en espérant qu'il serve à d'autres. Il n'a
> été testé que dans cet environnement, sur GLPI 11.0.8 et 12.0.2. Une autre
> configuration (autre navigateur, version d'Office, serveur de fichiers,
> proxy inverse ou paramétrage de GLPI) peut se comporter différemment ou
> révéler des bugs. Il est fourni tel quel, sans garantie (voir
> [Licence](#licence)). Les signalements de bugs et les pull requests sont
> les bienvenus dans les [issues](https://github.com/cicou02/glpi-officelinks/issues) ;
> pour un problème de sécurité, voir [SECURITY.md](SECURITY.md).

Sommaire : [Prérequis](#prérequis) · [Installation](#installation) ·
[Mise à jour](#mise-à-jour) · [Configuration](#configuration) ·
[Utilisation](#utilisation) · [Protection des données](#protection-des-données) ·
[Déploiement sur les postes](#déploiement-sur-les-postes-gpo) ·
[Limites connues](#limites-connues) · [Dépannage](#dépannage) ·
[Développement](#développement)

## Prérequis

- GLPI 11.0.x ou 12.0.x (même code pour les deux versions)
- PHP 8.2 ou plus, avec les extensions `intl` et `mbstring` (déjà exigées par GLPI)
- Postes : Windows, Microsoft Edge et Microsoft 365 (ou Office 2013 et plus)

## Installation

1. Placer le plugin dans le dossier `plugins/` de GLPI, **sous le nom
   `officelinks`** (et non `glpi-officelinks`) :

   - **depuis une release (recommandé)** : télécharger
     `officelinks-X.Y.Z.zip` sur la page
     [Releases](https://github.com/cicou02/glpi-officelinks/releases) et
     l'extraire dans `plugins/` ; l'archive contient déjà un dossier
     `officelinks/` avec uniquement les fichiers nécessaires ;
   - **depuis Git** :

     ```bash
     git clone https://github.com/cicou02/glpi-officelinks.git /var/www/glpi/plugins/officelinks
     ```

     Le dossier `vendor/` n'est pas nécessaire en production : Composer ne
     sert qu'aux tests.

2. Donner le dossier à l'utilisateur du serveur web (par exemple
   `chown -R www-data: /var/www/glpi/plugins/officelinks`).

3. Dans GLPI : *Configuration > Plugins*, **Installer** puis **Activer**
   « OfficeLinks ». En ligne de commande, depuis la racine de GLPI :

   ```bash
   php bin/console plugin:install --username=glpi officelinks
   ```

   ```bash
   php bin/console plugin:activate officelinks
   ```

4. Configurer au moins une racine autorisée (voir [Configuration](#configuration)) :
   tant qu'aucune racine n'est configurée, aucun chemin ne peut être enregistré.

L'installation crée la table `glpi_plugin_officelinks_documents` et la
configuration (contexte `plugin:officelinks`, vide par défaut). La
désinstallation supprime les deux. L'installation exige la clé de chiffrement
de GLPI (`config/glpicrypt.key`, créée par GLPI lui-même) : sans clé lisible,
elle échoue sans rien modifier.

## Mise à jour

1. Remplacer le contenu du dossier `plugins/officelinks/` par la nouvelle
   version (archive de release ou `git pull`). La configuration et les
   chemins enregistrés sont conservés : ils sont en base.
2. *Configuration > Plugins* : GLPI détecte le nouveau numéro de version,
   désactive le plugin et affiche le bouton **Mettre à jour**. Cliquer dessus,
   puis sur **Activer**.
3. Recharger la page avec Ctrl+F5.

La mise à jour vide elle-même le cache des templates de GLPI : pas besoin de
`cache:clear`. La page de configuration du plugin signale quand une version
plus récente est publiée sur GitHub (vérification faite par le navigateur de
l'administrateur, mise en cache 12 heures).

### Mise à jour de 1.x vers 2.0

**Sauvegarder d'abord la base de données et `config/glpicrypt.key`.** La mise à
jour 2.0 :

- chiffre les chemins enregistrés (la colonne `unc_path` passe en `TEXT`)
  ainsi que les racines autorisées, lettres de lecteur et alias ;
- remplace par `********` les chemins et racines que la 1.x avait écrits en
  clair dans l'historique (`glpi_logs`) ; qui a modifié quoi, et quand, est
  conservé.

Elle n'est pas réversible sans sauvegarde : une 1.x réinstallée sur des
données 2.0 afficherait du texte chiffré. Changements de comportement :

- un champ « Chemin réseau » **vide conserve** désormais le chemin enregistré ;
  la case « Supprimer le chemin réseau » le supprime (API : envoyer
  `_officelinks_remove=1`) ;
- le bouton « Afficher dans l'Explorateur » et son option sont supprimés.

### Fichiers modifiés sans changement de version

En développement (`git pull` d'une branche), GLPI ne propose pas de mise à
jour et ne recompile pas les templates en production ; vider le cache à la
main :

```bash
php bin/console cache:clear
```

## Configuration

*Configuration > Plugins > OfficeLinks* (icône « Configurer »). La page exige
le droit « Configuration » en modification.

La page est **en écriture seule** : les entrées enregistrées sont affichées
partiellement masquées (chaque dossier réduit à ses trois premiers
caractères, par exemple `\\int•••\DFS\Inf•••`) et ne sont pas modifiables.
Cocher une entrée pour la supprimer ; saisir les nouvelles entrées, une par
ligne, dans le champ « Ajouter » placé sous chaque liste :

| Champ | Format | Exemple |
|---|---|---|
| Racines autorisées | `\\hôte\partage[\dossier]` | `\\internal.example.com\DFS\Informatique` |
| Lettres de lecteur | `X: = \\hôte\partage[\dossier]` | `I: = \\internal.example.com\DFS\Informatique` |
| Alias d'hôtes | `\\serveur\partage = \\hôte\espace-de-noms[\dossier]` | `\\srv-files01\Informatique$ = \\internal.example.com\DFS\Informatique` |

- **Racines autorisées** : seuls les fichiers situés sous l'une de ces racines
  peuvent être liés. La comparaison ignore la casse et se fait dossier par
  dossier (`\\hôte\DFS-test` n'est pas sous `\\hôte\DFS`). La racine est
  réécrite avec la casse de la configuration.
- **Lettres de lecteur** : un chemin saisi comme `I:\Info\a.docx` est traduit
  en chemin UNC.
- **Alias d'hôtes** : un chemin saisi avec le serveur cible
  (`\\srv-files01\...`) est réécrit vers l'espace de noms DFS.
- Les cibles des lecteurs et des alias doivent se trouver sous une racine
  autorisée. Si une ligne est invalide, rien n'est enregistré ; les erreurs
  indiquent le numéro de la ligne ajoutée, ou l'entrée existante sous sa forme
  masquée.
- Si un autre administrateur a modifié la configuration entre-temps, rien
  n'est appliqué : recharger la page.

### Sécurité

La liste des racines autorisées est la vraie protection du plugin. Un lien
`ms-word:` vers un serveur arbitraire peut faire envoyer à ce serveur le hash
NetNTLM de l'utilisateur qui clique. Le serveur GLPI valide donc chaque
chemin, et revalide le chemin enregistré à chaque ouverture : si une racine
est retirée de la configuration, les documents concernés n'affichent plus de
lien d'ouverture (la copie du chemin reste possible).

## Utilisation

Sur la fiche d'un document (*Gestion > Documents*), le champ **Chemin réseau**
accepte :

- un chemin UNC : `\\internal.example.com\DFS\Informatique\Info\Procédure.docx` ;
- le résultat de « Copier en tant que chemin d'accès » de l'Explorateur
  (Ctrl+Maj+C), guillemets compris ;
- une lettre de lecteur configurée : `I:\Info\Procédure.docx` ;
- une URI `file://internal.example.com/DFS/...`.

Pendant la saisie, une ligne d'aperçu vérifie la forme du chemin (ou indique
la raison d'un refus). Les racines autorisées, lettres de lecteur et alias ne
sont jamais envoyés au navigateur : ils sont vérifiés à l'enregistrement. Si
le nom du document est vide, il est rempli avec le nom du fichier sans
extension. Seul le chemin UNC canonique est enregistré, chiffré.

Une fois enregistré, le chemin est **masqué** :

- la fiche affiche le nom du fichier et son icône, jamais le chemin ; le champ
  reste vide : saisir un nouveau chemin remplace l'ancien, un champ vide le
  conserve, la case **Supprimer le chemin réseau** l'efface ;
- **Ouvrir dans Word/Excel/…** passe par le serveur GLPI, qui vérifie le droit
  de lecture du document et les racines autorisées, puis transmet le lien à
  Office ;
- **Copier le chemin** demande le chemin au serveur au moment du clic.

Le chemin est aussi :

- **recherchable** : colonne « Chemin réseau » (nom du fichier) et critère dans
  *Gestion > Documents* ; la recherche porte sur le chemin complet
  (« contient », « est », « n'est pas », « est vide », sans tenir compte de la
  casse, ancres `^` et `$`) ; la colonne ne se trie pas. Seuls les documents
  que l'utilisateur peut lire sont recherchés (droit de lecture des Documents
  et entités actives) ; sans ce droit, même depuis une recherche sur les
  tickets, la base de connaissances ou les matériels, aucun chemin n'est
  déchiffré ni comparé ;
- **historisé** : chaque changement ajoute une ligne dans l'onglet
  *Historique* du document, sans la valeur (`********`).

La saisie suit le droit de modification du document ; un utilisateur en
lecture seule voit le nom du fichier et les boutons.

L'interface est disponible en français et en anglais.

## Protection des données

| Quoi | Où | Protection |
|---|---|---|
| Chemins des documents | `glpi_plugin_officelinks_documents.unc_path` | Chiffrés avec la clé de GLPI (`GLPIKey`, XChaCha20-Poly1305) ; rechiffrés par `php bin/console glpi:security:change_key` |
| Racines, lettres de lecteur, alias | `glpi_configs` (`plugin:officelinks`) | Chiffrés par GLPI (réglages sécurisés) ; l'historique affiche `********` |
| Changements de chemin | Historique du document (`glpi_logs`) | Valeur remplacée par `********` ; auteur et date conservés |
| Chemins dans les pages | Fiche, résultats de recherche, code source | Jamais envoyés : nom du fichier seulement ; ouverture et copie passent par le serveur |
| Racines dans les pages | Page de configuration, fiche Document | Partiellement masquées sur la page de configuration ; jamais envoyées à la fiche |

- **Sauvegarder `config/glpicrypt.key`** : sans elle, les chemins et la
  configuration sont illisibles (GLPI en a de toute façon besoin pour les mots
  de passe LDAP ou du collecteur de mails). Sans clé lisible, le plugin
  n'enregistre rien.
- Le chiffrement protège contre une fuite de **la base seule** (dump,
  sauvegarde, accès SQL en lecture). Il ne protège ni contre quelqu'un qui
  contrôle le serveur GLPI, où se trouve la clé, ni contre un utilisateur
  autorisé.
- Le masquage empêche de lire ou d'aspirer l'arborescence depuis GLPI. Il ne
  remplace pas les droits sur le partage : une fois le fichier ouvert, Office
  affiche son emplacement, et un chemin copié est dans le presse-papiers.
- Les sauvegardes de la base et les journaux binaires antérieurs à la mise à
  jour 2.0 contiennent encore les chemins en clair.
- **Changement de clé GLPI** (`glpi:security:change_key`) : le plugin doit
  être **actif et mis à jour en 2.0** avant. GLPI ne rechiffre que les champs
  des plugins actifs ; sinon, les chemins et la configuration restent
  chiffrés avec l'ancienne clé et deviennent illisibles.

## Déploiement sur les postes (GPO)

Deux réglages, à déployer par stratégie de groupe. Les stratégies Edge
nécessitent les modèles d'administration de Microsoft Edge (`MSEdge.admx`).
Dans les exemples, remplacer `glpi.example.com` et `internal.example.com` par
vos noms.

### 1. Zone Intranet local pour le DFS (recommandé)

Classe le partage DFS (et GLPI) en zone *Intranet local* : Office ouvre alors
les fichiers du DFS sans les traiter comme provenant d'Internet.

*Configuration ordinateur > Stratégies > Modèles d'administration >
Composants Windows > Internet Explorer > Panneau de configuration Internet >
Page Sécurité* :

- **Liste des attributions de sites aux zones** (*Site to Zone Assignment
  List*), zone `1` (Intranet local) :

  | Valeur | Zone |
  |---|---|
  | `file://internal.example.com` | `1` |
  | `https://glpi.example.com` | `1` |

- ou, pour le partage seulement, **Sites intranet : inclure tous les chemins
  réseau (UNC)** (*Intranet Sites: Include all network paths (UNCs)*) :
  Activé.


### 2. Ouvrir Office sans confirmation : `AutoLaunchProtocolsFromOrigins` (recommandé)

Sans ce réglage, Edge demande à chaque clic s'il doit ouvrir Word. Le bouton
« Ouvrir dans … » passe par une page de GLPI qui redirige vers le lien Office :
l'origine à autoriser reste celle de GLPI.

*Configuration ordinateur > Stratégies > Modèles d'administration > Microsoft
Edge* : **Définir une liste de protocoles pouvant lancer une application
externe à partir des origines listées sans demander l'autorisation de
l'utilisateur** (*Define a list of protocols that can launch an external
application from listed origins without prompting the user*). Edge 85 et plus.

Valeur (JSON, sur une ligne dans la GPO) :

```json
[
  {"protocol": "ms-word",       "allowed_origins": ["https://glpi.example.com"]},
  {"protocol": "ms-excel",      "allowed_origins": ["https://glpi.example.com"]},
  {"protocol": "ms-powerpoint", "allowed_origins": ["https://glpi.example.com"]},
  {"protocol": "ms-visio",      "allowed_origins": ["https://glpi.example.com"]}
]
```

- Le nom du protocole s'écrit en minuscules, sans `:`.
- L'origine est celle de GLPI (schéma, nom d'hôte et port s'il n'est pas
  standard), **sans chemin** : une origine contenant `/glpi` est ignorée.
- Registre équivalent : clé `HKLM\SOFTWARE\Policies\Microsoft\Edge`, valeur
  `AutoLaunchProtocolsFromOrigins` (`REG_SZ`) contenant le JSON.

### Vérification sur un poste

1. `gpupdate /force`, puis redémarrer Edge.
2. Ouvrir `edge://policy` : `AutoLaunchProtocolsFromOrigins` apparaît avec
   l'état « OK ».
3. Dans GLPI, « Ouvrir dans Word » sur un document : Word s'ouvre sans
   demande de confirmation d'Edge.

## Limites connues

- **Pas d'ouverture en lecture seule** : la commande Office `ofv` n'est prévue
  que pour des documents servis en http(s) ; pour un fichier du DFS, Office
  l'ignore et ouvre en édition. Le bouton n'est donc pas proposé.
- **Longueur des chemins** : Office n'ouvre pas les chemins de plus de 256
  caractères (216 pour Excel), même si le plugin en accepte jusqu'à 1024.
- **Accents et caractères spéciaux** : un chemin qui contient un caractère
  non ASCII (`é`, `’`, `ç`, espace insécable…), dans un dossier ou dans le
  nom du fichier, ne peut pas être ouvert par un lien. Le navigateur encode
  ces caractères avant de passer le lien à Office, qui ne les décode pas.
  Pour ces chemins, le bouton « Ouvrir dans … » est remplacé par un message :
  utiliser **Copier le chemin**, puis *Fichier > Ouvrir* dans l'application.
  Préférer des noms sans accents (`'` plutôt que `’`) pour les documents
  ouverts souvent.
- **Historique** : la valeur d'un chemin n'est jamais enregistrée
  (`********`), seulement qui l'a modifié et quand.
- **Recherche** : les chemins sont déchiffrés sur le serveur à chaque
  recherche sur ce critère ; adapté à quelques milliers de documents, pas à de
  très gros volumes. La colonne ne se trie pas.
- **Plus d'« Afficher dans l'Explorateur »** depuis 2.0 : un lien `file://`
  exposerait le chemin dans la page, et les navigateurs bloquent une
  redirection serveur vers `file://`.
- **Pas de vérification d'existence** : le serveur GLPI n'accède pas au DFS ;
  un fichier déplacé ou supprimé n'est pas détecté.
- **PDF, images, etc.** : pas d'ouverture directe depuis le navigateur ;
  utiliser « Copier le chemin ».

## Dépannage

| Symptôme | Cause probable |
|---|---|
| Après une mise à jour, rien n'a changé à l'écran | Version inchangée (pas de bouton « Mettre à jour ») : `php bin/console cache:clear`, puis Ctrl+F5. |
| Edge demande à chaque fois s'il faut ouvrir Word | `AutoLaunchProtocolsFromOrigins` absente, ou origine différente de l'adresse réelle de GLPI (schéma, port, chemin). Vérifier `edge://policy`. |
| Word : « Nous sommes désolés, mais … %E2%80%99 … est introuvable » (ou `%C3%A9`…) | Chemin avec accents ou caractères spéciaux ouvert avec la version 2.0.0 ou antérieure : mettre à jour en 2.0.1 (le bouton est remplacé par un message ; utiliser « Copier le chemin »). |
| « Ouvrir dans … » affiche une page « accès refusé » | Pas de droit de lecture sur le document, racine du chemin retirée de la configuration, ou lien ouvert depuis un autre site. |
| « Copier le chemin » affiche « Impossible de copier le chemin. » | Session expirée (recharger la page), pas de droit de lecture sur le document, ou accès au presse-papiers refusé par le navigateur (GLPI servi en http). |
| « Chemin réseau non enregistré : la clé de chiffrement de GLPI est indisponible » | `config/glpicrypt.key` absente ou illisible par le serveur web ; GLPI signale le même problème sur ses propres pages. |
| « Chemin réseau refusé : … » à l'enregistrement | Le message donne la raison ; le plus souvent, chemin hors des racines autorisées ou lettre de lecteur non configurée. |
| Avertissement jaune « Le chemin enregistré n'est plus autorisé » | La racine du chemin a été retirée de la configuration : liens d'ouverture désactivés, la copie reste possible. |
| `Duplicate key 21500` dans `php-errors.log` | Un autre plugin utilise le même identifiant d'option de recherche sur Document. |

## Compatibilité

Testé sur GLPI 11.0.8 et 12.0.2. Le même code est vérifié dans les sources
de GLPI 11.0.x et 12.0.x (références dans [docs/compat.md](docs/compat.md)).

## Développement

```bash
composer install
```

```bash
composer test
```

`composer test` lance PHPUnit puis les tests Node (`node --test
tests/js/officelinks.test.js`, Node 18 ou plus) ; ces derniers comparent
l'aperçu JavaScript aux résultats de `PathNormalizer`, qui fait foi.

- **Sources de référence** : cloner les tags `11.0.8`, `12.0.1` et `12.0.2` de
  `glpi-project/glpi` dans `.glpi-src/` (non versionné) et y vérifier toute API
  du cœur avant de l'utiliser ; consigner le résultat dans
  [docs/compat.md](docs/compat.md).
- **Traductions** : chaînes en anglais avec `__('…', 'officelinks')`. Après
  tout ajout ou modification de chaîne :

  ```bash
  php tools/locales.php
  ```

  Le script met à jour `locales/officelinks.pot`, ajoute les nouvelles chaînes
  à `locales/fr_FR.po` (à traduire) et à `locales/en_GB.po`, puis compile les
  `.mo` (fr_FR, fr_CA, fr_BE, en_GB, en_US). `tests/LocalesTest.php` échoue
  si une traduction manque ou si un `.mo` n'est pas à jour.
- **Intégration continue** (GitHub Actions) :
  - `tests.yml` : `php -l`, PHPUnit et tests JavaScript sur PHP 8.2, 8.3 et
    8.4, à chaque pull request et à chaque push sur `main` ;
  - `release.yml` : construit `officelinks-X.Y.Z.zip` (liste blanche des
    fichiers utiles à GLPI : ni `vendor/`, ni tests, ni outils, ni fichiers de
    développement) et le joint au run de chaque pull request. Le job de
    construction est en lecture seule ; un job de publication distinct
    (tags uniquement) vérifie le sha256 de l'archive et crée la release ;
  - les actions sont épinglées par SHA de commit ; Dependabot
    (`.github/dependabot.yml`) propose les mises à jour chaque mois.
- **Publication d'une version** :
  1. augmenter `PLUGIN_OFFICELINKS_VERSION` dans `setup.php` (GLPI propose
     alors « Mettre à jour », et le numéro invalide le cache navigateur du
     JavaScript et du CSS) ;
  2. renommer la section `## [Non publié]` de `CHANGELOG.md` en
     `## [X.Y.Z] - AAAA-MM-JJ` ;
  3. fusionner sur `main`, puis créer et pousser le tag :

     ```bash
     git tag vX.Y.Z
     ```

     ```bash
     git push origin vX.Y.Z
     ```

     L'action `release.yml` vérifie que le tag correspond à la version,
     relance les tests et publie la release GitHub avec l'archive et les
     notes du CHANGELOG.

## Licence

OfficeLinks est un logiciel libre, distribué sous
[licence publique générale GNU v3.0 ou ultérieure](LICENSE)
(GPL-3.0-or-later), la même famille de licence que GLPI. En résumé :

- vous pouvez l'utiliser pour tout usage, gratuitement, y compris en
  entreprise ou pour fournir des prestations payantes ;
- vous pouvez l'étudier, le modifier et le redistribuer ;
- si vous le distribuez, modifié ou non, ce doit être sous la même licence,
  avec son code source ; utiliser une version modifiée en interne, sans la
  distribuer, n'impose aucune obligation ;
- il est fourni sans aucune garantie.

Ce résumé n'est pas un avis juridique : le fichier [LICENSE](LICENSE) fait foi.
