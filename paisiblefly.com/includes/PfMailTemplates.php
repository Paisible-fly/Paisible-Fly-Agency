<?php
/**
 * Templates HTML e-mails Paisible Fly
 * Charte navy / or — badges, cartes, CTA (compatible clients mail)
 */

class PfMailTemplates
{
    /* ========== Structure ========== */

    public static function wrap(string $title, string $innerHtml, string $accent = 'navy'): string
    {
        $year = date('Y');
        $headerBg = $accent === 'urgent'
            ? 'linear-gradient(120deg,#7f1d1d 0%,#b91c1c 45%,#ea580c 100%)'
            : ($accent === 'success'
                ? 'linear-gradient(120deg,#064e3b 0%,#059669 50%,#10b981 100%)'
                : 'linear-gradient(120deg,#06102a 0%,#0b3d6e 55%,#16305f 100%)');

        return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light">'
            . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title></head>'
            . '<body style="margin:0;padding:0;background:#e8eef8;font-family:Segoe UI,Roboto,Arial,Helvetica,sans-serif;color:#1a2744;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#e8eef8;padding:28px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="640" cellspacing="0" cellpadding="0" style="max-width:640px;width:100%;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 16px 40px rgba(6,16,42,0.14);">'

            /* Header */
            . '<tr><td style="background:' . $headerBg . ';padding:0;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0">'
            . '<tr><td style="padding:26px 28px 18px 28px;color:#fff;">'
            . '<div style="font-size:11px;letter-spacing:1.4px;opacity:0.88;text-transform:uppercase;font-weight:700;">Paisible Fly – Agency</div>'
            . '<div style="font-size:22px;font-weight:800;margin-top:8px;line-height:1.25;letter-spacing:0.2px;">'
            . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>'
            . '</td></tr>'
            . '<tr><td style="height:5px;background:linear-gradient(90deg,#e4c35a,#c9a227,#fde68a,#c9a227);"></td></tr>'
            . '</table></td></tr>'

            /* Body */
            . '<tr><td style="padding:30px 28px 10px 28px;font-size:15px;line-height:1.75;color:#1a2744;background:#ffffff;">'
            . $innerHtml
            . '</td></tr>'

            /* Footer */
            . '<tr><td style="padding:10px 28px 28px 28px;background:#ffffff;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:8px;">'
            . '<tr><td style="border-top:1px solid #e5eaf2;padding-top:18px;">'
            . '<div style="font-size:13px;font-weight:800;color:#0b3d6e;margin-bottom:6px;">Paisible Fly – Agency</div>'
            . '<div style="font-size:12px;color:#64748b;line-height:1.6;">'
            . '110, Av. Lokolela, Kinshasa – RDC<br>'
            . '<a href="mailto:infos@paisiblefly.com" style="color:#0b3d6e;text-decoration:none;font-weight:700;">infos@paisiblefly.com</a>'
            . ' · <a href="https://www.paisiblefly.com" style="color:#0b3d6e;text-decoration:none;">www.paisiblefly.com</a><br>'
            . '© ' . $year . ' Paisible Fly — Confiance · Accompagnement · Excellence'
            . '</div></td></tr></table>'
            . '</td></tr>'

            . '</table></td></tr></table></body></html>';
    }

    /* ========== Composants UI ========== */

    public static function p(string $html): string
    {
        return '<p style="margin:0 0 16px 0;font-size:15px;line-height:1.75;color:#1e293b;">' . $html . '</p>';
    }

    public static function badge(string $label, string $tone = 'navy'): string
    {
        $map = [
            'navy'    => 'linear-gradient(135deg,#0b3d6e,#16305f);box-shadow:0 8px 18px rgba(11,61,110,0.28);',
            'success' => 'linear-gradient(135deg,#059669,#10b981);box-shadow:0 8px 20px rgba(5,150,105,0.28);',
            'gold'    => 'linear-gradient(135deg,#c9a227,#e4c35a);box-shadow:0 8px 18px rgba(201,162,39,0.32);color:#06102a;',
            'info'    => 'linear-gradient(135deg,#2563eb,#1d4ed8);box-shadow:0 8px 20px rgba(37,99,235,0.28);',
            'warn'    => 'linear-gradient(135deg,#ea580c,#f59e0b);box-shadow:0 8px 18px rgba(234,88,12,0.28);',
            'urgent'  => 'linear-gradient(135deg,#dc2626,#b91c1c);box-shadow:0 8px 18px rgba(220,38,38,0.28);',
        ];
        $style = $map[$tone] ?? $map['navy'];
        $color = (strpos($style, 'color:') !== false) ? '' : 'color:#ffffff;';
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px 0;">'
            . '<tr><td align="center">'
            . '<div style="display:inline-block;background:' . $style . $color
            . 'padding:12px 22px;border-radius:999px;font-weight:800;font-size:13px;letter-spacing:0.4px;">'
            . $label . '</div>'
            . '</td></tr></table>';
    }

    public static function highlightBox(string $title, string $body, string $tone = 'info'): string
    {
        $styles = [
            'info'    => ['bg' => 'linear-gradient(145deg,#eff6ff,#dbeafe)', 'bd' => '#93c5fd', 'title' => '#1e40af', 'body' => '#0b2c5c'],
            'success' => ['bg' => 'linear-gradient(145deg,#ecfdf5,#d1fae5)', 'bd' => '#6ee7b7', 'title' => '#065f46', 'body' => '#064e3b'],
            'gold'    => ['bg' => 'linear-gradient(145deg,#fffbeb,#fef3c7)', 'bd' => '#fcd34d', 'title' => '#92400e', 'body' => '#78350f'],
            'warn'    => ['bg' => 'linear-gradient(145deg,#fff7ed,#ffedd5)', 'bd' => '#fdba74', 'title' => '#9a3412', 'body' => '#7c2d12'],
            'urgent'  => ['bg' => 'linear-gradient(145deg,#fef2f2,#fee2e2)', 'bd' => '#fca5a5', 'title' => '#991b1b', 'body' => '#7f1d1d'],
            'navy'    => ['bg' => 'linear-gradient(145deg,#f1f5f9,#e2e8f0)', 'bd' => '#94a3b8', 'title' => '#0b3d6e', 'body' => '#1e293b'],
        ];
        $s = $styles[$tone] ?? $styles['info'];
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:8px 0 20px 0;">'
            . '<tr><td style="background:' . $s['bg'] . ';border:1px solid ' . $s['bd'] . ';'
            . 'border-radius:14px;padding:18px 16px;text-align:center;">'
            . '<div style="font-size:12px;font-weight:800;color:' . $s['title'] . ';text-transform:uppercase;letter-spacing:0.8px;">'
            . $title . '</div>'
            . '<div style="font-size:15px;font-weight:700;color:' . $s['body'] . ';margin-top:8px;line-height:1.55;">'
            . $body . '</div>'
            . '</td></tr></table>';
    }

    public static function noteBox(string $html, string $tone = 'gold'): string
    {
        $border = $tone === 'urgent' ? '#dc2626' : ($tone === 'info' ? '#2563eb' : '#c9a227');
        $bg = $tone === 'urgent'
            ? 'linear-gradient(180deg,#fef2f2,#fff)'
            : ($tone === 'info'
                ? 'linear-gradient(180deg,#eff6ff,#fff)'
                : 'linear-gradient(180deg,#fffbeb,#fff)');
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:10px 0 18px 0;">'
            . '<tr><td style="background:' . $bg . ';border:1px solid #e2e8f0;border-left:4px solid ' . $border . ';'
            . 'border-radius:14px;padding:16px 16px;font-size:14px;line-height:1.65;color:#334155;">'
            . $html
            . '</td></tr></table>';
    }

    public static function thanksBox(string $title, string $body, string $tone = 'gold'): string
    {
        if ($tone === 'success') {
            $bg = '#ecfdf5'; $bd = '#86efac'; $t = '#166534'; $b = '#14532d';
        } elseif ($tone === 'info') {
            $bg = '#eff6ff'; $bd = '#93c5fd'; $t = '#1e40af'; $b = '#1e3a8a';
        } else {
            $bg = '#fff7ed'; $bd = '#fdba74'; $t = '#9a3412'; $b = '#7c2d12';
        }
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0 8px 0;">'
            . '<tr><td style="background:' . $bg . ';border:1px solid ' . $bd . ';border-radius:14px;padding:16px 18px;">'
            . '<div style="font-size:15px;color:' . $t . ';font-weight:800;margin-bottom:6px;">' . $title . '</div>'
            . '<div style="font-size:14px;color:' . $b . ';line-height:1.65;">' . $body . '</div>'
            . '</td></tr></table>';
    }

    public static function infoCard(string $rowsHtml): string
    {
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:10px 0 18px 0;'
            . 'background:linear-gradient(180deg,#f8fafc,#f1f5f9);border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">'
            . '<tr><td style="padding:6px 16px 10px 16px;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0">'
            . $rowsHtml
            . '</table></td></tr></table>';
    }

    public static function infoRow(string $label, string $valuePlaceholder): string
    {
        return '<tr>'
            . '<td style="padding:10px 0;border-bottom:1px solid #e2e8f0;color:#64748b;width:42%;font-size:13px;font-weight:600;">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #e2e8f0;color:#0b2c5c;font-weight:700;font-size:14px;">'
            . $valuePlaceholder . '</td></tr>';
    }

    public static function infoBox(string $label, string $valuePlaceholder): string
    {
        return self::infoRow($label, $valuePlaceholder);
    }

    public static function btn(string $label, string $url, string $bg = '#0b3d6e'): string
    {
        if ($bg === '#b91c1c' || $bg === '#dc2626') {
            return self::ctaBtn($label, $url, 'urgent');
        }
        if ($bg === '#16a34a' || $bg === '#059669') {
            return self::ctaBtn($label, $url, 'success');
        }
        return self::ctaBtn($label, $url, 'navy');
    }

    public static function ctaBtn(string $label, string $url, string $tone = 'gold'): string
    {
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        if ($tone === 'urgent') {
            $bg = 'linear-gradient(135deg,#ef4444,#b91c1c)'; $fg = '#ffffff'; $shadow = 'rgba(185,28,28,0.35)'; $fallback = '#b91c1c';
        } elseif ($tone === 'success') {
            $bg = 'linear-gradient(135deg,#34d399,#059669)'; $fg = '#ffffff'; $shadow = 'rgba(5,150,105,0.35)'; $fallback = '#059669';
        } elseif ($tone === 'navy') {
            $bg = 'linear-gradient(135deg,#1d4ed8,#0b3d6e)'; $fg = '#ffffff'; $shadow = 'rgba(11,61,110,0.35)'; $fallback = '#0b3d6e';
        } else {
            $bg = 'linear-gradient(135deg,#e4c35a 0%,#c9a227 45%,#a8871a 100%)'; $fg = '#06102a'; $shadow = 'rgba(201,162,39,0.38)'; $fallback = '#c9a227';
        }
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:26px 0 12px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="' . $fallback . '" style="border-radius:14px;background:' . $bg . ';'
            . 'box-shadow:0 12px 28px ' . $shadow . ';">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 34px;font-size:15px;font-weight:800;letter-spacing:0.35px;'
            . 'color:' . $fg . ';text-decoration:none;border-radius:14px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ ' . $safeLabel . '</a>'
            . '</td></tr></table>'
            . '</td></tr></table>';
    }

    public static function ctaActionBtn(string $label, string $url): string
    {
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return self::ctaBtn($label, $url, 'gold')
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">'
            . '<div style="margin-top:4px;font-size:12px;color:#64748b;line-height:1.5;">'
            . 'Ou copiez ce lien :<br>'
            . '<a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;text-decoration:underline;">'
            . $safeUrl . '</a></div></td></tr></table>';
    }

