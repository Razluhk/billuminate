# Guide de Zirpi

[English](guide.md) · [Deutsch](guide.de.md) · Français · [Español](guide.es.md) · [Polski](guide.pl.md)

L'essentiel en français : installer Zirpi, lire une facture, la payer et la
reprendre dans un tableur. Tous les détails sont dans le
[guide anglais](guide.md).

## Installer Zirpi

Il vous faut Nextcloud 33 à 35, PHP 8.2 ou plus récent (Nextcloud 35 exige
lui-même PHP 8.3) et l'application Viewer, fournie avec Nextcloud et activée
d'origine. Zirpi n'ajoute aucune table à la base de données et n'a besoin ni de
Java, ni d'autres programmes, ni de tâche cron.

**Depuis le magasin d'applications.** C'est la même chose sur chaque Nextcloud :

1. Connectez-vous en tant qu'administrateur, cliquez sur votre image en haut à
   droite et ouvrez **Applications**.
2. Cherchez « Zirpi » et cliquez sur **Télécharger et activer**.
3. Ouvrez **Fichiers** et cliquez sur une facture XML. C'est tout, il n'y a rien
   à configurer.

<details>
<summary>En ligne de commande</summary>

Dans le dossier de votre Nextcloud, ici sous Debian ou
Ubuntu :

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

L'utilisateur est celui de votre serveur web : `www-data` sous Debian et Ubuntu,
`apache` sous Fedora et CentOS, `http` sous Arch, `wwwrun` sous openSUSE.

</details>

<details>
<summary>À la main, sans le magasin d'applications</summary>

**Sans le magasin d'applications,** si le serveur ne peut pas le joindre :
téléchargez `zirpi-1.7.0.tar.gz` depuis les
[releases](https://github.com/Razluhk/zirpi/releases) et décompressez-le dans le
dossier `apps` :

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

N'oubliez pas la ligne `chown` : sans elle, Nextcloud ne pourra ni mettre à jour
ni supprimer l'application. Si votre `config.php` indique un dossier à part pour
les applications ajoutées (`apps_paths`), utilisez-le à la place de `apps`.

**Sans ligne de commande,** par exemple sur un hébergement mutualisé :
décompressez l'archive sur votre ordinateur, envoyez le dossier `zirpi` dans le
dossier `apps` de votre Nextcloud, puis activez Zirpi sous **Applications**.

</details>

<details>
<summary>Docker, All-in-One et snap</summary>

Le magasin d'applications y fonctionne aussi. En ligne de commande :

| Votre Nextcloud | Commande |
|---|---|
| Image Docker | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| snap | `sudo nextcloud.occ app:install zirpi` |

Dans la première ligne, `nextcloud` est le nom de votre conteneur ; `docker ps`
l'affiche. Dans l'image Docker, une archive décompressée à la main va dans `custom_apps`, et
non dans `apps`.

</details>

### Mettre à jour et supprimer

- **Mettre à jour :** sous **Applications**, comme les autres, ou avec
  `occ app:update zirpi`. Installé à la main ? Supprimez le dossier
  `apps/zirpi`, décompressez la nouvelle archive comme ci-dessus et lancez
  `occ upgrade`.
- **Supprimer :** sous **Applications** ou avec `occ app:remove zirpi`. Vos
  factures restent telles quelles.

`occ` remplace ici la forme longue, par exemple `sudo -E -u www-data php occ`.

## Ouvrir une facture

Zirpi n'a pas d'icône dans le menu des applications. Tout se passe dans
**Fichiers**.

- **Facture XML** (XRechnung, Peppol, FatturaPA, KSeF, ebInterface, Facturae) :
  cliquez dessus, elle s'ouvre sous une forme lisible.
- **PDF contenant une facture** (Factur-X, ZUGFeRD 2) : un clic ouvre toujours le
  PDF. Pour lire la facture, ouvrez le menu du fichier (les trois points) et
  choisissez **Afficher la facture électronique**.
- **Lien public :** une personne sans compte, votre expert-comptable par exemple,
  peut lire la facture si le lien autorise le téléchargement.

## Lire la facture

![Une facture française dans Zirpi : le montant à payer sur une carte sombre à droite, vendeur et acheteur côte à côte, les lignes en dessous](screenshots/invoice-fr.png)

- **La carte à droite** montre le montant à payer et la date d'échéance. Un clic
  montre le calcul. Le trait de couleur dit où vous en êtes : rouge pour une
  facture échue, vert pour un avoir.
- **Vendeur et acheteur** se déplient d'un clic avec adresse et identifiants.
- **Les onglets** mènent aux lignes, aux totaux et au paiement, aux autres
  informations et aux pièces jointes.
- **Comparer avec le PDF** place le PDF à côté de la facture sur un grand écran.
  C'est à vous de vérifier que les deux disent la même chose.
- **Imprimer** donne une version claire sur A4. **Rayons X** ajoute à chaque champ
  son numéro dans la norme européenne, pratique pour parler d'un champ précis.

## Payer

Cliquez sur **Remplir un virement** sous la facture. Bénéficiaire, IBAN, BIC,
montant et référence s'affichent à côté, un par ligne. Un clic copie la valeur, il
ne reste qu'à la coller dans votre application bancaire.

Pour un virement simple en euros, Zirpi affiche aussi un GiroCode, un code QR que
les applications bancaires savent lire surtout en Allemagne et en Autriche.

**Comparez toujours le bénéficiaire, l'IBAN et le montant avec la facture avant de
payer.** Zirpi montre ce que dit la facture, il ne peut pas savoir si elle est
authentique.

## Reprendre des factures dans un tableur

- **Une facture :** cliquez sur **Exporter en CSV** sous la facture ouverte.
- **Plusieurs factures :** sélectionnez-en au moins trois dans **Fichiers**, puis
  choisissez **Exporter les données de facture (CSV)** en haut de la liste. Vous
  obtenez une ligne par facture.

Le fichier s'ouvre dans Excel ou LibreOffice. Il ne remplace pas la facture
d'origine : conservez-la.

## Si quelque chose ne va pas

**« Afficher la facture électronique » n'apparaît pas, ou un clic sur le fichier
XML ouvre l'éditeur de texte ?**

- Le fichier ne contient pas de facture électronique. Beaucoup de factures PDF
  sont de simples PDF, sans données.
- Le format n'est pas pris en charge, ou le fichier est endommagé ou chiffré.
- Le fichier est trop volumineux : plus de 20 Mo en XML, plus de 50 Mo en PDF.
- Le fichier vous a été partagé sans autorisation de téléchargement.
- La vérification n'est pas terminée. Attendez une minute et rechargez la page.
- Aucune facture ne s'ouvre ? L'application Viewer est peut-être désactivée.

Une facture s'affiche mal ? Dites-le dans le
[suivi des problèmes](https://github.com/Razluhk/zirpi/issues), en anglais de
préférence. **Ne joignez jamais une vraie facture.**

## Bon à savoir

- Zirpi lit seulement. Il ne modifie aucun fichier, n'enregistre aucun contenu de
  facture et n'envoie rien à un service extérieur.
- Il ne contrôle ni la conformité de la facture, ni sa signature.
- Ce n'est ni un archivage, ni un conseil fiscal ou juridique.
- En France, Zirpi ne remplace pas votre plateforme agréée (PA). Il affiche une
  facture que vous avez déjà reçue et ne transmet aucun statut.
