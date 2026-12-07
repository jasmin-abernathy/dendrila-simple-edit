# Publication dans le répertoire WordPress.org

Le dépôt SVN officiel est https://plugins.svn.wordpress.org/dendrila-simple-edit/ ; la première publication 0.0.6 correspond au commit `37dd60a4e2ef7ca2a1370ee5b8b6c1921d5ce294` et au ZIP approuvé par WordPress.org.

## Configuration initiale

- Dans [Settings → Secrets and variables → Actions](https://github.com/jasmin-abernathy/dendrila-simple-edit/settings/secrets/actions), créer le secret de dépôt `SVN_PASSWORD` avec le mot de passe SVN du compte WordPress.org `juliane16` (distinct du mot de passe du profil). Il est commun aux extensions du compte. Le retrouver dans les [paramètres WordPress.org](https://profiles.wordpress.org/me/profile/edit/group/3/?screen=svn-password). Ne jamais le placer dans le code ou les journaux.
- La publication ne s'exécute que sur `main`, à la demande. Elle ne s'exécute ni lors d'une pull request ni lors d'un push ordinaire.

## Préparer puis publier une version

1. Intégrer la version à `main`. Mettre à jour de façon cohérente l'en-tête PHP, la constante `DENDRILA_SIMPLE_EDIT_VERSION`, le `Stable tag`, le changelog et la section publique Description de `readme.txt`. Vérifier que les fichiers livrables sont dans `includes`, `assets` ou `languages` (adapter explicitement l'allowlist si la structure évolue). Les visuels du répertoire restent dans `wordpressorg-assets/`.
2. Vérifier la réussite des workflows `PHP quick checks` et `WordPress Plugin Check` sur le **même SHA** de `main`. Ils peuvent être déclenchés manuellement si un changement de documentation seul n'a pas démarré les contrôles.
3. Ouvrir [WordPress.org SVN release](https://github.com/jasmin-abernathy/dendrila-simple-edit/actions/workflows/publish-wordpressorg.yml), cliquer Run workflow, choisir `main`, saisir la version et laisser `publish` désactivé. Pour une version déjà publiée, la vérification compare les fichiers au tag SVN ; pour une nouvelle version, elle prépare le changement localement, sans aucun commit SVN.
4. Après le succès des contrôles et relecture du descriptif public, relancer avec la même version, `publish` et `description_reviewed` activés. Le workflow refuse une version déjà taguée ou antérieure à la stable, un décalage d'en-tête, une vérification CI manquante ou échouée, un secret absent ou une modification SVN concurrente détectée.
5. Vérifier le résultat du workflow, le [tag SVN](https://plugins.svn.wordpress.org/dendrila-simple-edit/tags/) et la [fiche publique](https://wordpress.org/plugins/dendrila-simple-edit/). Le script compare le contenu de trunk et du nouveau tag au paquet local après le commit. La propagation de l'index peut prendre du temps.

Ne pas modifier un tag SVN déjà publié. Si un correctif est nécessaire, incrémenter la version et refaire la procédure. Ne jamais republier 0.0.6 pour tester la configuration.
