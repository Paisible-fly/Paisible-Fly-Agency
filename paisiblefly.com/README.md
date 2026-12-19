# Paisible Fly — Formulaire Bourse d'Études

Formulaire web interactif (HTML/CSS/JS) + backend PHP (validation, PDF TCPDF, e-mails SMTP PHPMailer).

## Déploiement Hostinger

1. Uploadez le contenu du projet dans `public_html/` (ou un sous-dossier).
2. Vérifiez que PHP a les extensions `gd`, `fileinfo`, `openssl`, `mbstring`.
3. Dossiers inscriptibles : `uploads/` et `generated/`.
4. Ouvrez `index.php` (ou la racine du site).

## Images (URLs officielles)

Le formulaire charge :
- Logo : https://paisiblefly.com/logo.jpg
- Bannière : https://paisiblefly.com/entete.jpg
- Fond vidéo : https://paisiblefly.com/ar.mp4
- Partenaires : https://paisiblefly.com/b1.jpg … b4.jpg

Pour le PDF, placez aussi dans `assets/images/` :
- `QR_Code_Verification_Etudiant.png`
- `cachet.jpg` / `cachet.png` (tampon + signature)
- Copies locales des images (le générateur convertit automatiquement le WebP via GD)

## Structure

```
index.php / index.html   Formulaire
submit.php               Traitement AJAX + PDF + SMTP
download.php             Téléchargement PDF (token)
assets/css|js|images
includes/                Validation, PdfGenerator, MailerService
config/config.php        SMTP
vendor/                  PHPMailer + TCPDF
```

## SMTP

Compte : `infos@paisiblefly.com` via `smtp.hostinger.com:465` (SSL).  
Surcharge possible : `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`.

## Flux

1. Génération n° dossier `B-XXX-XXX` au chargement
2. POST AJAX → validation → photo → PDF → emails candidat + agence
3. Écran de confirmation + téléchargement PDF
