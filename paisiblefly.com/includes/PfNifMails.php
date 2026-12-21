<?php
/**
 * Modèles e-mail demande NIF (client + agence).
 */
class PfNifMails
{
    public static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    public static function wrap(string $title, string $inner, string $accent = '#f93835'): string
    {
        $year = date('Y');
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6fb;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" style="max-width:640px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 12px 36px rgba(17,24,39,.08);">
  <tr><td style="background:linear-gradient(135deg,' . $accent . ',#0b3d6e);padding:26px 28px;">
    <div style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.85);font-weight:700;">Paisible Fly – Agency</div>
    <div style="margin-top:8px;font-size:22px;font-weight:800;color:#fff;line-height:1.3;">' . self::h($title) . '</div>
  </td></tr>
  <tr><td style="padding:28px;">' . $inner . '</td></tr>
  <tr><td style="background:#0b3d6e;padding:16px 28px;color:rgba(255,255,255,.85);font-size:12px;line-height:1.6;">
    110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa<br>
    <a href="mailto:infos@paisiblefly.com" style="color:#fff;">infos@paisiblefly.com</a>
    · WhatsApp +1 (206) 336-3900<br>
    &copy; ' . $year . ' Paisible Fly – Agency · <a href="https://paisiblefly.com" style="color:#fff;">paisiblefly.com</a>
  </td></tr>
</table>
</td></tr></table>
</body></html>';
    }

    /** @param array<string,string> $data */
    public static function clientBody(array $data, string $code): string
    {
        $prenom = self::h((string) ($data['prenom'] ?? ''));
        $nom = self::h((string) ($data['nom'] ?? ''));
        $codeH = self::h($code);
        $espace = 'https://paisiblefly.com/utilisateurs';
        $cherche = 'https://paisiblefly.com/recherche-nif';

        $inner = '<p style="margin:0 0 14px;font-size:16px;color:#1f2937;">Bonjour <strong>' . $prenom . ' ' . $nom . '</strong>,</p>'
            . '<p style="margin:0 0 14px;font-size:15px;color:#374151;line-height:1.7;">'
            . 'Nous vous remercions. Nous avons bien reçu votre demande de <strong>Numéro d’Identification Fiscale (NIF)</strong>.</p>'
            . '<div style="margin:18px 0;padding:16px 18px;border-radius:14px;background:linear-gradient(135deg,#eff6ff,#fff7ed);border:1px solid #93c5fd;text-align:center;">'
            . '<div style="font-size:12px;font-weight:700;color:#0b3d6e;letter-spacing:.06em;text-transform:uppercase;">Votre référence</div>'
            . '<div style="margin-top:6px;font-size:26px;font-weight:800;color:#f93835;font-family:Consolas,monospace;">' . $codeH . '</div>'
            . '</div>'
            . '<p style="margin:0 0 14px;font-size:15px;color:#374151;line-height:1.7;">'
            . 'Le délai de traitement est de <strong>24 à 48 heures</strong>.</p>'
            . '<div style="margin:18px 0;padding:14px 16px;border-left:4px solid #f93835;background:#fff5f5;border-radius:8px;">'
            . '<div style="font-weight:800;color:#b91c1c;font-size:14px;">Rappel important</div>'
            . '<p style="margin:8px 0 0;font-size:14px;color:#4b5563;line-height:1.7;">'
            . 'Si vous n’avez pas encore réglé l’intégralité des frais pour votre demande de passeport, '
            . 'faites-le rapidement afin d’éviter tout blocage de votre dossier.</p></div>'
            . '<div style="margin:22px 0 8px;text-align:center;">'
            . '<div style="font-size:14px;font-weight:800;color:#0b3d6e;margin-bottom:10px;">Créer ou se connecter à votre espace client</div>'
            . '<a href="' . $espace . '" style="display:inline-block;background:#0b3d6e;color:#fff;text-decoration:none;padding:13px 22px;border-radius:999px;font-weight:700;font-size:14px;">Se connecter / Inscription</a>'
            . '</div>'
            . '<div style="margin:16px 0 8px;text-align:center;">'
            . '<a href="' . $cherche . '" style="display:inline-block;background:#f93835;color:#fff;text-decoration:none;padding:13px 22px;border-radius:999px;font-weight:700;font-size:14px;">Chercher votre NIF</a>'
            . '</div>'
            . '<p style="margin:16px 0 0;font-size:13px;color:#6b7280;line-height:1.6;">'
            . 'Le PDF récapitulatif (1 page + QR code) est joint à cet e-mail. Conservez votre référence <strong>' . $codeH . '</strong>.</p>';

        return self::wrap('Accusé de réception — Demande de NIF', $inner);
    }

    /** @param array<string,string> $data */
    public static function agencyBody(array $data, string $code): string
    {
        $codeH = self::h($code);
        $rows = [
            'Référence' => $code,
            'Nom' => $data['nom'] ?? '',
            'Post-nom' => $data['postnom'] ?? '',
            'Prénom' => $data['prenom'] ?? '',
            'Sexe' => $data['sexe'] ?? '',
            'E-mail' => $data['email'] ?? '',
            'Téléphone' => $data['telephone'] ?? '',
            'Lieu de naissance' => $data['lieu_naissance'] ?? '',
            'Date de naissance' => $data['date_naissance'] ?? '',
            'État civil' => $data['etat_civil'] ?? '',
            'Nationalité' => $data['nationalite'] ?? '',
            'Personnes à charge' => $data['nb_charge'] ?? '',
            'Province' => $data['province'] ?? '',
            'Ville' => $data['ville'] ?? '',
            'Commune' => $data['commune'] ?? '',
            'Quartier' => $data['quartier'] ?? '',
            'Avenue & numéro' => $data['avenue'] ?? '',
            'Type de pièce' => $data['type_piece'] ?? '',
            'N° de pièce' => $data['num_piece'] ?? '',
            'Lieu de délivrance' => $data['lieu_deliv'] ?? '',
            'Date de délivrance' => $data['date_deliv'] ?? '',
            'Nom du père' => $data['nom_pere'] ?? '',
            'Nom de la mère' => $data['nom_mere'] ?? '',
            'Frais déclarés payés' => (
                isset($data['paiement']) && in_array(strtolower((string) $data['paiement']), ['paye', 'payé', 'paid'], true)
            ) ? 'Oui — Payé' : 'Non — aucun reçu',
            'Preuve de paiement' => !empty($data['preuve_paiement'])
                ? ('Jointe — ' . (string) $data['preuve_paiement'])
                : (isset($data['paiement']) && in_array(strtolower((string) $data['paiement']), ['paye', 'payé', 'paid'], true)
                    ? 'Non fournie'
                    : '—'),
        ];
        $table = '<table style="width:100%;border-collapse:collapse;font-size:13px;">';
        $i = 0;
        foreach ($rows as $label => $value) {
            $bg = ($i % 2 === 0) ? '#f8fafc' : '#ffffff';
            $table .= '<tr>'
                . '<td style="padding:8px 10px;border:1px solid #e5e7eb;font-weight:700;width:38%;background:' . $bg . ';">' . self::h($label) . '</td>'
                . '<td style="padding:8px 10px;border:1px solid #e5e7eb;background:' . $bg . ';">' . self::h((string) $value) . '</td>'
                . '</tr>';
            $i++;
        }
        $table .= '</table>';

        $inner = '<p style="margin:0 0 12px;font-size:15px;color:#374151;">Nouvelle soumission NIF — référence <strong style="color:#f93835;">' . $codeH . '</strong>.</p>'
            . '<p style="margin:0 0 16px;font-size:13px;color:#6b7280;">La pièce d’identité est jointe à cet e-mail (pas de PDF récap).</p>'
            . $table;

        return self::wrap('Nouvelle Demande NIF — ' . $code, $inner, '#0b3d6e');
    }
}
