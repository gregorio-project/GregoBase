# Maintenance de GregoBase par d'autres administrateurs

(English version: [MAINTENANCE.md](MAINTENANCE.md).)

Ce document explique comment donner à un co-administrateur l'accès nécessaire pour maintenir GregoBase
(mise à jour, retour en arrière, sauvegarde, restauration, diagnostic) sans lui donner root, puis comment
s'en servir. Il vaut pour tous les sites GregoBase installés sur le serveur : la production (`gregobase`)
et l'instance de test (`gregobase-test`).

## Ce qu'un mainteneur reçoit, et ce qu'il ne reçoit pas

| Reçu | Détail |
|---|---|
| Un compte SSH | par clé uniquement, sans mot de passe |
| La commande `gregobase-maint` | par `sudo`, et aucune autre commande root (voir plus bas) |
| Le groupe `adm` | lecture des journaux : `journalctl`, `/var/log/apache2`, `/var/log/php*-fpm.log` |
| Un compte MariaDB | tous les droits sur la base de chaque site (`grego`, `gregobase_test`), lecture seule sur l'ancienne base WordPress (`grego_wp`) ; ou lecture seule partout avec `--db-read-only` |

Il ne reçoit **pas** root, ni le mot de passe restic (`/etc/gregobase-backup/password`), ni les clés du stockage
des sauvegardes (`/etc/gregobase-backup/repos/*.env`) : `gregobase-maint` les utilise sans les montrer.
Il ne peut pas non plus lire `include/config.php` ni les fichiers des sites, tant que le dossier
`/srv/www/<site>` est fermé aux autres utilisateurs (`chmod 750`, ce que fait `install.sh` ; à vérifier sur un site
installé avant ces scripts avec `ls -ld /srv/www/gregobase`).

Chaque appel de `gregobase-maint` est enregistré dans le journal avec le nom de celui qui l'a lancé
(`journalctl -t gregobase-maint`, et `sudo` journalise aussi la commande complète).

## Pour l'administrateur principal : donner ou retirer l'accès

Le script est dans le dépôt, donc sur le serveur une fois la production à jour
(`sudo gregobase-update gregobase`). Il faut d'abord la clé SSH publique de la personne. Si elle a un compte
GitHub avec une clé enregistrée, il suffit de son login GitHub :

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh LOGIN --github LOGIN_GITHUB

Sinon, avec la clé qu'elle vous a envoyée (le fichier `.pub`, jamais la clé privée) :

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh LOGIN --key-file sa_cle.pub
    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh LOGIN --key 'ssh-ed25519 AAAA... commentaire'

`LOGIN` est le nom du compte à créer sur le serveur (lettres minuscules, chiffres, `-`, `_`). Le script peut être
relancé autant de fois que nécessaire, pour ajouter une clé ou changer les droits MariaDB ; ce qui est déjà en
place est conservé. Il marche pour n'importe quel nombre d'administrateurs.

Options utiles :

* `--db-read-only` : MariaDB en lecture seule (relancer sans l'option pour redonner l'écriture) ;
* `--no-db` : pas de compte MariaDB ;
* `--new-db-password` : nouveau mot de passe MariaDB.

Le mot de passe MariaDB est créé avec le compte et écrit dans `~LOGIN/.my.cnf`, lisible par cette personne seule.

Voir qui a accès :

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh --list

Retirer l'accès (clés SSH, sudo, `adm`, MariaDB ; le compte est expiré et ses sessions fermées) :

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh --remove LOGIN
    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh --remove LOGIN --purge   # supprime aussi le compte et son dossier