    public static function chronoBlock(string $display, bool $urgent = false): string
    {
        $bg = $urgent
            ? 'linear-gradient(135deg,#b91c1c,#ea580c)'
            : 'linear-gradient(135deg,#059669,#10b981)';
        $label = $urgent ? 'Temps restant — URGENT' : 'Temps restant sur votre chronomètre';
        $fallback = $urgent ? '#b91c1c' : '#059669';
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0 12px 0;">'
            . '<tr><td align="center" bgcolor="' . $fallback . '" style="background:' . $bg . ';border-radius:16px;padding:22px 16px;color:#fff;'
            . 'box-shadow:0 12px 28px rgba(0,0,0,0.18);">'
            . '<div style="font-size:11px;letter-spacing:1.2px;text-transform:uppercase;opacity:0.92;font-weight:800;">⏱ ' . $label . '</div>'
            . '<div style="font-size:30px;font-weight:800;letter-spacing:3px;margin-top:10px;">'
            . htmlspecialchars($display, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div style="font-size:10px;margin-top:8px;opacity:0.9;letter-spacing:1px;">HEURES &nbsp;·&nbsp; MINUTES &nbsp;·&nbsp; SECONDES</div>'
            . '</td></tr></table>';
    }

    /* ========== Templates métier ========== */

    public static function adminDirectCandidate(
        string $nom,
        string $dossier,
        string $subject,
        string $messageHtml,
        string $actionUrl = '',
        string $actionLabel = 'Accéder maintenant'
    ): array {
        $cta = $actionUrl !== ''
            ? self::ctaActionBtn($actionLabel !== '' ? $actionLabel : 'Accéder maintenant', $actionUrl)
            : '';

        $inner = self::badge('✉ Message de l’agence', 'navy')
            . self::p('Bonjour <strong>' . htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') . '</strong>,')
            . self::p('Vous avez reçu un message important de <strong>Paisible Fly – Agency</strong> '
                . 'concernant votre dossier <strong>' . htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8') . '</strong>.')
            . self::noteBox($messageHtml, 'gold')
            . $cta
            . self::thanksBox(
                'Nous restons à vos côtés',
                'Toute l’équipe Paisible Fly vous accompagne avec professionnalisme dans vos démarches d’études à l’étranger.',
                'gold'
            );

        return [
            'subject' => $subject,
            'html'    => self::wrap($subject !== '' ? $subject : 'Message de l’agence', $inner),
        ];
    }

    public static function adminLogin(): array
    {
        $inner = self::badge('🔐 Connexion admin', 'navy')
            . self::p('Bonjour <strong>Tayler Lundvall</strong>,')
            . self::highlightBox(
                'Accès espace admin',
                'Une connexion à votre compte administrateur Paisible Fly vient d’être effectuée.',
                'info'
            )
            . self::infoCard(
                self::infoRow('Date / heure', '{{ date_connexion }}')
                . self::infoRow('Adresse IP', '{{ ip_connexion }}')
                . self::infoRow('Navigateur', '{{ navigateur }}')
            )
            . self::noteBox(
                '<strong>Sécurité :</strong> Si vous n’êtes pas à l’origine de cette connexion, '
                . 'changez immédiatement le mot de passe admin et contactez le support technique.',
                'urgent'
            )
            . self::ctaBtn('Ouvrir l’admin', '{{ admin_url }}', 'gold')
            . self::thanksBox(
                'Paisible Fly – Agency',
                'Chaque connexion admin est journalisée pour protéger votre espace.',
                'info'
            );
        return [
            'subject' => 'Connexion admin — Paisible Fly',
            'html'    => self::wrap('Connexion administrateur', $inner),
        ];
    }

    /** Connexion d’un agent invité sur l’espace de travail admin */
    public static function agentWorkspaceLogin(): array
    {
        $inner = self::badge('👤 Agent connecté', 'navy')
            . self::p('Bonjour <strong>Tayler Lundvall</strong>,')
            . self::highlightBox(
                'Espace de travail',
                'L’agent <strong>{{ agent_nom }}</strong> vient de se connecter à son espace de travail admin.',
                'info'
            )
            . self::infoCard(
                self::infoRow('Agent', '{{ agent_nom }}')
                . self::infoRow('Rôle', '{{ agent_role }}')
                . self::infoRow('E-mail', '{{ agent_email }}')
                . self::infoRow('Date / heure', '{{ date_connexion }}')
                . self::infoRow('Adresse IP', '{{ ip_connexion }}')
                . self::infoRow('Navigateur', '{{ navigateur }}')
            )
            . self::noteBox(
                'Vous recevrez aussi une notification dans l’icône cloche de l’admin '
                . 'lorsque cet agent est détecté en ligne.',
                'info'
            )
            . self::ctaBtn('Ouvrir l’admin', '{{ admin_url }}', 'gold')
            . self::thanksBox(
                'Paisible Fly – Agency',
                'Surveillance des accès agents activée.',
                'info'
            );
        return [
            'subject' => 'Agent connecté — {{ agent_nom }} — Paisible Fly',
            'html'    => self::wrap('Connexion agent', $inner),
        ];
    }

    public static function firstLoginAgency(): array
    {
        $inner = self::badge('🔔 Nouvelle connexion', 'info')
            . self::p('Chère agence <strong>Paisible Fly</strong>, un nouveau candidat vient de se connecter à son compte.')
            . self::highlightBox(
                'Décision',
                'Le candidat <strong>{{ numero_dossier }}</strong> est déclaré(e) '
                . '<span style="color:#059669;">{{ decision_statut }}</span>.',
                'success'
            )
            . self::p('Merci d’entrer en contact avec le candidat. Coordonnées :')
            . self::infoCard(
                self::infoRow('Nom complet', '{{ nom_complet }}')
                . self::infoRow('Numéro de dossier', '{{ numero_dossier }}')
                . self::infoRow('Programme', '{{ programme }}')
                . self::infoRow('Filière', '{{ filiere }}')
                . self::infoRow('E-mail', '{{ email_candidat }}')
                . self::infoRow('Téléphone', '{{ telephone_candidat }}')
                . self::infoRow('Analyse du profil', '{{ pourcentage_analyse }}%')
            );
        return [
            'subject' => 'Nouvelle Connexion pour le Candidat {{ numero_dossier }}',
            'html'    => self::wrap('Nouvelle connexion candidat', $inner, 'success'),
        ];
    }

    public static function firstLoginCandidate(): array
    {
        $inner = self::badge('★ Félicitations — Admissible', 'success')
            . self::p('Toutes nos félicitations ! Après l\'analyse approfondie de votre candidature, nous vous déclarons '
                . '<strong style="color:#059669;">ADMISSIBLE</strong> pour une bourse d\'études 2026-2027 en France.')
            . self::highlightBox(
                'Prochaine étape',
                'Consultez votre compte pour télécharger votre résultat au format PDF et l’imprimer.',
                'info'
            )
            . self::noteBox(
                '<strong>Note importante :</strong> À dater d’aujourd’hui, vous disposez de '
                . '<strong>72 heures (3 jours)</strong> pour vous présenter dans nos locaux afin de récupérer '
                . 'le module complet pour vos démarches.',
                'gold'
            )
            . self::p('Pour le programme choisi, les frais de dossier s’élèvent à '
                . '<strong>20$ (vingt dollars américains)</strong>, à payer dans nos locaux à Kinshasa '
                . '(ou via un moyen de paiement disponible si vous résidez hors de la ville).')
            . self::noteBox(
                '<strong>Attention :</strong> Conservez précieusement votre numéro de dossier '
                . '<strong>{{ numero_dossier }}</strong> et ne le partagez pas publiquement.',
                'urgent'
            )
            . self::ctaBtn('Connexion à mon profil', '{{ login_url }}', 'gold')
            . self::thanksBox(
                'Bienvenue chez Paisible Fly',
                'Nous sommes honorés de vous accompagner vers votre prochaine destination d’études en Europe.',
                'success'
            );
        return [
            'subject' => 'Félicitations, vous êtes admissible !',
            'html'    => self::wrap('Félicitations — Admissible', $inner, 'success'),
        ];
    }

    public static function dailyLoginCandidate(string $mailtoUrl): array
    {
        $safeMailto = htmlspecialchars($mailtoUrl, ENT_QUOTES, 'UTF-8');
        $inner = self::badge('🔐 Connexion détectée', 'navy')
            . self::p('Nos salutations cher candidat <strong>{{ nom_complet }}</strong>,')
            . self::highlightBox(
                'Sécurité du compte',
                'Votre compte a été activé. Nous espérons que c’est bien vous qui vous connectez à votre profil.',
                'info'
            )
            . self::noteBox(
                'Si vous n’êtes pas l’auteur de cette action, signalez-le immédiatement en '
                . '<a href="' . $safeMailto . '" style="color:#0b3d6e;font-weight:800;">cliquant ici</a>.',
                'urgent'
            )
            . self::thanksBox(
                'Votre sécurité avant tout',
                'L’équipe Paisible Fly surveille chaque connexion pour protéger votre dossier.',
                'info'
            );
        return [
            'subject' => 'Nouvelle Connexion - Dossier {{ numero_dossier }}',
            'html'    => self::wrap('Nouvelle connexion', $inner),
        ];
    }

    public static function downloadCandidate(): array
    {
        $inner = self::badge('📄 Téléchargement réussi', 'success')
            . self::p('Merci très cher candidat <strong>{{ numero_dossier }}</strong>, nous vous confirmons que votre lettre '
                . 'a été téléchargée avec succès. Vérifiez-la dans le gestionnaire de fichiers de votre téléphone.')
            . self::highlightBox(
                'Copie de sécurité',
                'Par mesure de prudence, nous vous la transmettons également ici afin de pouvoir la télécharger à nouveau en PDF.',
                'info'
            )
            . self::noteBox(
                '<strong>Rappel :</strong> Imprimez obligatoirement votre lettre et présentez-vous dans nos bureaux avant '
                . '<strong>72 heures</strong>. Passé ce délai, votre compte sera bloqué et votre approbation annulée.',
                'urgent'
            )
            . self::p('Prenez rendez-vous via le bouton ci-dessous pour passer au bureau.')
            . self::ctaBtn('Prendre rendez-vous', '{{ rdv_url }}', 'gold')
            . self::thanksBox(
                'Bravo pour cette étape',
                'Vous avancez dans la bonne direction. Nous vous attendons au bureau pour la suite.',
                'success'
            );
        return [
            'subject' => 'Lettre d\'Approbation réussie',
            'html'    => self::wrap('Téléchargement réussi', $inner, 'success'),
        ];
    }

    public static function downloadAgency(): array
    {
        $inner = self::badge('📥 Résultat téléchargé', 'info')
            . self::p('Votre candidat <strong>{{ nom_complet }}</strong> vient de télécharger son résultat. '
                . 'Suivez de près son dossier : une visite au bureau est probable.')
            . self::infoCard(
                self::infoRow('Numéro de dossier', '{{ numero_dossier }}')
                . self::infoRow('Programme', '{{ programme }}')
                . self::infoRow('Filière', '{{ filiere }}')
                . self::infoRow('E-mail', '{{ email_candidat }}')
                . self::infoRow('Téléphone', '{{ telephone_candidat }}')
                . self::infoRow('Analyse du profil', '{{ pourcentage_analyse }}%')
            );
        return [
            'subject' => 'Résultat Téléchargé pour le dossier {{ numero_dossier }}',
            'html'    => self::wrap('Résultat téléchargé', $inner),
        ];
    }

    /** Merci candidat — téléchargement Module Complet (HTML animé / CSS) */
    public static function moduleCompletDownloadedCandidate(): array
    {
        $inner = ''
            . '<div style="text-align:center;margin:0 0 18px 0;">'
            . '<div style="display:inline-block;width:72px;height:72px;border-radius:50%;'
            . 'background:linear-gradient(135deg,#0b3d6e,#1d4ed8,#38bdf8);'
            . 'box-shadow:0 10px 28px rgba(29,78,216,.35);line-height:72px;font-size:34px;">🎉</div>'
            . '</div>'
            . self::badge('Module Complet téléchargé', 'success')
            . self::p('Merci <strong>{{ nom_complet }}</strong> — votre téléchargement du '
                . '<strong>Module Complet</strong> (dossier <strong>{{ numero_dossier }}</strong>) '
                . 'pour la suite de vos démarches d’études a bien été enregistré.')
            . self::highlightBox(
                'Récapitulatif',
                'Date : <strong>{{ date_telechargement }}</strong><br>'
                . 'Heure : <strong>{{ heure_telechargement }}</strong> (Kinshasa)',
                'success'
            )
            . self::p('Conservez ce document précieusement. Il accompagne vos prochaines étapes avec Paisible Fly.')
            . self::ctaBtn('Ouvrir mon espace étudiant', '{{ login_url }}', 'gold')
            . self::thanksBox(
                'Merci pour votre confiance',
                'Nous restons à vos côtés pour finaliser vos démarches. — L’équipe Paisible Fly',
                'success'
            )
            /* Effets CSS (clients mail modernes) + fallback JS désactivé dans la plupart des mails */
            . '<style>'
            . '@keyframes pfPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}'
            . '@keyframes pfShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-glow{animation:pfPulse 2.4s ease-in-out infinite}'
            . '</style>'
            . '<div class="pf-glow" style="margin-top:14px;padding:12px 14px;border-radius:12px;'
            . 'background:linear-gradient(90deg,#eff6ff,#fef3c7,#ecfdf5);'
            . 'background-size:200% 200%;animation:pfShine 6s linear infinite;'
            . 'border:1px solid #bfdbfe;font-size:12px;color:#0b3d6e;text-align:center;font-weight:700;">'
            . '✦ Module final prêt — continuez vos démarches avec confiance ✦'
            . '</div>';

        return [
            'subject' => 'Merci — Module Complet téléchargé ({{ numero_dossier }})',
            'html'    => self::wrap('Merci pour votre téléchargement', $inner, 'success'),
        ];
    }

    /** Alerte agence — candidat a téléchargé le Module Complet */
    public static function moduleCompletDownloadedAgency(): array
    {
        $inner = self::badge('📥 Module Complet téléchargé', 'info')
            . self::p('Le candidat <strong>{{ nom_complet }}</strong> '
                . '(<strong>{{ numero_dossier }}</strong>) a téléchargé le fichier '
                . '<strong>Module Complet</strong>.')
            . self::infoCard(
                self::infoRow('Numéro de dossier', '{{ numero_dossier }}')
                . self::infoRow('Nom', '{{ nom_complet }}')
                . self::infoRow('Programme', '{{ programme }}')
                . self::infoRow('Filière', '{{ filiere }}')
                . self::infoRow('E-mail', '{{ email_candidat }}')
                . self::infoRow('Téléphone', '{{ telephone_candidat }}')
                . self::infoRow('Date', '{{ date_telechargement }}')
                . self::infoRow('Heure', '{{ heure_telechargement }}')
            )
            . self::p('Surveillez la suite du dossier et préparez l’accueil au bureau si besoin.');

        return [
            'subject' => 'Module Complet téléchargé — {{ numero_dossier }}',
            'html'    => self::wrap('Téléchargement Module Complet', $inner),
        ];
    }

    public static function reminderDownload(string $variant): array
    {
        if ($variant === '30m') {
            $badge = self::badge('⏰ Rappel téléchargement', 'gold');
            $msg = 'Cher candidat, pensez à télécharger le document PDF sur votre compte, à l’imprimer, puis à vous présenter dans nos locaux.';
            $tone = 'gold';
            $accent = 'navy';
        } elseif ($variant === '10h') {
            $badge = self::badge('⚠ Deuxième rappel', 'warn');
            $msg = 'Nous insistons pour la deuxième fois. Téléchargez le PDF, imprimez-le et passez au bureau. '
                . 'Dès l’arrêt du compteur, votre dossier sera automatiquement rejeté.';
            $tone = 'warn';
            $accent = 'urgent';
        } else {
            $badge = self::badge('🚨 Dernier rappel — 24 h', 'urgent');
            $msg = 'Dernière chance : il ne reste plus que <strong>24 heures</strong> avant extinction automatique du profil '
                . 'et annulation du dossier. Téléchargez rapidement votre résultat et présentez-vous au bureau.';
            $tone = 'urgent';
            $accent = 'urgent';
        }
        $inner = $badge
            . self::highlightBox('Action requise', $msg, $tone)
            . self::ctaBtn('Se connecter maintenant', '{{ login_url }}', $tone === 'urgent' ? 'urgent' : 'gold');
        return [
            'subject' => 'Rappel de téléchargement du résultat',
            'html'    => self::wrap('Rappel de téléchargement', $inner, $accent),
        ];
    }

    public static function reminderBureauAfterDownload(): array
    {
        $inner = self::badge('🏢 Rappel bureau', 'warn')
            . self::p('Cher candidat, prenez rendez-vous et présentez-vous au bureau avant le verrouillage automatique de votre compte.')
            . self::highlightBox(
                'Temps restant',
                'Chronomètre : <strong>{{ temps_restant }}</strong>',
                'warn'
            )
            . self::ctaBtn('Prendre rendez-vous', '{{ rdv_url }}', 'gold')
            . self::thanksBox(
                'Nous vous attendons',
                'Un passage au bureau finalise votre module et sécurise votre place.',
                'gold'
            );
        return [
            'subject' => 'Rappel de passage au bureau',
            'html'    => self::wrap('Rappel bureau', $inner),
        ];
    }

    public static function chronoReminder(string $kind): array
    {
        if ($kind === '48h') {
            $inner = self::badge('⏱ Il reste 2 jours', 'gold')
                . self::p('Cher candidat, il ne reste plus que <strong>deux (2) jours</strong> pour vous présenter au bureau '
                    . 'et débuter votre projet d’études à l’étranger. Saisissez votre opportunité !')
                . self::chronoBlock('48 : 00 : 00')
                . self::ctaBtn('Prendre rendez-vous', '{{ rdv_url }}', 'gold');
            return ['subject' => 'Rappel de temps', 'html' => self::wrap('Rappel de temps', $inner)];
        }
        if ($kind === '24h') {
            $inner = self::badge('⚠ 24 heures restantes', 'warn')
                . self::p('Il ne vous reste plus que <strong>24 heures</strong>. Si vous n’êtes pas encore passé dans nos locaux, '
                    . 'faites-le dès maintenant avant l’annulation de votre dossier.')
                . self::chronoBlock('24 : 00 : 00')
                . self::ctaBtn('Prendre rendez-vous', '{{ rdv_url }}', 'gold');
            return ['subject' => 'Rappel de temps – 24H restantes', 'html' => self::wrap('24 heures restantes', $inner, 'urgent')];
        }
        if ($kind === '3h') {
            $inner = self::badge('🚨 Urgence — 3 heures', 'urgent')
                . self::p('Cher candidat, il ne reste plus que <strong>3 heures</strong> avant le verrouillage automatique du profil. '
                    . 'Rendez-vous rapidement au bureau si ce n’est pas encore fait.')
                . self::chronoBlock('03 : 00 : 00', true)
                . self::ctaBtn('Rendez-vous immédiat', '{{ rdv_url }}', 'urgent');
            return ['subject' => 'Rappel d\'urgence - 3 heures restantes', 'html' => self::wrap('Urgence — 3 heures', $inner, 'urgent')];
        }
        $inner = self::badge('🔒 Compte verrouillé', 'urgent')
            . self::p('Cher candidat, nous vous informons que votre compte a été <strong>verrouillé</strong>.')
            . self::noteBox(
                'Si vous vous êtes déjà présenté au bureau, déverrouillez votre compte '
                . '<a href="{{ login_url }}" style="color:#0b3d6e;font-weight:800;">en cliquant ici</a> '
                . 'avec le code PIN à 3 chiffres qui vous a été remis.',
                'info'
            )
            . self::p('Si vous n’êtes pas encore passé au bureau, contactez-nous immédiatement.')
            . self::chronoBlock('00 : 00 : 00', true)
            . self::ctaBtn('Contactez-nous sur WhatsApp', '{{ whatsapp_url }}', 'success');
        return ['subject' => 'Verrouillage du profil', 'html' => self::wrap('Compte verrouillé', $inner, 'urgent')];
    }

    public static function unlockSuccessCandidate(): array
    {
        $inner = self::badge('🔓 Déverrouillage réussi', 'success')
            . self::p('Bravo ! Vous venez de déverrouiller votre compte avec succès. '
                . 'Nous sommes très heureux de vous accompagner dans votre projet d’études à l’étranger.')
            . self::highlightBox(
                'Profil réouvert',
                'Vous pouvez à nouveau suivre l’évolution de votre dossier en temps réel.',
                'success'
            )
            . self::ctaBtn('Accéder à mon profil', '{{ login_url }}', 'gold')
            . self::thanksBox(
                'Heureux de vous retrouver',
                'Paisible Fly reste à vos côtés pour chaque étape de votre parcours.',
                'success'
            );
        return [
            'subject' => 'Déverrouillage réussi !',
            'html'    => self::wrap('Déverrouillage réussi', $inner, 'success'),
        ];
    }

    public static function unlockSuccessAgency(): array
    {
        $inner = self::badge('🔓 Profil déverrouillé', 'success')
            . self::p('Votre candidat <strong>{{ nom_complet }}</strong> vient de débloquer son compte. '
                . 'Vérifiez que le code PIN de déblocage lui avait bien été transmis.')
            . self::infoCard(
                self::infoRow('Nom complet', '{{ nom_complet }}')
                . self::infoRow('Numéro de dossier', '{{ numero_dossier }}')
                . self::infoRow('E-mail', '{{ email_candidat }}')
                . self::infoRow('Téléphone', '{{ telephone_candidat }}')
            );
        return [
            'subject' => '[Notification] Déverrouillage du profil réussi - Dossier N° {{ numero_dossier }}',
            'html'    => self::wrap('Déverrouillage profil', $inner, 'success'),
        ];
    }

    public static function paymentReceivedCandidate(): array
    {
        $inner = self::badge('✓ Paiement bien reçu', 'success')
            . self::p('Bonjour <strong>{{ nom_complet }}</strong>,')
            . self::p('Nous vous confirmons que <strong>votre preuve de paiement a bien été envoyée avec succès</strong> '
                . 'pour le dossier <strong>{{ numero_dossier }}</strong>.')
            . self::highlightBox(
                '⏱ Vérification en cours',
                'Veuillez patienter : nous vérifions et confirmons votre paiement '
                . '<span style="color:#1d4ed8;">dans les 3 prochaines heures</span>.',
                'info'
            )
            . self::infoCard(
                self::infoRow('Plan', '{{ plan_paiement }}')
                . self::infoRow('Méthode', '{{ methode_paiement }}')
                . self::infoRow('Montant', '20 $')
            )
            . self::p('Dès validation, vous pourrez poursuivre et débloquer votre guide complet.')
            . self::ctaBtn('Accéder à mon profil', '{{ login_url }}', 'gold')
            . self::thanksBox(
                'Merci pour votre confiance',
                'Toute l’équipe <strong>Paisible Fly – Agency</strong> vous remercie chaleureusement. '
                . 'Nous restons à vos côtés pour poursuivre vos démarches d’études à l’étranger.',
                'gold'
            );

        return [
            'subject' => 'Paiement reçu — vérification sous 3 heures ({{ numero_dossier }})',
            'html'    => self::wrap('Confirmation de paiement', $inner, 'success'),
        ];
    }

    /**
     * Paiement frais confirmé par l’admin — chrono encore actif (pas de PIN).
     */
    public static function paymentVerifiedActiveCandidate(
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $animCss = '<style type="text/css">'
            . '@keyframes pfPayPulse{0%{transform:scale(1);box-shadow:0 12px 28px rgba(5,150,105,.32)}'
            . '50%{transform:scale(1.035);box-shadow:0 18px 40px rgba(5,150,105,.52)}'
            . '100%{transform:scale(1);box-shadow:0 12px 28px rgba(5,150,105,.32)}}'
            . '@keyframes pfPayShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '@keyframes pfPayFade{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfGlow{0%,100%{filter:brightness(1)}50%{filter:brightness(1.12)}}'
            . '.pf-pay-card{animation:pfPayFade .75s ease both}'
            . '.pf-pay-cta{animation:pfPayPulse 2.1s ease-in-out infinite}'
            . '.pf-pay-bar{background-size:220% 100%;animation:pfPayShine 3.2s linear infinite}'
            . '.pf-pay-badge{animation:pfGlow 2.4s ease-in-out infinite}'
            . '</style>';

        $inner = $animCss
            . '<div class="pf-pay-badge">' . self::badge('✓ Paiement vérifié & confirmé', 'success') . '</div>'
            . '<div class="pf-pay-card">'
            . self::p('Bonjour <strong>{{ nom_complet }}</strong>,')
            . self::p(
                'nous venons vous affirmer que votre paiement pour les frais de dossier '
                . 'a été <strong style="color:#059669;">vérifié et confirmé</strong> dans la gestion administrative '
                . 'pour le dossier <strong>{{ numero_dossier }}</strong>.'
            )
            . self::highlightBox(
                'Document PDF mis à jour',
                'Prière de vous connecter sur votre compte pour télécharger le document PDF '
                . 'mis en place dans votre espace candidat.',
                'success'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0 10px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-pay-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#059669" class="pf-pay-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#34d399,#059669,#10b981,#059669);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(5,150,105,0.42);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:17px 38px;font-size:16px;font-weight:900;letter-spacing:0.4px;'
            . 'color:#ffffff;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Connectez-vous</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;">'
            . '<a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">' . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Merci pour votre confiance',
                'Toute l’équipe <strong>Paisible Fly – Agency</strong> vous remercie chaleureusement '
                . 'pour la confiance accordée à notre agence. Nous restons à vos côtés pour la suite de vos démarches.',
                'gold'
            );

        return [
            'subject' => 'Paiement frais de dossier confirmé — {{ numero_dossier }}',
            'html'    => self::wrap('Paiement confirmé', $inner, 'success'),
        ];
    }

    /**
     * Paiement frais confirmé — chrono épuisé / compte à débloquer avec PIN.
     */
    public static function paymentVerifiedUnlockCandidate(
        string $pin,
        string $paiementLabel,
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safePin = htmlspecialchars($pin, ENT_QUOTES, 'UTF-8');
        $safePay = htmlspecialchars($paiementLabel, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');

        $animCss = '<style type="text/css">'
            . '@keyframes pfPinPulse{0%{transform:scale(1);box-shadow:0 0 0 0 rgba(201,162,39,.45)}'
            . '70%{transform:scale(1.02);box-shadow:0 0 0 14px rgba(201,162,39,0)}'
            . '100%{transform:scale(1);box-shadow:0 0 0 0 rgba(201,162,39,0)}}'
            . '@keyframes pfPinShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '@keyframes pfPinFade{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfPinGlow{0%,100%{filter:drop-shadow(0 0 0 rgba(232,195,90,0))}50%{filter:drop-shadow(0 8px 18px rgba(232,195,90,.55))}}'
            . '.pf-pin-card{animation:pfPinFade .8s ease both}'
            . '.pf-pin-code{animation:pfPinPulse 2.4s ease-in-out infinite}'
            . '.pf-pin-cta{animation:pfPinPulse 2.2s ease-in-out infinite}'
            . '.pf-pin-bar{background-size:220% 100%;animation:pfPinShine 3s linear infinite}'
            . '.pf-pin-ico{animation:pfPinGlow 2.6s ease-in-out infinite;font-size:40px;text-align:center;margin:0 0 10px}'
            . '</style>';

        $inner = $animCss
            . self::badge('🔓 Paiement examiné — déblocage', 'gold')
            . '<div class="pf-pin-card">'
            . '<div class="pf-pin-ico" aria-hidden="true">✨</div>'
            . self::p('Bonjour <strong>{{ nom_complet }}</strong>,')
            . self::p(
                'nous avons bien examiné votre paiement effectué le '
                . '<strong style="color:#0b3d6e;">' . $safePay . '</strong>, '
                . 'pour débloquer votre compte si cela a déjà été fait, veuillez entrer ce PIN :'
            )
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:8px 0 22px 0;">'
            . '<tr><td align="center">'
            . '<div class="pf-pin-code" style="display:inline-block;background:linear-gradient(145deg,#06102a,#0b3d6e);'
            . 'color:#fde68a;font-size:34px;font-weight:900;letter-spacing:0.35em;padding:18px 28px;'
            . 'border-radius:16px;border:1px solid rgba(228,195,90,.55);'
            . 'box-shadow:0 16px 36px rgba(6,16,42,.28);font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . $safePin . '</div>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;font-weight:700;letter-spacing:.06em;text-transform:uppercase;">'
            . 'Code PIN à 3 chiffres</div>'
            . '</td></tr></table>'
            . self::highlightBox(
                'Étape suivante',
                'Connectez-vous pour saisir le PIN, réactiver votre profil et télécharger le document PDF mis à jour.',
                'gold'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0 10px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-pin-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#c9a227" class="pf-pin-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#e4c35a,#c9a227,#fde68a,#c9a227);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(201,162,39,0.45);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:17px 38px;font-size:16px;font-weight:900;letter-spacing:0.4px;'
            . 'color:#06102a;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Connectez-vous</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;">'
            . '<a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">' . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Merci pour votre confiance',
                'Merci pour la confiance placée en <strong>Paisible Fly – Agency</strong>. '
                . 'Nous sommes heureux de vous accompagner dans la poursuite de votre projet d’études.',
                'gold'
            );

        return [
            'subject' => 'Paiement validé — PIN de déblocage ({{ numero_dossier }})',
            'html'    => self::wrap('Déblocage après paiement', $inner, 'success'),
        ];
    }

    /**
     * Compte désactivé manuellement par l’administrateur.
     */
    public static function accountDisabledByAdmin(
        string $pin,
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php',
        string $dossier = ''
    ): array {
        $safePin = htmlspecialchars($pin, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $waText = rawurlencode(
            'Bonjour Paisible Fly – Agency, je souhaite faire une réclamation : '
            . 'mon compte a été désactivé par l’administrateur. '
            . 'Numéro de dossier : ' . $dossier . '. Merci de m’aider.'
        );
        /* Numéro fourni : +1 206 336 3620 */
        $waUrl = 'https://wa.me/12063363620?text=' . $waText;
        $safeWa = htmlspecialchars($waUrl, ENT_QUOTES, 'UTF-8');

        $animCss = '<style type="text/css">'
            . '@keyframes pfOffPulse{0%{transform:scale(1)}50%{transform:scale(1.04)}100%{transform:scale(1)}}'
            . '@keyframes pfOffFade{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfOffShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-off-card{animation:pfOffFade .75s ease both}'
            . '.pf-off-cta{animation:pfOffPulse 2.1s ease-in-out infinite}'
            . '.pf-off-bar{background-size:220% 100%;animation:pfOffShine 3.2s linear infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('⚠ Compte désactivé par l’administration', 'urgent')
            . '<div class="pf-off-card">'
            . self::p('Bonjour <strong>{{ nom_complet }}</strong>,')
            . self::p(
                'nous vous informons que votre compte '
                . '<strong>{{ numero_dossier }}</strong> a été '
                . '<strong style="color:#b91c1c;">désactivé par l’administrateur</strong>.'
            )
            . self::highlightBox(
                'Que faire ?',
                'Si vous n’êtes pas au courant de cette décision, contactez-nous immédiatement '
                . 'via WhatsApp pour une réclamation. Pour réactiver votre profil, connectez-vous '
                . 'et saisissez votre code PIN : <strong style="letter-spacing:.18em;">' . $safePin . '</strong>',
                'urgent'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0 8px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-off-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#16a34a" class="pf-off-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#25d366,#16a34a,#4ade80,#16a34a);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(22,163,74,0.35);">'
            . '<a href="' . $safeWa . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 34px;font-size:15px;font-weight:900;letter-spacing:0.3px;'
            . 'color:#ffffff;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '💬 WhatsApp — Réclamation</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:8px;font-size:12px;color:#64748b;">+1 206 336 3620</div>'
            . '</td></tr></table>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:10px 0 12px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" '
            . 'style="border-radius:14px;background:linear-gradient(135deg,#1d4ed8,#0b3d6e);'
            . 'box-shadow:0 12px 28px rgba(11,61,110,0.32);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:15px 32px;font-size:15px;font-weight:800;'
            . 'color:#ffffff;text-decoration:none;border-radius:14px;">'
            . '➜ Connectez-vous (PIN)</a>'
            . '</td></tr></table>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Paisible Fly – Agency',
                'Nous restons à votre écoute. Merci pour votre confiance.',
                'gold'
            );

        return [
            'subject' => 'Compte désactivé par l’administrateur — {{ numero_dossier }}',
            'html'    => self::wrap('Compte désactivé', $inner, 'urgent'),
        ];
    }

    public static function photoUpdatedCandidate(): array
    {
        $inner = self::badge('📷 Photo mise à jour', 'info')
            . self::p('Bonjour <strong>{{ nom_complet }}</strong>,')
            . self::p('Nous vous confirmons que <strong>votre photo de profil a bien été mise à jour</strong> '
                . 'pour le dossier <strong>{{ numero_dossier }}</strong>.')
            . self::highlightBox(
                'Profil actualisé',
                'Votre nouvelle photo est désormais visible sur votre espace candidat.',
                'info'
            )
            . self::noteBox(
                'Si vous n’êtes pas à l’origine de cette modification, contactez-nous via WhatsApp '
                . '<a href="https://wa.me/12063363920" style="color:#0b3d6e;font-weight:800;">+1 206 336 3920</a>.',
                'urgent'
            )
            . self::ctaBtn('Voir mon profil', '{{ login_url }}', 'navy')
            . self::thanksBox(
                'Merci',
                'Merci d’avoir actualisé votre photo. Cela facilite l’identification de votre dossier par notre équipe.',
                'success'
            );

        return [
            'subject' => 'Photo de profil mise à jour — {{ numero_dossier }}',
            'html'    => self::wrap('Photo de profil', $inner),
        ];
    }

    /**
     * Relance « approuvé mais jamais connecté » — HTML premium (CSS animé, compatible clients mail).
     */
    public static function approvedNotConnected(
        string $dossier,
        string $tempsDepuisApprobation,
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeTemps = htmlspecialchars($tempsDepuisApprobation, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');

        $animCss = '<style type="text/css">'
            . '@keyframes pfPulse{0%{transform:scale(1);box-shadow:0 10px 24px rgba(201,162,39,.35)}'
            . '50%{transform:scale(1.03);box-shadow:0 16px 36px rgba(201,162,39,.55)}'
            . '100%{transform:scale(1);box-shadow:0 10px 24px rgba(201,162,39,.35)}}'
            . '@keyframes pfShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '@keyframes pfFadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}'
            . '.pf-cta-anim{animation:pfPulse 2.2s ease-in-out infinite}'
            . '.pf-card-anim{animation:pfFadeUp .7s ease-out both}'
            . '.pf-bar-anim{background-size:200% 100%;animation:pfShine 3.5s linear infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('✅ Dossier approuvé — action requise', 'success')
            . '<div class="pf-card-anim">'
            . self::p('Bonjour candidat, <strong>' . $safeDossier . '</strong>,')
            . self::p(
                'votre dossier a été approuvé il y a <strong style="color:#059669;">' . $safeTemps . '</strong>, '
                . 'veuillez vous connecter sur votre compte en utilisant votre <strong>numéro dossier</strong> '
                . 'et votre <strong>adresse mail</strong> utilisés lors d’inscription. '
                . 'Cliquez au bouton ci-dessous pour vous connecter.'
            )
            . self::highlightBox(
                'Vos identifiants',
                'N° dossier : <strong>' . $safeDossier . '</strong><br>'
                . 'E-mail : celui saisi à l’inscription',
                'gold'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 10px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-cta-anim" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#c9a227" class="pf-bar-anim" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#e4c35a,#c9a227,#fde68a,#c9a227);'
            . 'background-size:200% 100%;box-shadow:0 12px 28px rgba(201,162,39,0.4);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:17px 38px;font-size:16px;font-weight:900;letter-spacing:0.4px;'
            . 'color:#06102a;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Connectez-vous</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;line-height:1.5;">'
            . 'Ou ouvrez : <a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Paisible Fly vous attend',
                'Connectez-vous dès maintenant pour consulter votre dossier approuvé et poursuivre vos démarches.',
                'success'
            );

        return [
            'subject' => 'Votre dossier ' . $dossier . ' est approuvé — connectez-vous',
            'html'    => self::wrap('Dossier approuvé — connectez-vous', $inner, 'success'),
        ];
    }

    /**
     * Relance comptes bloqués (chrono 72h30 écoulé).
     */
    public static function blockedAccountReminder(
        string $dossier,
        string $tempsDepuisBlocage,
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeTemps = htmlspecialchars($tempsDepuisBlocage, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');

        $animCss = '<style type="text/css">'
            . '@keyframes pfLockPulse{0%{transform:scale(1)}50%{transform:scale(1.04)}100%{transform:scale(1)}}'
            . '@keyframes pfLockShake{0%,100%{transform:rotate(0)}25%{transform:rotate(-2deg)}75%{transform:rotate(2deg)}}'
            . '@keyframes pfFadeIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfBar{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-lock-card{animation:pfFadeIn .75s ease both}'
            . '.pf-lock-ico{animation:pfLockShake 1.8s ease-in-out infinite}'
            . '.pf-lock-cta{animation:pfLockPulse 2s ease-in-out infinite}'
            . '.pf-lock-bar{background-size:220% 100%;animation:pfBar 3.2s linear infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('🔒 Compte bloqué — action urgente', 'urgent')
            . '<div class="pf-lock-card">'
            . '<div class="pf-lock-ico" style="text-align:center;font-size:42px;margin:0 0 12px 0;">🔐</div>'
            . self::p('Très chers candidat,')
            . self::p(
                'nous avons constaté que votre compte <strong>' . $safeDossier . '</strong> '
                . 'a été bloqué depuis <strong style="color:#b91c1c;">' . $safeTemps . '</strong>, '
                . 'nous vous prions de vous connecter et débloquer votre compte ou soit de passer directement '
                . 'au bureau pour régler cela au plus vite possible avant que votre profil et votre lettre '
                . 'd’approbation soit annulé.'
            )
            . self::highlightBox(
                'Dossier concerné',
                'N° <strong>' . $safeDossier . '</strong><br>Bloqué depuis : <strong>' . $safeTemps . '</strong>',
                'urgent'
            )
            . self::noteBox(
                'Le chronomètre de <strong>72 heures 30 minutes</strong> est écoulé. '
                . 'Sans action rapide, votre demande de bourse approuvée risque l’annulation.',
                'urgent'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0 10px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-lock-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#b91c1c" class="pf-lock-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#ef4444,#b91c1c,#f97316,#b91c1c);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(185,28,28,0.42);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:17px 38px;font-size:16px;font-weight:900;letter-spacing:0.4px;'
            . 'color:#ffffff;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Connectez-vous</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;line-height:1.5;">'
            . 'Ou ouvrez : <a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Agissez maintenant',
                'Connectez-vous pour débloquer votre compte, ou présentez-vous au bureau Paisible Fly – Agency.',
                'urgent'
            );

        return [
            'subject' => 'URGENT — Compte ' . $dossier . ' bloqué — débloquez-vous',
            'html'    => self::wrap('Compte bloqué — action requise', $inner, 'urgent'),
        ];
    }

    /**
     * Campagne 7 jours (2×/jour) après chrono 72h30 — déblocage 20 $.
     *
     * @return array{subject:string,html:string}
     */
    public static function blockedUnlockCampaign(
        string $dossier,
        string $nomComplet,
        string $tempsRestantSuppression,
        string $tempsRestantClock,
        int $jourCampagne,
        int $messageNumero,
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nomComplet !== '' ? $nomComplet : 'Candidat', ENT_QUOTES, 'UTF-8');
        $safeRest = htmlspecialchars($tempsRestantSuppression, ENT_QUOTES, 'UTF-8');
        $safeClock = htmlspecialchars($tempsRestantClock, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $jour = max(1, min(7, $jourCampagne));
        $msgN = max(1, min(14, $messageNumero));

        $animCss = '<style type="text/css">'
            . '@keyframes pfUnlockIn{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:none}}'
            . '@keyframes pfUnlockPulse{0%,100%{transform:scale(1);box-shadow:0 12px 28px rgba(185,28,28,.28)}50%{transform:scale(1.03);box-shadow:0 16px 36px rgba(234,88,12,.42)}}'
            . '@keyframes pfUnlockBar{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '@keyframes pfUnlockTick{0%,100%{opacity:1}50%{opacity:.55}}'
            . '.pf-un-card{animation:pfUnlockIn .7s cubic-bezier(.2,.8,.2,1) both}'
            . '.pf-un-cta{animation:pfUnlockPulse 2.1s ease-in-out infinite}'
            . '.pf-un-bar{background-size:220% 100%;animation:pfUnlockBar 2.8s linear infinite}'
            . '.pf-un-clock{animation:pfUnlockTick 1.4s ease-in-out infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('⚠️ Compte bloqué — jour ' . $jour . '/7 · message ' . $msgN . '/14', 'urgent')
            . '<div class="pf-un-card">'
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'votre compte <strong>' . $safeDossier . '</strong> est toujours <strong style="color:#b91c1c;">bloqué</strong> '
                . 'après l’échéance du chronomètre <strong>72&nbsp;:&nbsp;30&nbsp;:&nbsp;00</strong>.'
            )
            . self::highlightBox(
                'Temps restant avant suppression définitive',
                '<div class="pf-un-clock" style="font-size:26px;font-weight:900;letter-spacing:.06em;color:#b91c1c;margin:4px 0 8px;">'
                . $safeClock . '</div>'
                . 'Soit environ <strong>' . $safeRest . '</strong>. '
                . 'Passé ce délai, votre compte sera <strong>supprimé</strong> et votre demande de bourse <strong>rejetée</strong>.',
                'urgent'
            )
            . self::noteBox(
                '<strong>Comment débloquer ?</strong><br>'
                . '1. Connectez-vous à votre profil étudiant.<br>'
                . '2. Réglez les <strong>frais de dossier de 20&nbsp;$</strong>.<br>'
                . '3. Validez le déblocage pour conserver votre place sur la liste des boursiers.',
                'gold'
            )
            . self::highlightBox(
                'Frais de dossier',
                '<span style="font-size:28px;font-weight:900;color:#0b3d6e;">20&nbsp;$</span><br>'
                . 'Paiement en ligne ou au bureau Paisible Fly – Agency.',
                'info'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 8px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-un-cta" style="border-collapse:separate;margin:0 6px 10px 6px;">'
            . '<tr><td align="center" bgcolor="#b91c1c" class="pf-un-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#ef4444,#b91c1c,#f97316,#b91c1c);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(185,28,28,0.4);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 34px;font-size:15px;font-weight:900;letter-spacing:0.3px;'
            . 'color:#ffffff;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Se connecter pour débloquer (20&nbsp;$)</a>'
            . '</td></tr></table>'
            . '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:separate;margin:0 6px;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" '
            . 'style="border-radius:14px;background:linear-gradient(135deg,#0b3d6e,#1d4ed8);'
            . 'box-shadow:0 10px 24px rgba(11,61,110,0.28);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:800;'
            . 'color:#ffffff;text-decoration:none;border-radius:14px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . 'Ouvrir mon profil étudiant</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:12px;font-size:12px;color:#64748b;line-height:1.55;">'
            . 'Lien direct : <a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Agissez sans attendre',
                'Deux rappels vous sont envoyés chaque jour pendant 7 jours. '
                . 'Débloquez votre compte dès maintenant pour éviter la suppression et le rejet de votre bourse.',
                'urgent'
            );

        return [
            'subject' => 'URGENT — Débloquez votre compte ' . $dossier . ' (il reste ' . $tempsRestantSuppression . ')',
            'html' => self::wrap('Débloquez votre compte — frais 20 $', $inner, 'urgent'),
        ];
    }

    /**
     * Notification de suppression de compte / déclassement bourse.
     *
     * @param array<int,string> $reasons
     */
    public static function accountDeleted(
        string $dossier,
        string $nomComplet,
        array $reasons,
        string $inscribeUrl = 'https://paisiblefly.com/formulaire-bourse.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nomComplet !== '' ? $nomComplet : 'Candidat', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($inscribeUrl, ENT_QUOTES, 'UTF-8');

        $reasonsHtml = '';
        foreach ($reasons as $i => $r) {
            $reasonsHtml .= '<tr><td style="padding:8px 0 8px 0;font-size:14px;line-height:1.55;color:#1a2744;">'
                . '<span style="display:inline-block;width:22px;height:22px;border-radius:999px;background:#fee2e2;'
                . 'color:#b91c1c;text-align:center;line-height:22px;font-size:11px;font-weight:800;margin-right:8px;">'
                . ((int) $i + 1) . '</span>'
                . htmlspecialchars((string) $r, ENT_QUOTES, 'UTF-8')
                . '</td></tr>';
        }
        if ($reasonsHtml === '') {
            $reasonsHtml = '<tr><td style="padding:8px 0;font-size:14px;color:#1a2744;">'
                . 'Revue administrative de votre dossier.</td></tr>';
        }

        $animCss = '<style type="text/css">'
            . '@keyframes pfDelFade{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfDelPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.03)}}'
            . '@keyframes pfDelShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-del-card{animation:pfDelFade .7s ease both}'
            . '.pf-del-cta{animation:pfDelPulse 2.1s ease-in-out infinite}'
            . '.pf-del-bar{background-size:220% 100%;animation:pfDelShine 3.2s linear infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('Compte retiré — information importante', 'urgent')
            . '<div class="pf-del-card">'
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'nous vous informons avec regret que votre compte associé au dossier '
                . '<strong>' . $safeDossier . '</strong> a été <strong>supprimé par la gestion</strong> '
                . 'de Paisible Fly – Agency. Votre approbation a été <strong>déclassée</strong> '
                . 'de la liste des boursiers.'
            )
            . self::highlightBox(
                'Motifs retenus après analyse de votre profil',
                '<table role="presentation" width="100%" cellspacing="0" cellpadding="0">'
                . $reasonsHtml . '</table>',
                'urgent'
            )
            . self::noteBox(
                'Nous comprenons que cette décision puisse être décevante. '
                . 'Elle résulte d’une revue objective de votre dossier (connexion, paiement, délais, score…).',
                'gold'
            )
            . self::p(
                'Si vous souhaitez <strong>postuler à nouveau</strong>, vous pouvez créer une nouvelle candidature '
                . 'via le bouton ci-dessous.'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0 10px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-del-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" class="pf-del-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#0b3d6e,#16305f,#c9a227,#0b3d6e);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(11,61,110,0.35);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:17px 38px;font-size:16px;font-weight:900;letter-spacing:0.4px;'
            . 'color:#ffffff;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Inscrivez-vous</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;line-height:1.5;">'
            . 'Ou ouvrez : <a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Nos regrets sincères',
                'L’équipe Paisible Fly reste disponible pour toute question relative à une nouvelle candidature.',
                'info'
            );

        return [
            'subject' => 'Compte ' . $dossier . ' supprimé — déclassement liste boursiers',
            'html'    => self::wrap('Compte supprimé par la gestion', $inner, 'urgent'),
        ];
    }

    /**
     * Suppression demandée par le candidat depuis son profil.
     */
    public static function accountSelfDeleted(string $dossier, string $nom): array
    {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Candidat', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars('https://paisiblefly.com/formulaire-bourse.php', ENT_QUOTES, 'UTF-8');

        $inner = self::badge('Compte supprimé à votre demande', 'urgent')
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'nous confirmons la <strong>suppression définitive</strong> de votre compte '
                . '<strong>' . $safeDossier . '</strong> demandée depuis votre espace étudiant.'
            )
            . self::highlightBox(
                'Conséquences',
                'Votre profil et votre approbation ont été <strong>déclassés</strong> de la liste des boursiers. '
                . 'Le numéro de dossier <strong>' . $safeDossier . '</strong> n’existe plus et ne pourra plus être utilisé.',
                'urgent'
            )
            . self::p('Si vous souhaitez candidater à nouveau, utilisez le bouton ci-dessous pour une nouvelle inscription.')
            . self::ctaBtn('Nouvelle candidature', $safeUrl, 'navy')
            . self::thanksBox(
                'Merci',
                'Merci d’avoir fait confiance à <strong>Paisible Fly – Agency</strong>.',
                'gold'
            );

        return [
            'subject' => 'Confirmation — compte ' . $dossier . ' supprimé',
            'html'    => self::wrap('Suppression de compte confirmée', $inner, 'urgent'),
        ];
    }

    /**
     * Code OTP de connexion (admin, utilisateur ou étudiant) ou suppression de compte (espace_delete).
     */
    public static function otpLogin(string $scope, string $code): array
    {
        $safeCode = htmlspecialchars(preg_replace('/\D/', '', $code), ENT_QUOTES, 'UTF-8');
        $scopeLc = strtolower($scope);
        $isAdmin = ($scopeLc === 'admin');
        $isEspace = ($scopeLc === 'user' || $scopeLc === 'espace');
        $isDelete = ($scopeLc === 'espace_delete');
        $who = $isAdmin ? 'espace administrateur' : ($isEspace ? 'espace utilisateur' : 'espace étudiant');
        $title = $isDelete
            ? 'Code de suppression de compte'
            : ($isAdmin
                ? 'Code de connexion Admin'
                : ($isEspace ? 'OTP Utilisateur' : 'Code de connexion Étudiant'));
        $pad = $isEspace ? 6 : 4;

        $digits = '';
        foreach (str_split(str_pad($safeCode, $pad, '0', STR_PAD_LEFT)) as $d) {
            $digits .= '<td align="center" width="56" style="padding:4px;">'
                . '<div style="width:52px;height:62px;line-height:62px;border-radius:14px;'
                . 'background:linear-gradient(160deg,#0b3d6e,#16305f);color:#fff;font-size:28px;'
                . 'font-weight:900;font-family:Segoe UI,Arial,Helvetica,sans-serif;'
                . 'box-shadow:0 10px 22px rgba(11,61,110,.35);border:1px solid #c9a227;">'
                . $d . '</div></td>';
        }

        $animCss = '<style type="text/css">'
            . '@keyframes pfOtpPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.03)}}'
            . '@keyframes pfOtpFade{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfOtpShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-otp-card{animation:pfOtpFade .7s ease both}'
            . '.pf-otp-code{animation:pfOtpPulse 2s ease-in-out infinite}'
            . '.pf-otp-bar{background-size:200% 100%;animation:pfOtpShine 3s linear infinite}'
            . '</style>';

        if ($isDelete) {
            $inner = $animCss
                . self::badge('Suppression de compte', 'urgent')
                . '<div class="pf-otp-card">'
                . self::p('Bonjour,')
                . self::p(
                    'Voici votre <strong>code de suppression de compte</strong> à 4 chiffres. '
                    . 'Il expire dans <strong style="color:#b45309;">5 minutes</strong>. '
                    . 'Saisissez-le pour confirmer la suppression définitive de votre espace utilisateur.'
                )
                . '<table role="presentation" cellspacing="0" cellpadding="0" align="center" class="pf-otp-code" '
                . 'style="margin:22px auto 10px auto;"><tr>' . $digits . '</tr></table>'
                . '<div class="pf-otp-bar" style="height:4px;border-radius:999px;margin:8px auto 18px auto;max-width:240px;'
                . 'background:linear-gradient(90deg,#38bdf8,#c9a227,#38bdf8);"></div>'
                . self::highlightBox(
                    'Sécurité',
                    'Ne partagez jamais ce code. Si vous n’avez pas demandé la suppression, ignorez cet e-mail.',
                    'urgent'
                )
                . '</div>'
                . self::thanksBox(
                    'Paisible Fly – Agency',
                    'Confirmation de suppression par code à usage unique.',
                    'info'
                );
        } else {
            $inner = $animCss
                . self::badge('🔐 Code OTP — ' . ($isAdmin ? 'Admin' : ($isEspace ? 'Utilisateur' : 'Étudiant')), $isAdmin ? 'navy' : ($isEspace ? 'success' : 'info'))
                . '<div class="pf-otp-card">'
                . self::p('Bonjour,')
                . self::p(
                    'Voici votre code de vérification pour accéder à votre <strong>' . $who . '</strong>. '
                    . 'Il expire dans <strong style="color:#b45309;">5 minutes</strong>.'
                )
                . '<table role="presentation" cellspacing="0" cellpadding="0" align="center" class="pf-otp-code" '
                . 'style="margin:22px auto 10px auto;"><tr>' . $digits . '</tr></table>'
                . '<div class="pf-otp-bar" style="height:4px;border-radius:999px;margin:8px auto 18px auto;max-width:240px;'
                . 'background:linear-gradient(90deg,#38bdf8,#c9a227,#38bdf8);"></div>'
                . self::highlightBox(
                    'Sécurité',
                    'Ne partagez jamais ce code. Paisible Fly ne vous demandera jamais votre OTP par téléphone.',
                    'urgent'
                )
                . self::noteBox(
                    'Si vous n’êtes pas à l’origine de cette connexion, ignorez cet e-mail et changez votre mot de passe si besoin.',
                    'gold'
                )
                . '</div>'
                . self::thanksBox(
                    'Paisible Fly – Agency',
                    'Connexion sécurisée par code à usage unique.',
                    'info'
                );
        }

        return [
            'subject' => $title . ' — valable 5 minutes',
            'html'    => self::wrap($title, $inner, 'navy'),
        ];
    }

    public static function espaceAccountCreated(string $nom, string $email): array
    {
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
        $loginUrl = htmlspecialchars('https://paisiblefly.com/utilisateurs', ENT_QUOTES, 'UTF-8');
        $inner = self::badge('Compte créé avec succès', 'success')
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'merci d’avoir rejoint <strong>Paisible Fly – Agency</strong>. '
                . 'Votre espace utilisateur a bien été créé. Nous sommes heureux de vous accompagner.'
            )
            . self::highlightBox(
                'À quoi sert ce compte ?',
                'Il vous permet de <strong>suivre vos dossiers</strong> (bourse, NIF, passeport, rendez-vous), '
                . 'de retrouver vos demandes en cours, de recevoir les messages de l’agence et de avancer '
                . 'dans vos démarches <strong>sans tout recommencer</strong> à chaque visite.',
                'info'
            )
            . self::p(
                'Pour entrer dans votre espace, connectez-vous avec votre e-mail et votre mot de passe. '
                . 'Un <strong>code de confirmation à 6 chiffres</strong> vous sera alors envoyé par e-mail : '
                . 'c’est lui qui protège l’accès à vos informations.'
            )
            . self::ctaBtn('Se connecter à mon espace', $loginUrl, 'navy')
            . self::thanksBox(
                'Merci pour votre confiance',
                'L’équipe Paisible Fly reste à vos côtés — Confiance · Accompagnement · Excellence.',
                'gold'
            );

        return [
            'subject' => 'Bienvenue ' . $nom . ' — votre compte Paisible Fly est créé',
            'html'    => self::wrap('Votre compte est prêt', $inner, 'success'),
        ];
    }

    /** Confirmation de suppression du compte espace utilisateur. */
    public static function espaceAccountDeleted(string $nom, string $email): array
    {
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
        $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $homeUrl = htmlspecialchars('https://paisiblefly.com/', ENT_QUOTES, 'UTF-8');

        $inner = self::badge('Compte supprimé définitivement', 'urgent')
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'nous confirmons la <strong>suppression définitive</strong> de votre compte espace utilisateur '
                . 'associé à l’adresse <strong>' . $safeEmail . '</strong>.'
            )
            . self::highlightBox(
                'Conséquences',
                'Vos données de profil, liens de dossiers et préférences liées à ce compte ont été '
                . '<strong>effacés</strong>. Cette action est irréversible. '
                . 'Les dossiers administratifs éventuellement traités hors compte restent soumis aux règles légales de conservation.',
                'urgent'
            )
            . self::p(
                'Si vous n’êtes pas à l’origine de cette demande, contactez immédiatement l’agence Paisible Fly.'
            )
            . self::ctaBtn('Retour au site', $homeUrl, 'navy')
            . self::thanksBox(
                'Merci',
                'Merci d’avoir fait confiance à <strong>Paisible Fly – Agency</strong>.',
                'gold'
            );

        return [
            'subject' => 'Confirmation — votre compte espace Paisible Fly a été supprimé',
            'html'    => self::wrap('Suppression de compte confirmée', $inner, 'urgent'),
        ];
    }

    public static function espacePasswordReset(string $nom, string $resetUrl): array
    {
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
        $inner = self::badge('Réinitialisation du mot de passe', 'navy')
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'Nous avons reçu une demande pour définir un <strong>nouveau mot de passe</strong> '
                . 'sur votre espace utilisateur Paisible Fly.'
            )
            . self::ctaBtn('Choisir un nouveau mot de passe', $safeUrl, 'navy')
            . self::highlightBox(
                'Sécurité',
                'Ce lien est <strong>unique</strong> et expire dans <strong>60 minutes</strong>. '
                . 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail : votre mot de passe actuel reste inchangé.',
                'urgent'
            )
            . self::noteBox(
                'Paisible Fly ne vous demandera jamais votre mot de passe par e-mail ou par téléphone.',
                'gold'
            )
            . self::thanksBox(
                'Paisible Fly – Agency',
                'Accès sécurisé à votre espace.',
                'info'
            );

        return [
            'subject' => 'Réinitialisez votre mot de passe — Paisible Fly',
            'html'    => self::wrap('Nouveau mot de passe', $inner, 'navy'),
        ];
    }

    /**
     * Demande de mise à jour photo profil (hors norme passeport).
     * L’exemple est intégré en &lt;img src&gt; (pas en pièce jointe).
     */
    public static function photoPassportUpdate(
        string $dossier,
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php',
        string $exampleUrl = 'https://paisiblefly.com/profil-passeport.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $safeEx = htmlspecialchars($exampleUrl, ENT_QUOTES, 'UTF-8');

        $animCss = '<style type="text/css">'
            . '@keyframes pfPhotoGlow{0%{box-shadow:0 10px 28px rgba(14,165,233,.28)}'
            . '50%{box-shadow:0 16px 40px rgba(56,189,248,.55)}100%{box-shadow:0 10px 28px rgba(14,165,233,.28)}}'
            . '@keyframes pfPhotoPulse{0%{transform:scale(1)}50%{transform:scale(1.03)}100%{transform:scale(1)}}'
            . '@keyframes pfPhotoFade{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}'
            . '@keyframes pfPhotoShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '@keyframes pfPhotoFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-6px)}}'
            . '.pf-ph-card{animation:pfPhotoFade .75s ease both}'
            . '.pf-ph-frame{animation:pfPhotoGlow 2.4s ease-in-out infinite,pfPhotoFloat 3.2s ease-in-out infinite}'
            . '.pf-ph-cta{animation:pfPhotoPulse 2.1s ease-in-out infinite}'
            . '.pf-ph-bar{background-size:220% 100%;animation:pfPhotoShine 3.4s linear infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('📷 Photo de profil à mettre à jour', 'info')
            . '<div class="pf-ph-card">'
            . self::p('Bonjour candidat <strong>' . $safeDossier . '</strong>,')
            . self::p(
                'nous avons remarqué que la photo actuellement associée à votre profil '
                . '<strong>ne respecte pas le format passeport</strong> (portrait type pièce d’identité). '
                . 'Merci de la remplacer par une photo claire, sur <strong>fond uni et propre</strong>.'
            )
            . self::highlightBox(
                'Ce que nous attendons',
                '• Format <strong>passeport / photo d’identité</strong> (portrait)<br>'
                . '• Fond uni, lumineux et propre<br>'
                . '• Visage bien visible, expression naturelle<br>'
                . '• <strong>Aucune exigence de taille de fichier</strong> — mettez à jour librement',
                'info'
            )
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0 8px 0;">'
            . '<tr><td align="center" class="pf-ph-card">'
            . '<div style="font-size:12px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;'
            . 'color:#0284c7;margin-bottom:10px;">Exemple à suivre</div>'
            . '<div class="pf-ph-frame" style="display:inline-block;padding:10px;border-radius:18px;'
            . 'background:linear-gradient(145deg,#e0f2fe,#ffffff 45%,#fef9c3);'
            . 'border:2px solid #7dd3fc;">'
            . '<img src="' . $safeEx . '" width="175" height="225" alt="Exemple photo format passeport" '
            . 'style="display:block;width:175px;height:225px;object-fit:cover;border-radius:12px;'
            . 'border:1px solid #bae6fd;background:#f0f9ff;" />'
            . '</div>'
            . '<div style="margin-top:10px;font-size:12px;color:#0369a1;font-weight:700;">'
            . 'Fond plan · Portrait type passeport</div>'
            . '</td></tr></table>'
            . self::noteBox(
                'Connectez-vous à votre profil, puis mettez à jour votre photo. '
                . 'La mise à jour n’est <strong>pas bloquée</strong> par la taille du fichier.',
                'gold'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0 10px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-ph-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#0ea5e9" class="pf-ph-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#38bdf8,#0ea5e9,#7dd3fc,#0284c7);'
            . 'background-size:220% 100%;box-shadow:0 14px 34px rgba(14,165,233,0.45);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:17px 38px;font-size:16px;font-weight:900;letter-spacing:0.4px;'
            . 'color:#ffffff;text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Connectez-vous</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;line-height:1.5;">'
            . 'Ou ouvrez : <a href="' . $safeUrl . '" style="color:#0284c7;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Merci de votre coopération',
                'Une photo conforme accélère le traitement de votre dossier par Paisible Fly – Agency.',
                'info'
            );

