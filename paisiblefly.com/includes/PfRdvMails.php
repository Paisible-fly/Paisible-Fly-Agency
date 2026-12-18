<?php
/**
 * E-mails HTML rendez-vous – Paisible Fly
 * (compatible clients mail ; styles inline + charte claire)
 */

class PfRdvMails
{
    public static function h($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    public static function cancelUrl(string $code): string
    {
        /* URL propre (sans .php) — compatible .htaccess public_html */
        return 'https://paisiblefly.com/rendez-vous?action=annuler_page&code=' . rawurlencode($code);
    }

    public static function cancelUrlDirect(string $code): string
    {
        return 'https://paisiblefly.com/annulation-rendez-vous?code=' . rawurlencode($code);
    }

    public static function reportUrl(string $code): string
    {
        return 'https://paisiblefly.com/rendez-vous?action=reporter_page&code=' . rawurlencode($code);
    }

    public static function reportUrlDirect(string $code): string
    {
        return 'https://paisiblefly.com/reporter-rendez-vous?code=' . rawurlencode($code);
    }

    /** Lien OAuth Google Agenda (même flux que le bouton sur rendez-vous.php) */
    public static function gcalAddUrl(string $code): string
    {
        return 'https://paisiblefly.com/rendez-vous?action=gcal_add&code=' . rawurlencode($code);
    }

    public static function bookUrl(): string
    {
        return 'https://paisiblefly.com/rendez-vous';
    }

    private static function ensureTemplates(): void
    {
        if (!class_exists('PfMailTemplates', false)) {
            $path = __DIR__ . '/PfMailTemplates.php';
            if (is_file($path)) {
                require_once $path;
            }
        }
    }

    private static function wrap(string $title, string $inner, string $accent = 'navy'): string
    {
        self::ensureTemplates();
        if (class_exists('PfMailTemplates', false)) {
            return PfMailTemplates::wrap($title, $inner, $accent);
        }
        return '<!DOCTYPE html><html lang="fr"><body style="margin:0;background:#e8eef8;font-family:Segoe UI,Arial,sans-serif;color:#1a2744;">'
            . '<div style="max-width:640px;margin:28px auto;background:#fff;border-radius:18px;overflow:hidden;">'
            . '<div style="background:#0b3d6e;color:#fff;padding:24px;"><h1 style="margin:0;font-size:20px;">' . self::h($title) . '</h1></div>'
            . '<div style="padding:28px;">' . $inner . '</div></div></body></html>';
    }

    public static function wrapPublic(string $title, string $inner, string $accent = 'navy'): string
    {
        return self::wrap($title, $inner, $accent);
    }

    public static function codeBadgePublic(string $code): string
    {
        return self::codeBadge($code);
    }

    public static function detailsCardPublic(array $appt): string
    {
        return self::detailsCard($appt);
    }

    public static function manageBtnsPublic(string $code): string
    {
        return self::manageBtns($code);
    }

    private static function detailsCard(array $appt): string
    {
        self::ensureTemplates();
        $rows = '';
        $map = [
            'Code RDV' => (string) ($appt['code'] ?? '—'),
            'Nom' => (string) ($appt['nom'] ?? '—'),
            'Objet' => (string) ($appt['objet'] ?? '—'),
            'Date' => self::fmtDate((string) ($appt['date_rdv'] ?? '')),
            'Heure' => (string) ($appt['heure_rdv'] ?? '—'),
            'Téléphone' => (string) ($appt['telephone'] ?? '—'),
            'E-mail' => (string) ($appt['email'] ?? '—'),
        ];
        if (!empty($appt['dossier'])) {
            $map['N° dossier bourse'] = (string) $appt['dossier'];
        }
        if (!empty($appt['cancel_reason'])) {
            $map['Motif d’annulation'] = (string) $appt['cancel_reason'];
        }
        if (!empty($appt['reschedule_reason'])) {
            $map['Motif de report'] = (string) $appt['reschedule_reason'];
        }
        if (!empty($appt['previous_date_rdv'])) {
            $map['Ancienne date'] = self::fmtDate((string) $appt['previous_date_rdv'])
                . (!empty($appt['previous_heure_rdv']) ? ' · ' . (string) $appt['previous_heure_rdv'] : '');
        }
        if (class_exists('PfMailTemplates', false)) {
            foreach ($map as $label => $value) {
                $rows .= PfMailTemplates::infoRow($label, self::h($value));
            }
            return PfMailTemplates::infoCard($rows);
        }
        foreach ($map as $label => $value) {
            $rows .= '<tr><td style="padding:8px 0;color:#64748b;">' . self::h($label) . '</td>'
                . '<td style="padding:8px 0;font-weight:700;color:#0b3d6e;">' . self::h($value) . '</td></tr>';
        }
        return '<table width="100%">' . $rows . '</table>';
    }

    private static function codeBadge(string $code): string
    {
        self::ensureTemplates();
        $safe = self::h($code);
        if (class_exists('PfMailTemplates', false)) {
            return PfMailTemplates::highlightBox('Votre code rendez-vous', $safe, 'gold');
        }
        return '<div style="text-align:center;padding:16px;background:#fffbeb;border:1px solid #fcd34d;border-radius:14px;margin:12px 0;">'
            . '<div style="font-size:12px;color:#92400e;font-weight:800;">VOTRE CODE RDV</div>'
            . '<div style="font-size:22px;font-weight:800;color:#0b3d6e;letter-spacing:1px;margin-top:6px;">' . $safe . '</div></div>';
    }

    private static function cancelBtn(string $code): string
    {
        return self::manageBtns($code);
    }

    /** Boutons Annuler + Reporter (+ Google Agenda optionnel) */
    private static function manageBtns(string $code, bool $withGcal = false): string
    {
        $cancel = self::cancelUrlDirect($code);
        $report = self::reportUrlDirect($code);
        $gcal = self::gcalAddUrl($code);

        $html = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 8px 0;">'
            . '<tr><td align="center" style="padding:6px;">'
            . '<a href="' . self::h($cancel) . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;min-width:220px;padding:14px 22px;font-size:14px;font-weight:800;'
            . 'color:#fff;text-decoration:none;border-radius:12px;background:linear-gradient(135deg,#ef4444,#b91c1c);'
            . 'box-shadow:0 10px 24px rgba(185,28,28,.32);">✕ Annuler mon rendez-vous</a>'
            . '</td></tr>'
            . '<tr><td align="center" style="padding:6px;">'
            . '<a href="' . self::h($report) . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;min-width:220px;padding:14px 22px;font-size:14px;font-weight:800;'
            . 'color:#fff;text-decoration:none;border-radius:12px;background:linear-gradient(135deg,#1d4ed8,#0b3d6e);'
            . 'box-shadow:0 10px 24px rgba(11,61,110,.32);">↻ Reporter mon rendez-vous</a>'
            . '</td></tr>';
        if ($withGcal) {
            $html .= '<tr><td align="center" style="padding:6px;">'
                . '<a href="' . self::h($gcal) . '" target="_blank" rel="noopener noreferrer" '
                . 'style="display:inline-block;min-width:220px;padding:14px 22px;font-size:14px;font-weight:800;'
                . 'color:#fff;text-decoration:none;border-radius:12px;background:linear-gradient(135deg,#4285f4,#1a73e8);'
                . 'box-shadow:0 10px 24px rgba(66,133,244,.32);">📅 Ajouter à Google Agenda</a>'
                . '</td></tr>';
        }
        $html .= '</table>'
            . '<p style="margin:8px 0 0 0;text-align:center;font-size:13px;color:#64748b;">'
            . 'Votre code : <strong style="color:#0b3d6e;">' . self::h($code) . '</strong></p>';
        return $html;
    }

    public static function fmtDate(string $iso): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
            return $iso !== '' ? $iso : '—';
        }
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }

    /** Confirmation client */
    public static function confirmClient(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Confirmation', 'success');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::p('Votre rendez-vous est <strong>confirmé</strong>. Votre code personnel (unique) est ci-dessous.');
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                '📍 <strong>Adresse :</strong> 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . '☎ <strong>Tél. fixe :</strong> +243 84 444 4486<br>'
                . '🔔 Rappels automatiques : <strong>1 jour avant</strong> et <strong>30 minutes avant</strong> le rendez-vous.<br>'
                . '📄 Un <strong>PDF de confirmation</strong> est joint : imprimez-le et apportez-le à l’agence.<br>'
                . '📅 Une <strong>invitation agenda</strong> (.ics) est aussi jointe : ouvrez-la ou utilisez « Ajouter à l’agenda » dans Gmail / Outlook pour l’enregistrer automatiquement.',
                'info'
            );
            $inner .= PfMailTemplates::p('<strong>Besoin d’annuler ou de reporter ?</strong> Utilisez les boutons ci-dessous :');
            $inner .= self::manageBtns($code);
            $inner .= PfMailTemplates::ctaBtn('Prendre un autre rendez-vous', self::bookUrl(), 'navy');
        } else {
            $inner = '<p>Bonjour ' . $nom . ',</p><p>RDV confirmé. Code : <strong>' . self::h($code) . '</strong></p>'
                . self::detailsCard($appt) . self::cancelBtn($code);
        }
        return [
            'subject' => 'Confirmation RDV – ' . $code,
            'html' => self::wrap('Rendez-vous confirmé', $inner, 'success'),
            'alt' => 'RDV confirmé ' . $code . ' le ' . ($appt['date_rdv'] ?? '') . ' à ' . ($appt['heure_rdv'] ?? '')
                . '. PDF et invitation agenda (.ics) joints à cet e-mail.',
        ];
    }

    /** E-mail client quand l’admin prend le rendez-vous depuis un dossier Tombola Visa. */
    public static function confirmTombolaAdmin(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $date = self::h(self::fmtDate((string) ($appt['date_rdv'] ?? '')));
        $heure = self::h($appt['heure_rdv'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $cancel = self::cancelUrlDirect($code);
        $wa = 'https://wa.me/12063363900';
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::p(
                'L’agence a pris un rendez-vous pour vous le <strong>' . $date . '</strong> à <strong>' . $heure . '</strong>.'
            );
            $inner .= PfMailTemplates::p('Merci d’arriver <strong>10 minutes avant</strong> l’heure du rendez-vous.');
            $inner .= PfMailTemplates::p('En cas d’empêchement, vous pouvez annuler le rendez-vous via le bouton ci-dessous.');
            $inner .= PfMailTemplates::ctaBtn('Annuler le rendez-vous', $cancel, 'urgent');
            $inner .= PfMailTemplates::noteBox(
                '📍 <strong>Adresse :</strong> 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . '💬 <strong>WhatsApp :</strong> <a href="' . self::h($wa) . '" style="color:#0b3d6e;font-weight:800;">+1 (206) 336-3900</a><br>'
                . '☎ <strong>Tél. fixe :</strong> +243 84 444 4486',
                'info'
            );
        } else {
            $inner = '<p>Bonjour ' . $nom . ',</p>'
                . '<p>L’agence a pris un rendez-vous pour vous le <strong>' . $date . '</strong> à <strong>' . $heure . '</strong>.</p>'
                . '<p>Merci d’arriver <strong>10 minutes avant</strong> l’heure du rendez-vous.</p>'
                . '<p>En cas d’empêchement, vous pouvez annuler le rendez-vous via le bouton ci-dessous.</p>'
                . '<p><a href="' . self::h($cancel) . '">Annuler le rendez-vous</a></p>'
                . '<p>110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . 'WhatsApp : +1 (206) 336-3900<br>Tél. fixe : +243 84 444 4486</p>';
        }
        $plainNom = trim((string) ($appt['nom'] ?? ''));
        $plainDate = self::fmtDate((string) ($appt['date_rdv'] ?? ''));
        $plainHeure = trim((string) ($appt['heure_rdv'] ?? ''));
        return [
            'subject' => 'Prise de Rendez-vous',
            'html' => self::wrap('Prise de Rendez-vous', $inner, 'navy'),
            'alt' => 'Bonjour ' . $plainNom . ', l’agence a pris un rendez-vous pour vous le ' . $plainDate
                . ' à ' . $plainHeure . '. Arrivez 10 minutes avant. Annuler : ' . $cancel
                . '. Adresse : 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa. WhatsApp +1 (206) 336-3900. Tél. fixe +243 84 444 4486.',
        ];
    }

    /** Notification agence – nouvelle réservation */
    public static function confirmAgency(array $appt): array
    {
        self::ensureTemplates();
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Nouveau RDV', 'navy');
            $inner .= PfMailTemplates::p('Une nouvelle prise de rendez-vous vient d’être enregistrée.');
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            if (!empty($appt['message'])) {
                $inner .= PfMailTemplates::noteBox('<strong>Message client :</strong><br>' . nl2br(self::h($appt['message'])), 'gold');
            }
        } else {
            $inner = '<p>Nouveau RDV ' . self::h($code) . '</p>' . self::detailsCard($appt);
        }
        return [
            'subject' => 'Nouveau rendez-vous – ' . $code,
            'html' => self::wrap('Nouveau rendez-vous', $inner, 'navy'),
            'alt' => 'Nouveau RDV ' . $code,
        ];
    }

    /** Rappel J-1 */
    public static function reminder1Day(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Rappel – demain', 'gold');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::p('Votre rendez-vous a lieu <strong>demain</strong>. Pensez à vous organiser.');
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                '📍 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . 'Vous recevrez un second rappel <strong>30 minutes</strong> avant l’heure.',
                'info'
            );
            $inner .= self::cancelBtn($code);
        } else {
            $inner = '<p>Rappel J-1 pour ' . $nom . '</p>' . self::detailsCard($appt) . self::cancelBtn($code);
        }
        return [
            'subject' => 'Rappel – RDV demain (' . $code . ')',
            'html' => self::wrap('Rappel : rendez-vous demain', $inner, 'navy'),
            'alt' => 'Rappel RDV demain ' . $code,
        ];
    }

    /** Rappel 30 minutes – client */
    public static function reminder30Min(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Dans ~30 minutes', 'warn');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::p(
                'Votre rendez-vous commence dans environ <strong>30 minutes</strong>. '
                . 'Nous vous attendons à l’agence Paisible Fly !'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                '📍 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.',
                'info'
            );
            $inner .= self::cancelBtn($code);
        } else {
            $inner = '<p>RDV dans ~30 min</p>' . self::detailsCard($appt) . self::cancelBtn($code);
        }
        return [
            'subject' => 'Rappel – RDV dans 30 minutes (' . $code . ')',
            'html' => self::wrap('Rappel : dans 30 minutes', $inner, 'urgent'),
            'alt' => 'Rappel RDV 30 min ' . $code,
        ];
    }

    /** Rappel 30 minutes – agence infos@ */
    public static function reminder30MinAgency(array $appt): array
    {
        self::ensureTemplates();
        $code = (string) ($appt['code'] ?? '');
        $nom = self::h($appt['nom'] ?? 'Client');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Dans ~30 minutes', 'urgent');
            $inner .= PfMailTemplates::p(
                'Rappel agence : le rendez-vous de <strong>' . $nom . '</strong> '
                . '(<strong>' . self::h($code) . '</strong>) commence dans environ <strong>30 minutes</strong>.'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            if (!empty($appt['telephone'])) {
                $inner .= PfMailTemplates::noteBox(
                    '📞 Client : ' . self::h((string) $appt['telephone'])
                    . (!empty($appt['email']) ? '<br>✉ ' . self::h((string) $appt['email']) : ''),
                    'gold'
                );
            }
        } else {
            $inner = '<p>RDV dans ~30 min – ' . self::h($code) . '</p>' . self::detailsCard($appt);
        }
        return [
            'subject' => 'Agence – RDV dans 30 minutes (' . $code . ')',
            'html' => self::wrap('Rappel agence : dans 30 minutes', $inner, 'urgent'),
            'alt' => 'Rappel agence RDV 30 min ' . $code,
        ];
    }

    /** @deprecated alias compat */
    public static function reminder45Min(array $appt): array
    {
        return self::reminder30Min($appt);
    }

    /** Annulation – client (accusé + bouton nouveau RDV) */
    public static function cancelClient(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Accusé de réception', 'urgent');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::p(
                'Nous confirmons l’<strong>annulation</strong> de votre rendez-vous '
                . '<strong>' . self::h($code) . '</strong>. Cet e-mail constitue votre accusé de réception.'
            );
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::p('Souhaitez-vous reprendre un rendez-vous ?');
            $inner .= PfMailTemplates::ctaBtn('Prendre un nouveau rendez-vous', self::bookUrl(), 'navy');
        } else {
            $inner = '<p>Accusé d’annulation pour ' . self::h($code) . '</p>' . self::detailsCard($appt)
                . '<p><a href="' . self::h(self::bookUrl()) . '">Prendre un nouveau rendez-vous</a></p>';
        }
        return [
            'subject' => 'Accusé de réception – Annulation ' . $code,
            'html' => self::wrap('Accusé de réception – Annulation', $inner, 'urgent'),
            'alt' => 'Annulation confirmée ' . $code . ' – https://paisiblefly.com/rendez-vous',
        ];
    }

    /** Annulation – agence infos@ (sans bouton client) */
    public static function cancelAgency(array $appt): array
    {
        self::ensureTemplates();
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Annulation client', 'urgent');
            $inner .= PfMailTemplates::p('Un client a annulé son rendez-vous. Détails ci-dessous.');
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
        } else {
            $inner = '<p>Annulation ' . self::h($code) . '</p>' . self::detailsCard($appt);
        }
        return [
            'subject' => 'Annulation RDV client – ' . $code,
            'html' => self::wrap('Annulation de rendez-vous (agence)', $inner, 'urgent'),
            'alt' => 'Annulation RDV ' . $code,
        ];
    }

    /** Report client → confirmation client (nouveaux créneaux + boutons) */
    public static function rescheduleClient(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Rendez-vous reporté', 'gold');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::highlightBox(
                'Nouvelle date confirmée',
                'Votre rendez-vous <strong>' . self::h($code) . '</strong> a bien été <strong>reporté</strong>. '
                . 'Conservez votre code personnel.',
                'success'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                '📍 <strong>Adresse :</strong> 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . '📄 <strong>PDF joint :</strong> confirmation reportée avec QR code (vérification sur checking-rdv).<br>'
                . '🔔 Les rappels automatiques seront recalculés sur la nouvelle date.',
                'info'
            );
            $inner .= PfMailTemplates::p('<strong>Gérer mon rendez-vous :</strong>');
            $inner .= self::manageBtns($code, true);
        } else {
            $inner = '<p>RDV reporté ' . self::h($code) . '</p>' . self::detailsCard($appt) . self::manageBtns($code, true);
        }
        return [
            'subject' => 'Rendez-vous reporté – ' . $code,
            'html' => self::wrap('Rendez-vous reporté', $inner, 'navy'),
            'alt' => 'RDV reporté ' . $code . ' → ' . ($appt['date_rdv'] ?? '') . ' ' . ($appt['heure_rdv'] ?? ''),
        ];
    }

    /** Report initié par le client → mail agence */
    public static function rescheduleAgencyClient(array $appt): array
    {
        self::ensureTemplates();
        $code = (string) ($appt['code'] ?? '');
        $nom = self::h($appt['nom'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Report client', 'gold');
            $inner .= PfMailTemplates::p(
                'Le client <strong>' . $nom . '</strong> a reporté son rendez-vous '
                . '<strong>' . self::h($code) . '</strong>.'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
        } else {
            $inner = '<p>Report client ' . self::h($code) . '</p>' . self::detailsCard($appt);
        }
        return [
            'subject' => 'Report RDV client – ' . $code,
            'html' => self::wrap('Report de rendez-vous (client)', $inner, 'navy'),
            'alt' => 'Report client ' . $code,
        ];
    }

    /** Report initié par l’agence → mail client */
    public static function rescheduleClientByAgency(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? '');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Date modifiée', 'info');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::highlightBox(
                'Indisponibilité agence',
                'L’agence <strong>Paisible Fly</strong> vient de changer la date de votre rendez-vous '
                . '<strong>' . self::h($code) . '</strong> suite à une indisponibilité. '
                . 'Merci de votre compréhension.',
                'info'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                '📍 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . '📄 PDF + invitation agenda (.ics) joints à cet e-mail.<br>'
                . '📅 Utilisez le bouton Google Agenda ci-dessous pour synchroniser la nouvelle date.',
                'info'
            );
            $inner .= PfMailTemplates::p('<strong>Gérer mon rendez-vous :</strong>');
            $inner .= self::manageBtns($code, true);
        } else {
            $inner = '<p>Date modifiée par l’agence</p>' . self::detailsCard($appt) . self::manageBtns($code, true);
        }
        return [
            'subject' => 'Nouvelle date de rendez-vous – ' . $code,
            'html' => self::wrap('Nouvelle date de rendez-vous', $inner, 'navy'),
            'alt' => 'Nouvelle date RDV ' . $code,
        ];
    }

    /** Report initié par un agent → mail agence */
    public static function rescheduleAgencyByAgent(array $appt, string $agentName): array
    {
        self::ensureTemplates();
        $code = (string) ($appt['code'] ?? '');
        $client = self::h($appt['nom'] ?? '');
        $agent = self::h($agentName !== '' ? $agentName : 'Agent');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Report agent', 'navy');
            $inner .= PfMailTemplates::p(
                'L’agent <strong>' . $agent . '</strong> vient de reporter le rendez-vous de '
                . '<strong>' . $client . '</strong> (' . self::h($code) . ').'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
        } else {
            $inner = '<p>Agent ' . $agent . ' a reporté ' . $client . ' / ' . self::h($code) . '</p>'
                . self::detailsCard($appt);
        }
        return [
            'subject' => 'Agent ' . $agentName . ' – Report RDV ' . $code,
            'html' => self::wrap('Report de rendez-vous (agent)', $inner, 'navy'),
            'alt' => 'Agent ' . $agentName . ' a reporté ' . $code,
        ];
    }

    /** Remerciement client après validation admin du RDV */
    public static function thankYouClient(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h($appt['nom'] ?? 'Client');
        $code = (string) ($appt['code'] ?? '');
        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Merci de votre visite', 'success');
            $inner .= PfMailTemplates::p('Très cher client <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::highlightBox(
                'Rendez-vous ' . self::h($code),
                'Nous vous remercions de votre passage au sein de notre agence. '
                . 'Ça a été un plaisir d’échanger avec vous.',
                'success'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                '✨ Nous serons très heureux de vous revoir un jour à nouveau.<br>'
                . '📍 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.',
                'gold'
            );
            $inner .= PfMailTemplates::thanksBox(
                'Paisible Fly – Agency',
                'Avec toute notre gratitude — à bientôt.',
                'success'
            );
            $inner .= PfMailTemplates::ctaBtn('Reprendre rendez-vous', self::bookUrl(), 'navy');
        } else {
            $inner = '<p>Très cher client ' . $nom . ',</p>'
                . '<p>Merci pour votre passage (RDV ' . self::h($code) . '). '
                . 'Nous serons heureux de vous revoir.</p>'
                . self::detailsCard($appt);
        }

        /* Enveloppe légère avec accents « lumière » (compatible clients mail) */
        $glow = '<div style="margin:0 0 18px 0;padding:18px 16px;border-radius:18px;'
            . 'background:linear-gradient(135deg,#ecfdf5 0%,#eff6ff 45%,#fffbeb 100%);'
            . 'border:1px solid #86efac;box-shadow:0 12px 36px rgba(5,150,105,.12);">'
            . '<div style="text-align:center;font-size:28px;line-height:1;margin-bottom:8px;">🌟</div>'
            . $inner
            . '</div>';

        return [
            'subject' => 'Merci pour votre visite – ' . $code . ' – Paisible Fly',
            'html' => self::wrap('Merci – Paisible Fly', $glow, 'success'),
            'alt' => 'Très cher client ' . ($appt['nom'] ?? '') . ', merci pour votre passage (RDV ' . $code
                . '). Nous serons heureux de vous revoir.',
        ];
    }

    /** Client absent / RDV du jour non validé par l’agence */
    public static function noShowClient(array $appt): array
    {
        self::ensureTemplates();
        $nom = self::h(trim((string) ($appt['nom'] ?? 'Client')));
        $code = (string) ($appt['code'] ?? '');
        $objet = trim((string) ($appt['objet'] ?? ''));
        if ($objet === '') {
            $objet = 'votre demande';
        }
        $objetH = self::h($objet);
        $dateFr = self::fmtDate((string) ($appt['date_rdv'] ?? ''));
        $heure = trim((string) ($appt['heure_rdv'] ?? ''));
        $quand = $dateFr . ($heure !== '' ? ' à ' . $heure : '');
        $book = self::bookUrl();

        $inner = '';
        if (class_exists('PfMailTemplates', false)) {
            $inner .= PfMailTemplates::badge('Rendez-vous non honoré', 'urgent');
            $inner .= PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,');
            $inner .= PfMailTemplates::p(
                'Nous vous écrivons au sujet de votre rendez-vous prévu le <strong>' . self::h($quand) . '</strong>.'
            );
            $inner .= PfMailTemplates::highlightBox(
                'Objet : ' . $objetH,
                'Ce rendez-vous n’a <strong>pas été honoré</strong> : vous ne vous êtes pas présenté au bureau '
                . 'et l’agence n’a donc pas pu le valider. Le créneau est désormais clos.',
                'urgent'
            );
            $inner .= self::codeBadge($code);
            $inner .= self::detailsCard($appt);
            $inner .= PfMailTemplates::noteBox(
                'Si vous souhaitez <strong>repasser au bureau</strong>, il vous faut <strong>prendre un nouveau rendez-vous</strong>. '
                . 'L’ancien créneau ne peut plus être utilisé.<br>'
                . '📍 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.<br>'
                . '☎ +243 84 444 4486',
                'info'
            );
            $inner .= PfMailTemplates::ctaBtn('Prendre un nouveau rendez-vous', $book, 'navy');
            $inner .= PfMailTemplates::thanksBox(
                'Paisible Fly – Agency',
                'Nous vous remercions de votre compréhension et restons à votre écoute. À très bientôt.',
                'gold'
            );
        } else {
            $cta = '<p style="text-align:center;margin:24px 0;">'
                . '<a href="' . self::h($book) . '" style="display:inline-block;padding:14px 26px;background:#0b3d6e;'
                . 'color:#fff;text-decoration:none;border-radius:12px;font-weight:800;">Prendre un nouveau rendez-vous</a></p>';
            $inner = '<p>Bonjour ' . $nom . ',</p>'
                . '<p>Votre rendez-vous du <strong>' . self::h($quand) . '</strong> concernant '
                . '<strong>' . $objetH . '</strong> n’a pas été honoré.</p>'
                . self::detailsCard($appt)
                . '<p>Pour revenir au bureau, veuillez prendre un <strong>nouveau rendez-vous</strong>.</p>'
                . $cta
                . '<p>Merci de votre compréhension.<br>Paisible Fly – Agency</p>';
        }

        $frame = '<div style="margin:0 0 8px 0;padding:4px;border-radius:20px;'
            . 'background:linear-gradient(135deg,#fff7ed 0%,#fef2f2 50%,#fffbeb 100%);">'
            . '<div style="padding:8px 10px 14px;border-radius:16px;background:#fff;">'
            . $inner
            . '</div></div>';

        return array(
            'subject' => 'Rendez-vous non honoré – ' . $objet . ' – ' . $code,
            'html' => self::wrap('Rendez-vous non honoré', $frame, 'urgent'),
            'alt' => 'Bonjour ' . ($appt['nom'] ?? '') . ', votre rendez-vous du ' . $quand
                . ' (objet : ' . $objet . ') n’a pas été honoré. Pour revenir au bureau, '
                . 'prenez un nouveau rendez-vous : ' . $book . '. Merci — Paisible Fly.',
        );
    }
}
