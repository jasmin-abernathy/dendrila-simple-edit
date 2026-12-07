# Publication dans le répertoire WordPress.org

Le dépôt SVN officiel est https://plugins.svn.wordpress.org/dendrila-simple-edit/ ; la première publication 0.0.6 correspond au commit `37dd60a4e2ef7ca2a1370ee5b8b6c1921d5ce294` et au ZIP approuvé par WordPress.org.

## Configuration

Le secret de dépôt `SVN_PASSWORD` est configuré dans [Settings → Secrets and variables → Actions](https://github.com/jasmin-abernathy/dendrila-simple-edit/settings/secrets/actions). C'est le mot de passe SVN du compte WordPress.org `juliane16`, commun aux extensions du compte. Si le mot de passe SVN est régénéré, mettre à jour les secrets de tous les dépôts concernés. Ne jamais le placer dans le code ou les journaux.

## Publier une version stable (automatique après le tag)

1. Intégrer la version à `main`. Mettre à jour de façon cohérente l'en-tête PHP, la constante `DENDRILA_SIMPLE_EDIT_VERSION`, le `Stable tag`, le changelog et la section publique Description de `readme.txt`. Vérifier les fichiers livrables et les visuels de `wordpressorg-assets/`. La relecture du descriptif et la recette sont obligatoires avant de poser le tag ; le tag stable matérialise cette décision de publication.
2. Vérification facultative : dans [WordPress.org SVN release](https://github.com/jasmin-abernathy/dendrila-simple-edit/actions/workflows/publish-wordpressorg.yml), choisir Run workflow sur `main`. Ce mode compare une version déjà publiée ou prépare une nouvelle version localement, vérifie que le secret existe et ne réalise aucune écriture SVN.
3. Créer et pousser un tag GitHub numérique `vX.Y.Z` sur le commit validé de `main` (par GitHub, Git ou API authentifiée, pas par le jeton automatique GITHUB_TOKEN d'un autre workflow qui ne déclenche pas les événements push). Ne jamais déplacer/réutiliser un tag stable.
4. Le workflow vérifie l'ascendance du commit, les versions, l'absence de tag SVN existant et l'augmentation de version, puis lance les tests PHP/JS/intégration et Plugin Check strict sur le commit tagué. Aucune publication si un contrôle échoue. Un seul commit SVN met à jour trunk, crée tags/X.Y.Z et transfère l'artwork séparément. Le code est comparé au trunk et au tag après écriture.
5. Vérifier le [workflow](https://github.com/jasmin-abernathy/dendrila-simple-edit/actions/workflows/publish-wordpressorg.yml), le [tag SVN](https://plugins.svn.wordpress.org/dendrila-simple-edit/tags/) et la [fiche publique](https://wordpress.org/plugins/dendrila-simple-edit/). Un éventuel mécanisme de confirmation WordPress.org doit être respecté ; l'index et le ZIP peuvent mettre du temps à se propager.

Les commits de développement et les lancements manuels ne publient rien. Un tag SVN existant n'est jamais écrasé. Si la CI d'un tag stable échoue, ne pas le déplacer : corriger dans une nouvelle version et créer un nouveau tag. Les avertissements Plugin Check strict détectés après 0.0.6 restent à corriger pour la prochaine version, sans modifier la version déjà distribuée.
