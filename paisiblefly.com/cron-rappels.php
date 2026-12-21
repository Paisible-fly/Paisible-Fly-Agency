<?php
/**
 * Cron rappels bourse — séquence 5 mails uniquement
 * (ancien système J+3 / J+7 SUPPRIMÉ)
 *
 * Hostinger → toutes les 5 minutes :
 *   curl -s "https://paisiblefly.com/cron-rappels.php?key=PF_RAPPEL_2026_SECURE"
 */

@ini_set('display_errors', '0');
error_reporting(E_ALL);
@set_time_limit(180);

$CRON_KEY = 'PF_RAPPEL_2026_SECURE';
$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    $key = (string) ($_GET['key'] ?? '');
    if (!hash_equals($CRON_KEY, $key)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Accès refusé.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$phpmailerDirs = [
    __DIR__ . '/phpmailer/',
    __DIR__ . '/../phpmailer/',
    __DIR__ . '/phpmailer/src/',
    __DIR__ . '/vendor/phpmailer/phpmailer/src/',
];
$phpmailerOk = false;
foreach ($phpmailerDirs as $dir) {
    if (is_file($dir . 'PHPMailer.php')) {
        require_once $dir . 'Exception.php';
        require_once $dir . 'PHPMailer.php';
        require_once $dir . 'SMTP.php';
        $phpmailerOk = true;
        break;
    }
}
if (!$phpmailerOk) {
    echo "ERREUR: PHPMailer introuvable.\n";
    exit(1);
}

require_once __DIR__ . '/includes/ReminderStore.php';
if (is_file(__DIR__ . '/includes/PfBourseMails.php')) {
    require_once __DIR__ . '/includes/PfBourseMails.php';
}

use PHPMailer\PHPMailer\PHPMailer;

$generatedDir = __DIR__ . '/generated';
$verifyUrl = 'https://paisiblefly.com/verification-etudiant.php';
$tz = new DateTimeZone('Africa/Kinshasa');
$now = new DateTime('now', $tz);

$candidatures = loadCandidaturesForReminders($generatedDir);
$sentSeq = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
$attente = 0;
$termines = 0;
$errors = 0;

echo "=== Rappels bourse Paisible Fly — " . $now->format('Y-m-d H:i') . " ===\n";
echo "Candidatures suivies : " . count($candidatures) . "\n";
echo "(Système J+3/J+7 désactivé — séquence 5 mails uniquement)\n";

if (!class_exists('PfBourseMails', false) || !function_exists('nextReminderStep')) {
    echo "ERREUR: PfBourseMails / nextReminderStep introuvable.\n";
    exit(1);
}

$force = (!$isCli && isset($_GET['force_seq']) && $_GET['force_seq'] === '1');

foreach ($candidatures as $row) {
    $dossier = (string) ($row['dossier_number'] ?? '?');

    // Migration : tout dossier suivi = séquence bourse (plus de J+3/J+7)
    if (empty($row['sequence_bourse'])) {
        $row['sequence_bourse'] = true;
        for ($i = 1; $i <= 5; $i++) {
            if (!array_key_exists('rappel_' . $i . '_sent', $row)) {
                $row['rappel_' . $i . '_sent'] = false;
            }
            if (!array_key_exists('rappel_' . $i . '_at', $row)) {
                $row['rappel_' . $i . '_at'] = null;
            }
        }
        updateCandidatureReminder($row);
        echo "MIGRE → {$dossier} (sequence_bourse=true)\n";
    }

    try {
        $submitted = new DateTime((string) $row['submitted_at']);
        $submitted->setTimezone($tz);
    } catch (Exception $e) {
        $attente++;
        echo "SKIP date invalide → {$dossier}\n";
        continue;
    }

    if ($submitted > $now) {
        $attente++;
        echo "SKIP date future → {$dossier}\n";
        continue;
    }

    $elapsedH = round(max(0, $now->getTimestamp() - $submitted->getTimestamp()) / 3600, 2);
    $step = nextReminderStep($row, $now);

    if ($force && $step < 1) {
        for ($i = 1; $i <= 5; $i++) {
            if (empty($row['rappel_' . $i . '_sent'])) {
                $step = $i;
                break;
            }
        }
        if ($step >= 1) {
            echo "FORCE SEQ #{$step} → {$dossier}\n";
        }
    }

    if ($step < 1) {
        $allDone = true;
        for ($i = 1; $i <= 5; $i++) {
            if (empty($row['rappel_' . $i . '_sent'])) {
                $allDone = false;
                break;
            }
        }
        if ($allDone) {
            $termines++;
            echo "TERMINE → {$dossier}\n";
            continue;
        }

        $attente++;
        $nextAt = '';
        $gaps = bourseReminderGaps();
        for ($i = 1; $i <= 5; $i++) {
            if (empty($row['rappel_' . $i . '_sent'])) {
                try {
                    if ($i === 1) {
                        $base = clone $submitted;
                    } else {
                        $prevAt = $row['rappel_' . ($i - 1) . '_at'] ?? null;
                        if (empty($prevAt)) {
                            $nextAt = " prochain=#{$i} (après envoi #" . ($i - 1) . ')';
                            break;
                        }
                        $base = new DateTime((string) $prevAt, $tz);
                    }
                    $due = clone $base;
                    $due->modify('+' . (int) ($gaps[$i] ?? 0) . ' seconds');
                    $nextAt = " prochain=#{$i} à " . $due->format('Y-m-d H:i');
                } catch (Exception $e) {
                    $nextAt = " prochain=#{$i}";
                }
                break;
            }
        }
        echo "ATTENTE → {$dossier} (âge {$elapsedH}h){$nextAt}\n";
        continue;
    }

    $tpl = PfBourseMails::sequenceMail(
        $step,
        $row['nom_complet'] ?? '',
        $dossier,
        $verifyUrl
    );
    $ok = sendBourseSequenceMail(
        $row['email'],
        $row['nom_complet'] ?? '',
        $tpl['subject'],
        $tpl['html'],
        $tpl['alt']
    );
    if ($ok) {
        $row['rappel_' . $step . '_sent'] = true;
        $row['rappel_' . $step . '_at'] = $now->format('c');
        updateCandidatureReminder($row);
        $sentSeq[$step]++;
        echo "SEQ #{$step} OK → {$dossier} ({$row['email']})\n";
    } else {
        $errors++;
        echo "SEQ #{$step} ECHEC → {$dossier}\n";
    }
}

echo "---\n";
echo 'SEQ: #1=' . $sentSeq[1] . ' #2=' . $sentSeq[2] . ' #3=' . $sentSeq[3]
    . ' #4=' . $sentSeq[4] . ' #5=' . $sentSeq[5]
    . " | Attente: {$attente} | Terminés: {$termines} | Erreurs: {$errors}\n";
echo "=== FIN ===\n";
exit(0);

function sendBourseSequenceMail($email, $nom, $subject, $html, $alt)
{
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = 'smtp.hostinger.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'infos@paisiblefly.com';
        $mail->Password   = '';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 20;

        $mail->setFrom('infos@paisiblefly.com', 'Paisible Fly – Agency');
        $mail->addAddress($email, $nom);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $alt;
        $mail->send();
        return true;
    } catch (Throwable $e) {
        return false;
    }
}
