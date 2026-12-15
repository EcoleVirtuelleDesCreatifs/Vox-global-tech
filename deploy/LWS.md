# Déploiement LWS — voxtechglobal.com

Cible : hébergement mutualisé LWS, domaine `voxtechglobal.com`, PHP 8.3+.

## 1. Prérequis côté LWS

- **PHP 8.3 ou supérieur** sélectionné pour le domaine (Panel LWS →
  Hébergement → Configuration PHP). Le site exige PHP 8.3+.
- **Base MySQL** créée dans le Panel LWS (nom, utilisateur, mot de passe).
- **SSH** activé si l'offre le permet (Panel → SSH) pour `deploy/deploy.sh` ;
  sinon déploiement par FTP/SFTP classique.
- **SSL** : certificat gratuit Let's Encrypt à activer sur le domaine.

## 2. Fichiers

Le dépôt GitHub `EcoleVirtuelleDesCreatifs/Vox-global-tech` (branche `main`)
contient tout le code, les migrations, les seeders éditoriaux et les médias
(`storage/app/public`, ~2 Mo). Le dossier `deploy/exports/` (non versionné)
contient les archives à envoyer :

- `storage-public.tar.gz` → à extraire dans `storage/app/` sur le serveur.
- `vox_tech_global.sql` → dump de la base locale (articles, comptes, réglages).

## 3. Déploiement

### Avec SSH

```bash
DEPLOY_HOST=user@serveur.lws.fr DEPLOY_PORT=22 \
DEPLOY_PATH=/home/user/public_html/voxtechglobal.com \
./deploy/deploy.sh
```

### Sans SSH (FTP)

1. Envoyer le contenu du dépôt (sans `.git`, `vendor/`, `.env*`) dans le
   dossier du site, ou dans un dossier puis pointer le domaine dessus.
2. Extraire `storage-public.tar.gz` dans `storage/app/`.
3. Importer `vox_tech_global.sql` via phpMyAdmin LWS.
4. Créer `.env` à partir de `.env.production.example` et remplir les valeurs.

## 4. Après l'upload (SSH ou tâche planifiée LWS)

```bash
cd /chemin/du/site
composer install --no-dev --optimize-autoloader   # ou envoyer vendor/ depuis le local
php artisan key:generate --force                  # garde la clé locale si dump importé
php artisan migrate --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan vox:admin                             # si aucun compte admin dans le dump
```

## 5. Document root

LWS sert `htdocs/` et refuse le lien symbolique `public/storage`. Clonez le projet
directement dans `htdocs` (`git clone <dépôt> .`), puis installez les deux fichiers fournis :

```bash
cp deploy/lws/racine.htaccess .htaccess
cp deploy/lws/public.htaccess public/.htaccess
git update-index --skip-worktree public/.htaccess
```

Ne lancez jamais `migrate --seed` en production : il insère des données de démonstration.

## 6. Tâches planifiées (Panel LWS → Cron)

```
* * * * * cd /chemin/du/site && php artisan schedule:run >> /dev/null 2>&1
```

Indispensable pour : file d'attente des e-mails (`QUEUE_CONNECTION=database`),
publication programmée, notifications de fin de campagne, rapports hebdo.

## 7. Points de contrôle post-déploiement

- [ ] `https://voxtechglobal.com` répond en HTTPS, certificat valide.
- [ ] `/admin` accessible, connexion admin OK.
- [ ] Images des articles et publicités s'affichent (`/storage/...` → 200).
- [ ] `APP_DEBUG=false`, `APP_ENV=production`.
- [ ] Le réglage `ads_on` et les campagnes sont ceux souhaités.
- [ ] E-mail test depuis le back-office reçu (vérifie SMTP LWS).
- [ ] Sitemap `https://voxtechglobal.com/sitemaps/sitemap.xml` (ou index) OK.
