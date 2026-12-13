<?php
/**
 * Diagnostic rappels bourse (séquence 5 uniquement)
 * https://paisiblefly.com/check-rappels-pf.php?key=PF_CHECK_2026
 * Sync : ...&sync=1
 */
@ini_set('display_errors', '1');
@error_reporting(E_ALL);
header('Content-Type: text/plain; charset=utf-8');

try {
    if (($_GET['key'] ?? '') !== 'PF_CHECK_2026') {
        http_response_code(403);
        exit("Clé invalide.\n");
    }

    $store = __DIR__ . '/includes/ReminderStore.php';
    if (!is_file($store)) {
        exit("ERREUR: includes/ReminderStore.php introuvable.\nUploadez ce fichier.\n");
    }
    require_once $store;

    if (is_file(__DIR__ . '/includes/PfBourseMails.php')) {
        require_once __DIR__ . '/includes/PfBourseMails.php';
    }
    if (is_file(__DIR__ . '/includes/CandidatureArchive.php')) {
        require_once __DIR__ . '/includes/CandidatureArchive.php';
    }

    if (!function_exists('syncRappelsFromArchives')) {
        exit(
            "ERREUR: syncRappelsFromArchives() absente.\n"
            . "Uploadez la NOUVELLE version de includes/ReminderStore.php puis réessayez.\n"
        );
    }

    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = new DateTime('now', $tz);
    $generatedDir = __DIR__ . '/generated';
    $list = loadCandidaturesForReminders($generatedDir);

    echo "=== DIAGNOSTIC RAPPELS (séquence 5 — sans J+3/J+7) ===\n";
    echo 'Now Kinshasa: ' . $now->format('c') . "\n";
    echo 'PfBourseMails: ' . (class_exists('PfBourseMails', false) ? 'OUI' : 'NON') . "\n";
    echo 'nextReminderStep: ' . (function_exists('nextReminderStep') ? 'OUI' : 'NON') . "\n";
    echo 'syncRappelsFromArchives: OUI' . "\n";
    echo 'Candidatures dans rappels/: ' . count($list) . "\n\n";

    if (isset($_GET['sync']) && (string) $_GET['sync'] === '1') {
        echo "=== SYNC ARCHIVES → rappels/ ===\n";
        $sync = syncRappelsFromArchives(__DIR__, $generatedDir);
        echo 'Sources trouvées: ' . (int) ($sync['total_archives'] ?? 0) . "\n";
        echo 'Ajoutés: ' . (int) ($sync['added'] ?? 0)
            . ' | Mis à jour: ' . (int) ($sync['updated'] ?? 0)
            . ' | Ignorés (déjà OK): ' . (int) ($sync['skipped'] ?? 0) . "\n";
        foreach (($sync['details'] ?? []) as $d) {
            echo '  - ' . $d . "\n";
        }
        echo "\n";

        if (function_exists('syncMetaFromRappels')) {
            echo "=== SYNC rappels/ → meta_B (cron verification-etudiant) ===\n";
            $metaSync = syncMetaFromRappels($generatedDir);
            echo 'Rappels scannés: ' . (int) ($metaSync['total'] ?? 0) . "\n";
            echo 'Meta créés: ' . (int) ($metaSync['added'] ?? 0)
                . ' | Mis à jour: ' . (int) ($metaSync['updated'] ?? 0)
                . ' | Ignorés: ' . (int) ($metaSync['skipped'] ?? 0) . "\n";
            foreach (array_slice($metaSync['details'] ?? [], 0, 40) as $d) {
                echo '  - ' . $d . "\n";
            }
            echo "\n";
        }

        $list = loadCandidaturesForReminders($generatedDir);
        echo 'Candidatures après sync: ' . count($list) . "\n\n";
    }

    $gaps = function_exists('bourseReminderGaps') ? bourseReminderGaps() : [];

    foreach ($list as $row) {
        echo '---- ' . ($row['dossier_number'] ?? '?') . " ----\n";
        echo 'email: ' . ($row['email'] ?? '') . "\n";
        echo 'submitted_at: ' . ($row['submitted_at'] ?? '') . "\n";
        echo 'sequence_bourse: ' . (!empty($row['sequence_bourse']) ? 'OUI' : 'NON') . "\n";
        for ($i = 1; $i <= 5; $i++) {
            $s = !empty($row['rappel_' . $i . '_sent']) ? 'ENVOYE' : 'en attente';
            $at = $row['rappel_' . $i . '_at'] ?? '-';
            echo "  rappel_{$i}: {$s} ({$at})\n";
        }
        try {
            $sub = new DateTime((string) ($row['submitted_at'] ?? ''));
            $sub->setTimezone($tz);
            $elapsed = max(0, $now->getTimestamp() - $sub->getTimestamp());
            echo 'âge: ' . round($elapsed / 3600, 2) . " h\n";
            if (function_exists('nextReminderStep')) {
                $step = nextReminderStep($row, $now);
                echo 'nextReminderStep maintenant: ' . ($step ?: 'aucun (trop tôt ou terminé)') . "\n";
                for ($i = 1; $i <= 5; $i++) {
                    if (empty($row['rappel_' . $i . '_sent'])) {
                        if ($i === 1) {
                            $base = clone $sub;
                        } else {
                            $prevAt = $row['rappel_' . ($i - 1) . '_at'] ?? null;
                            if (empty($prevAt)) {
                                echo "  prochain dû #{$i}: après envoi de #" . ($i - 1) . "\n";
                                break;
                            }
                            $base = new DateTime((string) $prevAt, $tz);
                        }
                        $due = clone $base;
                        $due->modify('+' . (int) ($gaps[$i] ?? 0) . ' seconds');
                        echo "  prochain dû #{$i}: " . $due->format('Y-m-d H:i:s') . "\n";
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            echo "date invalide\n";
        }
        echo "\n";
    }

    echo "Synchroniser :\n";
    echo "https://paisiblefly.com/check-rappels-pf.php?key=PF_CHECK_2026&sync=1\n";
    echo "Forcer mail :\n";
    echo "https://paisiblefly.com/cron-rappels.php?key=PF_RAPPEL_2026_SECURE&force_seq=1\n";
    echo "=== FIN ===\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo "ERREUR 500:\n";
    echo $e->getMessage() . "\n";
    echo $e->getFile() . ':' . $e->getLine() . "\n";
}