        return [
            'subject' => 'Mettez à jour votre photo de profil — ' . $dossier,
            'html'    => self::wrap('Photo de profil — format passeport', $inner, 'navy'),
        ];
    }

    /**
     * Invitation administrateur — lien pour créer le mot de passe.
     */
    public static function adminInvite(
        string $name,
        string $role,
        string $accessLabel,
        string $inviteUrl
    ): array {
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $safeRole = htmlspecialchars($role, ENT_QUOTES, 'UTF-8');
        $safeAccess = htmlspecialchars($accessLabel, ENT_QUOTES, 'UTF-8');
        /* ctaBtn encode déjà l’URL — ne pas double-encoder (& → &amp;amp;) */

        $inner = self::badge('🛡️ Invitation administrateur', 'navy')
            . self::p('Bonjour <strong>' . $safeName . '</strong>,')
            . self::p(
                'Vous avez été ajouté(e) comme administrateur de l’espace '
                . '<strong>Paisible Fly – Agency</strong>.'
            )
            . self::highlightBox(
                'Votre accès',
                'Fonction : <strong>' . $safeRole . '</strong><br>'
                . 'Niveau d’accès : <strong>' . $safeAccess . '</strong>',
                'info'
            )
            . self::p(
                'Pour activer votre compte, créez votre propre mot de passe via le bouton ci-dessous '
                . '(lien valable <strong>24 heures</strong>).'
            )
            . self::ctaBtn('Définir mon mot de passe', $inviteUrl, 'navy')
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">'
            . '<div style="margin-top:4px;font-size:12px;color:#64748b;line-height:1.5;">'
            . 'Ou copiez ce lien :<br>'
            . '<a href="' . htmlspecialchars($inviteUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#0b3d6e;word-break:break-all;text-decoration:underline;">'
            . htmlspecialchars($inviteUrl, ENT_QUOTES, 'UTF-8') . '</a></div></td></tr></table>'
            . self::noteBox(
                'Après avoir cliqué sur <strong>Confirmer</strong>, la page de connexion s’ouvre. '
                . 'Entrez votre e-mail + mot de passe, puis validez le code OTP reçu par e-mail.',
                'gold'
            )
            . self::thanksBox(
                'Bienvenue dans l’équipe',
                'Si vous n’attendiez pas cette invitation, ignorez cet e-mail.',
                'success'
            );

        return [
            'subject' => 'Invitation admin Paisible Fly — créez votre mot de passe',
            'html'    => self::wrap('Invitation administrateur', $inner, 'navy'),
        ];
    }

    /**
     * Notification « NIF en cours » — délai 24–48 h + rappel paiement optionnel.
     * @return array{subject:string,html:string}
     */
    public static function nifEnCoursNotice(string $nom, string $code, bool $needsPayment): array
    {
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $inner = self::badge('⏳ Traitement en cours', 'info')
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'Votre demande de <strong>NIF</strong> (dossier <strong>' . $safeCode . '</strong>) '
                . 'est actuellement <strong>en cours de traitement</strong> par notre équipe.'
            )
            . self::highlightBox(
                'Délai estimé',
                'Merci de patienter <strong>24 à 48 heures</strong> pour recevoir votre numéro NIF.',
                'gold'
            )
            . self::noteBox(
                'Nous finalisons la vérification de votre dossier. Vous recevrez une notification '
                . 'dès que votre NIF sera disponible.',
                'info'
            );

        if ($needsPayment) {
            $inner .= self::highlightBox(
                'Rappel paiement',
                'Nous n’avons pas encore enregistré votre règlement. '
                . 'Merci de <strong>régler le paiement</strong> dès que possible afin d’éviter tout retard '
                . 'sur la délivrance de votre NIF.',
                'warn'
            )
            . self::noteBox(
                'Si vous avez déjà payé, ignorez ce rappel — notre équipe vérifiera votre preuve rapidement.',
                'urgent'
            );
        }

        $inner .= self::thanksBox(
            'Merci pour votre confiance',
            'Nous vous remercions sincèrement pour votre confiance et votre patience '
            . 'envers <strong>Paisible Fly – Agency</strong>, votre agence de voyage.',
            'success'
        )
            . self::p(
                '<span style="color:#64748b;font-size:13px;">Réf. dossier : <strong style="color:#0b3d6e;">'
                . $safeCode . '</strong></span>'
            );

        return [
            'subject' => 'Paisible Fly — Votre demande NIF est en cours (' . $code . ')',
            'html' => self::wrap('Votre demande NIF est en cours', $inner, 'navy'),
        ];
    }

    /**
     * Rappels 2×/semaine pendant le chrono démarches 720:30:00 (post-paiement).
     *
     * @param array{downloaded?:bool,approved?:bool,pourcentage?:int|string} $etat
     * @return array{subject:string,html:string}
     */
    public static function postPayDemarcheReminder(
        string $dossier,
        string $nomComplet,
        string $tempsRestantLabel,
        string $tempsRestantClock,
        int $messageNumero,
        array $etat = [],
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nomComplet !== '' ? $nomComplet : 'Candidat', ENT_QUOTES, 'UTF-8');
        $safeRest = htmlspecialchars($tempsRestantLabel, ENT_QUOTES, 'UTF-8');
        $safeClock = htmlspecialchars($tempsRestantClock, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $msgN = max(1, min(20, $messageNumero));
        $downloaded = !empty($etat['downloaded']);
        $approved = !empty($etat['approved']);
        $pct = (int) preg_replace('/\D/', '', (string) ($etat['pourcentage'] ?? '0'));

        $variants = [
            1 => [
                'badge' => 'Rappel démarches — passage au bureau',
                'lead' => 'il est temps d’avancer concrètement : présentez-vous au bureau Paisible Fly avec vos documents pour activer le processus de vos démarches.',
            ],
            2 => [
                'badge' => 'Votre chronomètre avance — action requise',
                'lead' => 'chaque jour compte. Passez au bureau avec votre dossier complet afin que notre équipe finalise l’activation de vos démarches d’études.',
            ],
            3 => [
                'badge' => 'Documents & présence au bureau',
                'lead' => 'merci de vous présenter muni(e) de vos pièces d’identité et documents scolaires. Sans passage au bureau, vos démarches restent en attente.',
            ],
            4 => [
                'badge' => 'Bourse approuvée — ne perdez pas votre place',
                'lead' => 'votre dossier a été validé : ne laissez pas expirer le délai. Un passage au bureau sécurise votre bourse et lance officiellement la suite.',
            ],
            5 => [
                'badge' => 'Dernières semaines — urgence relative',
                'lead' => 'le chronomètre 720&nbsp;:&nbsp;30&nbsp;:&nbsp;00 continue. Contactez-nous ou venez au bureau sans tarder pour activer vos démarches.',
            ],
            6 => [
                'badge' => 'Rappel : activation des démarches',
                'lead' => 'connectez-vous à votre espace, vérifiez vos messages, puis présentez-vous au bureau avec vos documents pour enclencher le processus.',
            ],
        ];
        $v = $variants[(($msgN - 1) % 6) + 1];
        if ($approved || $pct >= 50) {
            $v['badge'] = 'Bourse approuvée — ' . preg_replace('/^.*?—\s*/', '', $v['badge']);
        }
        if (!$downloaded) {
            $v['lead'] .= ' Pensez aussi à télécharger votre module / documents depuis votre espace étudiant.';
        }

        $animCss = '<style type="text/css">'
            . '@keyframes pf720In{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}'
            . '@keyframes pf720Pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}'
            . '@keyframes pf720Shine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '@keyframes pf720Tick{0%,100%{opacity:1}50%{opacity:.6}}'
            . '.pf-720-card{animation:pf720In .65s ease both}'
            . '.pf-720-cta{animation:pf720Pulse 2.2s ease-in-out infinite}'
            . '.pf-720-bar{background-size:220% 100%;animation:pf720Shine 3s linear infinite}'
            . '.pf-720-clock{animation:pf720Tick 1.5s ease-in-out infinite}'
            . '</style>';

        $etatLignes = '';
        $etatLignes .= '• Statut : <strong>' . ($approved || $pct >= 50 ? 'Dossier approuvé' : 'Dossier en suivi') . '</strong><br>';
        if ($pct > 0) {
            $etatLignes .= '• Score profil : <strong>' . $pct . ' %</strong><br>';
        }
        $etatLignes .= '• Module / téléchargement : <strong>' . ($downloaded ? 'effectué' : 'à compléter') . '</strong><br>';
        $etatLignes .= '• Chronomètre démarches : <strong>720 : 30 : 00</strong> (actif)';

        $inner = $animCss
            . self::badge(htmlspecialchars($v['badge'], ENT_QUOTES, 'UTF-8') . ' · msg ' . $msgN, 'navy')
            . '<div class="pf-720-card">'
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'concernant votre dossier <strong>' . $safeDossier . '</strong>, '
                . htmlspecialchars($v['lead'], ENT_QUOTES, 'UTF-8')
            )
            . self::highlightBox(
                'Temps restant sur votre chronomètre',
                '<div class="pf-720-clock" style="font-size:28px;font-weight:900;letter-spacing:.05em;color:#0b3d6e;margin:6px 0 8px;">'
                . $safeClock . '</div>'
                . 'Soit environ <strong>' . $safeRest . '</strong>.',
                'info'
            )
            . self::highlightBox('État de votre dossier', $etatLignes, 'gold')
            . self::noteBox(
                '<strong>Ce que nous vous demandons</strong><br>'
                . '1. Passez au <strong>bureau Paisible Fly</strong> pour activer le processus de vos démarches.<br>'
                . '2. Présentez-vous avec vos <strong>documents</strong> (identité, scolaires, preuves utiles).<br>'
                . '3. Connectez-vous régulièrement à votre espace pour lire nos messages.',
                'navy'
            )
            . self::highlightBox(
                'Attention — fin du chronomètre',
                'Après l’échéance du chronomètre <strong>720 : 30 : 00</strong>, votre compte sera '
                . '<strong>définitivement supprimé</strong> par l’organisation. '
                . 'Vous risquez alors de <strong>perdre la bourse approuvée</strong> pour vous.',
                'urgent'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 8px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-720-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" class="pf-720-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#0b3d6e,#0369a1,#c9a227,#0b3d6e);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(11,61,110,.35);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 32px;font-size:15px;font-weight:900;color:#fff;'
            . 'text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Se connecter à mon espace étudiant</a>'
            . '</td></tr></table>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Deux rappels chaque semaine',
                'Nous vous écrivons le <strong>mardi</strong> et le <strong>vendredi</strong> tant que votre chronomètre est actif. '
                . 'Agissez maintenant pour sécuriser votre place. — L’équipe Paisible Fly',
                'success'
            );

        return [
            'subject' => 'Rappel démarches — il vous reste ' . $tempsRestantLabel . ' (' . $dossier . ')',
            'html' => self::wrap('Rappel chronomètre 720:30:00', $inner, 'navy'),
        ];
    }

    /**
     * Suppression après expiration du chrono démarches 720:30:00.
     *
     * @param array<int,string> $reasons
     * @return array{subject:string,html:string}
     */
    public static function accountDeletedPostPay720(
        string $dossier,
        string $nomComplet,
        array $reasons = [],
        string $inscribeUrl = 'https://paisiblefly.com/formulaire-bourse.php',
        string $contactUrl = 'https://paisiblefly.com/'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nomComplet !== '' ? $nomComplet : 'Candidat', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($inscribeUrl, ENT_QUOTES, 'UTF-8');
        $safeContact = htmlspecialchars($contactUrl, ENT_QUOTES, 'UTF-8');

        if (!$reasons) {
            $reasons = [
                'Le chronomètre des démarches (720 : 30 : 00) est arrivé à échéance.',
                'Les rappels automatiques n’ont pas été suivis (présence au bureau avec documents).',
                'Le processus de vos démarches n’a pas été activé dans les délais impartis.',
                'Votre bourse approuvée ne peut plus être maintenue suite à cette radiation.',
            ];
        }
        $reasonsHtml = '';
        foreach ($reasons as $i => $r) {
            $reasonsHtml .= '<tr><td style="padding:8px 0;font-size:14px;line-height:1.55;color:#1a2744;">'
                . '<span style="display:inline-block;width:22px;height:22px;border-radius:999px;background:#fee2e2;'
                . 'color:#b91c1c;text-align:center;line-height:22px;font-size:11px;font-weight:800;margin-right:8px;">'
                . ((int) $i + 1) . '</span>'
                . htmlspecialchars((string) $r, ENT_QUOTES, 'UTF-8')
                . '</td></tr>';
        }

        $animCss = '<style type="text/css">'
            . '@keyframes pfDel720{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}'
            . '@keyframes pfDel720Pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.03)}}'
            . '@keyframes pfDel720Shine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-d720-card{animation:pfDel720 .7s ease both}'
            . '.pf-d720-cta{animation:pfDel720Pulse 2.1s ease-in-out infinite}'
            . '.pf-d720-bar{background-size:220% 100%;animation:pfDel720Shine 3s linear infinite}'
            . '</style>';

        $inner = $animCss
            . self::badge('Compte supprimé — chronomètre 720:30:00 écoulé', 'urgent')
            . '<div class="pf-d720-card">'
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'nous vous présentons nos <strong>sincères excuses</strong> pour cette décision difficile. '
                . 'Votre compte <strong>' . $safeDossier . '</strong> a été <strong>supprimé définitivement</strong> '
                . 'par Paisible Fly – Agency, car le chronomètre des démarches '
                . '<strong>720&nbsp;:&nbsp;30&nbsp;:&nbsp;00</strong> est arrivé à son terme.'
            )
            . self::highlightBox(
                'Pourquoi votre compte a été supprimé',
                '<table role="presentation" width="100%" cellspacing="0" cellpadding="0">'
                . $reasonsHtml . '</table>',
                'urgent'
            )
            . self::noteBox(
                '<strong>Récupération urgente (24 heures)</strong><br>'
                . 'Si vous souhaitez tenter de récupérer rapidement ce profil radié, vous disposez de '
                . '<strong>24 heures</strong> pour <strong>passer dans nos locaux</strong> '
                . 'ou <strong>contacter notre service client</strong>. Passé ce délai, la radiation restera définitive.',
                'gold'
            )
            . self::p(
                'Si vous préférez recommencer plus tard, vous pouvez <strong>postuler à nouveau</strong> '
                . 'via le bouton ci-dessous. Nous serons heureux de vous accompagner sur une nouvelle candidature.'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 8px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-d720-cta" style="border-collapse:separate;margin:0 0 12px 0;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" class="pf-d720-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#0b3d6e,#16305f,#c9a227,#0b3d6e);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(11,61,110,.35);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 34px;font-size:15px;font-weight:900;color:#fff;'
            . 'text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Postuler à nouveau</a>'
            . '</td></tr></table>'
            . '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#b91c1c" '
            . 'style="border-radius:14px;background:linear-gradient(135deg,#ef4444,#b91c1c);'
            . 'box-shadow:0 10px 24px rgba(185,28,28,.28);">'
            . '<a href="' . $safeContact . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:800;color:#fff;'
            . 'text-decoration:none;border-radius:14px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . 'Contacter le service client (récupération 24 h)</a>'
            . '</td></tr></table>'
            . '</td></tr></table>'
            . self::thanksBox(
                'Encore toutes nos excuses',
                'Nous regrettons sincèrement cette issue. L’équipe Paisible Fly reste à votre écoute '
                . 'pour une nouvelle inscription ou une demande de récupération sous 24 heures.',
                'info'
            );

        return [
            'subject' => 'Compte ' . $dossier . ' supprimé — chronomètre 720:30:00 écoulé',
            'html' => self::wrap('Suppression après chronomètre démarches', $inner, 'urgent'),
        ];
    }

    /**
     * Notifie le candidat qu’un message a été déposé dans son espace étudiant.
     *
     * @return array{subject:string,html:string}
     */
    public static function studentSpaceNewMessage(
        string $dossier,
        string $nomComplet,
        string $preview = '',
        string $loginUrl = 'https://paisiblefly.com/verification-etudiant.php'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nomComplet !== '' ? $nomComplet : 'Candidat', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $safePreview = htmlspecialchars(trim($preview), ENT_QUOTES, 'UTF-8');
        if (function_exists('mb_substr')) {
            $safePreview = htmlspecialchars(
                mb_substr(trim($preview), 0, 180),
                ENT_QUOTES,
                'UTF-8'
            );
        }

        $animCss = '<style type="text/css">'
            . '@keyframes pfMsgIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
            . '@keyframes pfMsgPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}'
            . '@keyframes pfMsgShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-msg-card{animation:pfMsgIn .65s ease both}'
            . '.pf-msg-cta{animation:pfMsgPulse 2s ease-in-out infinite}'
            . '.pf-msg-bar{background-size:220% 100%;animation:pfMsgShine 2.8s linear infinite}'
            . '</style>';

        $previewBox = $safePreview !== ''
            ? self::highlightBox(
                'Aperçu du message',
                '<em style="color:#334155;">« ' . $safePreview . (strlen(trim($preview)) > 180 ? '…' : '') . ' »</em>',
                'info'
            )
            : '';

        $inner = $animCss
            . self::badge('Nouveau message dans votre espace étudiant', 'navy')
            . '<div class="pf-msg-card">'
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'l’agence <strong>Paisible Fly</strong> vient de vous envoyer un message '
                . 'via votre <strong>espace étudiant</strong> (dossier <strong>' . $safeDossier . '</strong>).'
            )
            . $previewBox
            . self::noteBox(
                'Connectez-vous dès maintenant pour lire le message complet et y répondre si nécessaire.',
                'gold'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 8px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-msg-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" class="pf-msg-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#0b3d6e,#1d4ed8,#c9a227,#0b3d6e);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(11,61,110,.35);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 34px;font-size:15px;font-weight:900;color:#fff;'
            . 'text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Se connecter pour voir le message</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;">'
            . 'Lien : <a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'À très bientôt',
                'L’équipe Paisible Fly – Agency vous remercie pour votre confiance.',
                'success'
            );

        return [
            'subject' => 'Paisible Fly vous a envoyé un message — dossier ' . $dossier,
            'html' => self::wrap('Nouveau message de l’agence', $inner, 'navy'),
        ];
    }

    /**
     * Message admin → client (réservation voyage / visa).
     *
     * @return array{subject:string,html:string}
     */
    public static function voyageEspaceNewMessage(
        string $dossier,
        string $nomComplet,
        string $preview = '',
        string $loginUrl = 'https://paisiblefly.com/utilisateurs'
    ): array {
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nomComplet !== '' ? $nomComplet : 'Client', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $safePreview = htmlspecialchars(trim($preview), ENT_QUOTES, 'UTF-8');
        if (function_exists('mb_substr')) {
            $safePreview = htmlspecialchars(
                mb_substr(trim($preview), 0, 180),
                ENT_QUOTES,
                'UTF-8'
            );
        }

        $animCss = '<style type="text/css">'
            . '@keyframes pfMsgIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
            . '@keyframes pfMsgPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}'
            . '@keyframes pfMsgShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-msg-card{animation:pfMsgIn .65s ease both}'
            . '.pf-msg-cta{animation:pfMsgPulse 2s ease-in-out infinite}'
            . '.pf-msg-bar{background-size:220% 100%;animation:pfMsgShine 2.8s linear infinite}'
            . '</style>';

        $previewBox = $safePreview !== ''
            ? self::highlightBox(
                'Aperçu du message',
                '<em style="color:#334155;">« ' . $safePreview . (strlen(trim($preview)) > 180 ? '…' : '') . ' »</em>',
                'info'
            )
            : '';

        $inner = $animCss
            . self::badge('Nouveau message — réservation voyage', 'navy')
            . '<div class="pf-msg-card">'
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p(
                'l’agence <strong>Paisible Fly</strong> vous a envoyé un message '
                . 'concernant votre réservation <strong>' . $safeDossier . '</strong>.'
            )
            . $previewBox
            . self::noteBox(
                'Connectez-vous à votre espace utilisateur pour lire le message et y répondre si l’agence l’autorise.',
                'gold'
            )
            . '</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0 8px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" class="pf-msg-cta" style="border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="#0b3d6e" class="pf-msg-bar" '
            . 'style="border-radius:16px;background:linear-gradient(120deg,#0b3d6e,#0d9488,#c9a227,#0b3d6e);'
            . 'background-size:220% 100%;box-shadow:0 14px 32px rgba(11,61,110,.35);">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" '
            . 'style="display:inline-block;padding:16px 34px;font-size:15px;font-weight:900;color:#fff;'
            . 'text-decoration:none;border-radius:16px;font-family:Segoe UI,Arial,Helvetica,sans-serif;">'
            . '➜ Se connecter ou s’inscrire</a>'
            . '</td></tr></table>'
            . '<div style="margin-top:10px;font-size:12px;color:#64748b;">'
            . 'Lien : <a href="' . $safeUrl . '" style="color:#0b3d6e;word-break:break-all;">'
            . $safeUrl . '</a></div>'
            . '</td></tr></table>'
            . self::thanksBox(
                'À très bientôt',
                'L’équipe Paisible Fly – Agency vous remercie pour votre confiance.',
                'success'
            );

        return [
            'subject' => 'Paisible Fly vous a envoyé un message — ' . $dossier,
            'html' => self::wrap('Nouveau message de l’agence', $inner, 'navy'),
        ];
    }

    /**
     * Accusé de paiement Equity BCDC (attestation PDF en pièce jointe).
     */
    public static function equityBcdcPaymentReceipt(
        string $dossier,
        string $nom,
        string $bankCode,
        string $codeKi,
        string $dateFr,
        string $usersUrl = 'https://paisiblefly.com/utilisateurs'
    ): array {
        $safeDos = htmlspecialchars(strtoupper(trim($dossier)), ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars(trim($nom) !== '' ? trim($nom) : 'Client', ENT_QUOTES, 'UTF-8');
        $safeDate = htmlspecialchars(trim($dateFr), ENT_QUOTES, 'UTF-8');
        $url = trim($usersUrl) !== '' ? $usersUrl : 'https://paisiblefly.com/utilisateurs';

        /* Code + KI uniquement dans le PDF, pas dans le mail */
        $rows = self::infoRow('Dossier', $safeDos)
            . self::infoRow('Date', $safeDate !== '' ? $safeDate : '—')
            . self::infoRow('Montant', 'USD 75,00');

        $inner = self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::badge('Accusé de paiement Equity BCDC', 'success')
            . self::p(
                'Nous avons le plaisir de vous confirmer l’encaissement lié à votre dossier '
                . '<strong>' . $safeDos . '</strong>.'
            )
            . self::infoCard($rows)
            . self::p(
                'Votre <strong>attestation de paiement Equity BCDC</strong> est jointe à cet e-mail '
                . 'au format PDF. Conservez-la précieusement.'
            )
            . self::p(
                'Vous pouvez vous connecter à votre <strong>espace utilisateur</strong> '
                . 'ou <strong>créer un compte</strong> pour suivre votre dossier en temps réel.'
            )
            . self::ctaBtn('Accéder à l’espace utilisateurs', $url, 'navy')
            . self::thanksBox(
                'Merci pour votre confiance',
                'Toute l’équipe Paisible Fly – Agency vous remercie sincèrement pour votre confiance '
                . 'et la patience accordée à notre agence. Nous restons à vos côtés jusqu’à la finalisation de votre dossier.',
                'success'
            );

        return [
            'subject' => 'Accusé de paiement EquityBCDC dossier ' . strtoupper(trim($dossier)),
            'html' => self::wrap('Accusé de paiement Equity BCDC', $inner, 'success'),
        ];
    }

    /**
     * Formulaire Application e-passeport prêt à télécharger / imprimer (après Validé statut + KI).
     */
    public static function passeportApplicationReady(
        string $dossier,
        string $nom,
        string $usersUrl = 'https://paisiblefly.com/utilisateurs'
    ): array {
        $safeDos = htmlspecialchars(strtoupper(trim($dossier)), ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars(trim($nom) !== '' ? trim($nom) : 'Client', ENT_QUOTES, 'UTF-8');
        $url = trim($usersUrl) !== '' ? $usersUrl : 'https://paisiblefly.com/utilisateurs';

        $inner = self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::badge('Formulaire e-passeport prêt', 'success')
            . self::p(
                'Votre dossier <strong>' . $safeDos . '</strong> a été validé par notre équipe. '
                . 'Le formulaire officiel de <strong>demande de e-passeport</strong> est joint à cet e-mail au format PDF.'
            )
            . self::p(
                'Nous vous invitons à <strong>télécharger</strong> ce document, à l’<strong>imprimer</strong> '
                . 'et à le conserver précieusement pour votre rendez-vous / paiement.'
            )
            . self::noteBox(
                'Conseil : n’oubliez pas de ne pas plier ni salir le code-barres et le code QR figurant sur le document.',
                'info'
            )
            . self::p(
                'Pour suivre l’avancement de votre dossier en temps réel, connectez-vous à votre espace utilisateur '
                . 'ou créez un compte :'
            )
            . self::ctaBtn('Créer un compte / Se connecter', $url, 'navy')
            . self::thanksBox(
                'Merci pour votre confiance',
                'Toute l’équipe Paisible Fly – Agency vous remercie pour votre confiance et la patience '
                . 'accordée à notre agence. Nous restons à vos côtés jusqu’à la finalisation de votre dossier.',
                'success'
            );

        return [
            'subject' => 'Votre formulaire e-passeport est prêt — dossier ' . strtoupper(trim($dossier)),
            'html' => self::wrap('Formulaire e-passeport à télécharger', $inner, 'success'),
        ];
    }

    /**
     * Rappels bureau — dossier voyage sans paiement signalé.
     *
     * @return array{subject:string,html:string}
     */
    public static function voyageRappelBureau(
        int $step,
        string $code,
        string $nom,
        int $joursRestants,
        string $rdvUrl = 'https://paisiblefly.com/rendez-vous'
    ): array {
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars(strtoupper($code), ENT_QUOTES, 'UTF-8');
        $joursRestants = max(0, $joursRestants);
        $joursTxt = $joursRestants === 1
            ? '1 jour'
            : ($joursRestants > 1 ? $joursRestants . ' jours' : 'quelques heures');

        if ($step <= 1) {
            $title = 'Rappel — passer au bureau';
            $badge = self::badge('1er rappel · dossier ' . $safeCode, 'info');
            $tone = 'navy';
            $lead = 'Passez à notre bureau pour démarrer vos démarches (conditions Paisible Fly). '
                . 'Sans suite, le dossier <strong>' . $safeCode . '</strong> sera rejeté après 5 jours.';
            $restBox = self::highlightBox(
                'Temps restant',
                'Il vous reste <strong>' . $joursTxt . '</strong> pour confirmer votre dossier.',
                'info'
            );
            $subject = 'Rappel : passez au bureau — dossier ' . strtoupper($code) . ' (encore ' . $joursTxt . ')';
        } elseif ($step === 2) {
            $title = '2e rappel — votre dossier attend';
            $badge = self::badge('2e rappel · jour 3', 'warn');
            $tone = 'navy';
            $lead = 'Nous vous relançons : présentez-vous au bureau Paisible Fly – Agency pour ouvrir officiellement '
                . 'le dossier <strong>' . $safeCode . '</strong>.';
            $restBox = self::highlightBox(
                'Temps restant',
                'Il vous reste <strong>' . $joursTxt . '</strong> avant clôture automatique.',
                'warn'
            );
            $subject = '2e rappel : passez au bureau — dossier ' . strtoupper($code);
        } else {
            $title = 'Dernier rappel — clôture imminente';
            $badge = self::badge('Dernier rappel · jour 5', 'urgent');
            $tone = 'urgent';
            $lead = 'Dernier avis : sans passage au bureau, le dossier <strong>' . $safeCode
                . '</strong> bascule en <em>non confirmé</em> et ne sera plus traité comme une nouvelle demande.';
            $restBox = self::highlightBox(
                'Dernier délai',
                'Il vous reste <strong>' . $joursTxt . '</strong> avant clôture.',
                'urgent'
            );
            $subject = 'Dernier rappel — dossier ' . strtoupper($code) . ' sur le point d’être clôturé';
        }

        $inner = $badge
            . self::p('Bonjour <strong>' . $safeNom . '</strong>,')
            . self::p($lead)
            . $restBox
            . self::p('Le plus simple : prenez rendez-vous en ligne, puis venez au bureau avec vos documents.')
            . self::ctaBtn('Prendre rendez-vous', $rdvUrl, $step >= 3 ? 'urgent' : 'gold')
            . self::p(
                '<span style="color:#64748b;font-size:13px;">Agence Paisible Fly — Kinshasa. '
                . 'Référence à rappeler : <strong>' . $safeCode . '</strong>.</span>'
            );

        return [
            'subject' => $subject,
            'html' => self::wrap($title, $inner, $tone),
        ];
    }
}