Pour qu'un mainteneur puisse restaurer une sauvegarde en votre absence, il faut qu'au moins une destination de
sauvegarde existe dans `/etc/gregobase-backup/repos/` (c'est le cas avec `b2.env`).

À garder en tête : `gregobase-update` installe le code de la branche, et une partie de ce code (`deploy/migrate.php`,
`deploy/update.sh`) tourne ensuite en root. Root le prend dans sa propre copie du dépôt GitHub, jamais dans les
fichiers du site, que PHP peut modifier (voir « What runs as root » dans `deploy/README.md`). Ceux qui peuvent pousser sur le dépôt GitHub ont donc, en pratique,
la main sur le serveur quand une mise à jour est lancée. Ne donnez les droits d'écriture du dépôt qu'à des personnes
de confiance.

Autres points à connaître :

* l'accès MariaDB en écriture donne aussi accès aux adresses e-mail et aux empreintes de mots de passe des comptes,
  et le groupe `adm` à tous les journaux du serveur (adresses IP comprises) : ce sont des données personnelles ;
* un compte SSH avec un shell reste un compte local : garder le système à jour (`unattended-upgrades`) ;
* `gregobase-maint` n'écrit jamais en root dans les dossiers des sites (le fichier `READONLY` est écrit par
  l'utilisateur du site) et ne lit les réglages des sites que dans `/etc/gregobase/sites`, qui appartient à root.

## Pour les mainteneurs : la maintenance en l'absence de l'administrateur principal

Connexion : `ssh LOGIN@<serveur>`. Toutes les commandes ci-dessous se lancent telles quelles (le `sudo` est ajouté
automatiquement). `gregobase-maint help` les rappelle. `<site>` vaut `gregobase` pour la production et
`gregobase-test` pour l'instance de test.

### Voir l'état d'un site

    gregobase-maint status gregobase

Version du code déployée, nombre de commits pas encore déployés, mode lecture seule, dernière sauvegarde,
dernières mises à jour faites avec `gregobase-maint`.

### Mettre à jour la production

La production ne se met jamais à jour toute seule, et il ne faut jamais y faire un simple `git pull` :
la mise à jour passe toujours par la commande, qui applique aussi les migrations de la base.

1. Vérifier la même version sur l'instance de test (https://test.gregobase.net), qui suit `master` et se met à
   jour toute seule toutes les 10 minutes (ou tout de suite avec `gregobase-maint update gregobase-test`).
2. Pour une mise à jour risquée : sauvegarde juste avant, et lecture seule pendant l'opération.

        gregobase-maint backup gregobase
        gregobase-maint readonly gregobase on "Maintenance en cours, retour dans quelques minutes."

3. La mise à jour :

        gregobase-maint update gregobase

4. Vérifier le site (accueil, une partition, connexion), puis rouvrir les modifications :

        gregobase-maint readonly gregobase off

### Si une mise à jour casse le site

Retour au code d'avant la dernière mise à jour :

    gregobase-maint rollback gregobase

ou à une version plus ancienne déjà déployée avec `gregobase-maint` (liste dans `gregobase-maint status gregobase`) :
`gregobase-maint rollback gregobase 1c5165d`. Un commit qui n'a jamais été déployé ainsi est refusé, pour ne pas
ramener par erreur une version qui avait des failles de sécurité depuis corrigées.
Seul le code revient en arrière, pas la base. La prochaine `update` ramène la dernière version : corriger d'abord
le problème dans le dépôt.

Si c'est la base qui est abîmée, restauration d'une sauvegarde :

    gregobase-maint snapshots gregobase                 # liste des sauvegardes et de leurs ID
    gregobase-maint restore gregobase b2 latest         # explique ce qui va se passer
    gregobase-maint restore gregobase b2 latest --yes   # restaure

`b2` est le nom de la destination de sauvegarde, `latest` la plus récente (ou l'ID d'une sauvegarde).
Avant de restaurer, la commande garde une copie de la base actuelle dans `/var/backups/gregobase/<site>/`.
Tout ce qui a été modifié depuis la sauvegarde est perdu : mettre le site en lecture seule pendant l'opération.
La restauration est refusée sur l'instance de test (les vraies données n'y vont jamais).

### Essayer une pull request sur l'instance de test

    gregobase-maint branch gregobase-test nom-de-la-branche
    gregobase-maint branch gregobase-test master        # revenir à master ensuite

Seules les branches du dépôt principal sont possibles (pas celles d'un fork). La production reste toujours
sur `master`.

Pour ramener les données d'une instance de test au dump public de gregobase.net (les comptes sont gardés,
tout le reste est remplacé ; voir `deploy/README.md`) :

    gregobase-maint reset gregobase-test --yes

### Diagnostic

    gregobase-maint logs gregobase 100       # erreurs Apache, PHP-FPM et des mises à jour et sauvegardes
    journalctl -u 'gregobase-*' --since today
    gregobase-maint reload                   # vérifie la configuration Apache, la recharge, redémarre PHP-FPM

### Ajouter beaucoup de partitions d'un coup

Mettre les fichiers `.gabc` (ou un `.zip` de ces fichiers) sur le serveur, les essayer, puis les ajouter quand la
liste est bonne :

    gregobase-maint import gregobase --user LOGIN --comment "Hymnes de l'Antiphonale monasticum 1934" \
        --source 12 --page-from-name --tags "Hymni" ~/hymnes.zip
    gregobase-maint import gregobase ... --apply

Sans `--apply`, rien n'est écrit : chaque fichier est listé OK ou REFUSED, avec la raison (erreurs de gregorio, pas
de nom, une partition de même incipit, usage et mode déjà présente, ou dans un autre fichier). Les en-têtes `name`,
`office-part`, `mode`, `mode-differentia`, `transcriber` et `commentary` remplissent les champs. Les partitions sont
ajoutées au nom du compte GregoBase `--user`, avec le commentaire dans leur historique. Avec `--page-from-name`, la
page dans la source est le premier nombre du nom de chaque fichier (`0123-ave-maria.gabc` : page 123). Un en-tête
`book` tel que GregoBase l'écrit (`book: The Liber Usualis, 1961, p. 123;`, plusieurs reliés par ` & `) donne les
sources et pages de son fichier à la place de `--source` ; un livre qui n'est pas une source de GregoBase (même titre
et année) est seulement signalé.
`--allow-duplicates` ajoute une partition même si une autre lui ressemble. Si une IA a transcrit ou corrigé les
fichiers, `--agent "Claude Opus 4"` la nomme : l'historique affiche alors « LOGIN, prepared with Claude Opus 4 ».
Détails : `deploy/import-gabc.php`.

### La base de données

Sur le serveur, `mariadb grego` (production) ou `mariadb gregobase_test` (test), sans mot de passe.
Depuis son propre ordinateur, avec un outil graphique, par un tunnel SSH :

    ssh -L 3307:127.0.0.1:3306 LOGIN@<serveur>

puis se connecter à `127.0.0.1`, port `3307`, avec le login et le mot de passe qui sont dans `~/.my.cnf` sur le
serveur. Une modification directe de la base de production est définitive : faire `gregobase-maint backup gregobase`
avant.

### Ce qui demande encore l'administrateur principal

Installer des paquets ou mettre à jour le système, changer la configuration Apache, PHP ou des sauvegardes,
renouveler les certificats à la main, changer la branche de la production, ajouter un mainteneur.
