<?php
/**
 * Réservations voyage — liste admin, statuts, messages espace.
 */
require_once __DIR__ . '/PfVoyageReservation.php';

class PfVoyageStore
{
    public const STATUSES = ['recu', 'en_cours', 'rdv', 'valide', 'refuse', 'non_confirme', 'supprime'];
    public const NEW_DAYS = 5;

    /** @return array<string,string> */
    public static function statusLabels(): array
    {
        return [
            'recu' => 'Nouveau',
            'en_cours' => 'En cours',
            'rdv' => 'En cours',
            'valide' => 'Approuvé',
            'refuse' => 'Refusé',
            'non_confirme' => 'Non confirmé',
            'supprime' => 'Supprimé',
        ];
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function resolveBloc(array $row): string
    {
        $st = strtolower(trim((string) ($row['status'] ?? 'recu')));
        $changed = !empty($row['admin_changed']);
        if ($st === 'supprime' || $st === 'supprimer' || $st === 'deleted') {
            return 'supprime';
        }
        if ($st === 'en_cours' || $st === 'rdv') {
            return 'en_cours';
        }
        if ($st === 'refuse') {
            return 'refus';
        }
        if ($st === 'valide') {
            return 'approuve';
        }
        if ($st === 'non_confirme') {
            return 'non_confirme';
        }
        $created = strtotime((string) ($row['created_at'] ?? $row['created_at'] ?? '')) ?: time();
        $age = time() - $created;
        if (!$changed && $age >= self::NEW_DAYS * 86400) {
            return 'non_confirme';
        }
        return 'nouveaux';
    }

    /**
     * Après 5 jours sans changement admin : nouveau → non confirmé (persisté).
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function maybeExpireNouveau(array $row): array
    {
        if (self::resolveBloc($row) !== 'non_confirme') {
            return $row;
        }
        $st = strtolower(trim((string) ($row['status'] ?? 'recu')));
        if ($st === 'recu' && empty($row['admin_changed'])) {
            $row['status'] = 'non_confirme';
            $row['status_at'] = date('c');
            $row['expired_nouveau'] = true;
            try {
                self::saveRow($row);
            } catch (Throwable $e) {
                // lecture seule
            }
        }
        return $row;
    }

    public static function dir(): string
    {
        return dirname(__DIR__) . '/generated/voyage-reservations';
    }

    public static function messagesPath(string $code): string
    {
        $safe = self::safeCode($code);
        return self::dir() . '/' . $safe . '-messages.json';
    }

    public static function safeCode(string $code): string
    {
        $s = strtoupper(trim($code));
        $s = preg_replace('/[^A-Z0-9\-]/', '', $s) ?? '';
        return $s;
    }

    public static function validCode(string $code): bool
    {
        return (bool) preg_match('/^V-\d{3}-\d{3}$/', self::safeCode($code));
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listAll(): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        $files = glob($dir . '/V-*.json');
        if (!is_array($files)) {
            $files = [];
        }
        foreach ($files as $f) {
            try {
                $base = basename($f);
                if (substr($base, -14) === '-messages.json') {
                    continue;
                }
                $raw = json_decode((string) file_get_contents($f), true);
                if (!is_array($raw) || empty($raw['code'])) {
                    continue;
                }
                $raw = self::maybeExpireNouveau($raw);
                $out[] = self::summarize($raw);
            } catch (Throwable $e) {
                continue;
            }
        }
        usort($out, static function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        return $out;
    }

    /**
     * @return array<string,int>
     */
    public static function counts(array $list): array
    {
        $c = [
            'all' => count($list),
            'nouveaux' => 0,
            'en_cours' => 0,
            'refus' => 0,
            'approuve' => 0,
            'non_confirme' => 0,
            'supprime' => 0,
        ];
        foreach ($list as $r) {
            $b = (string) ($r['bloc'] ?? 'nouveaux');
            if (!isset($c[$b])) {
                $b = 'nouveaux';
            }
            $c[$b]++;
        }
        return $c;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function summarize(array $row): array
    {
        $code = self::safeCode((string) ($row['code'] ?? ''));
        $st = strtolower(trim((string) ($row['status'] ?? 'recu')));
        if (!in_array($st, self::STATUSES, true)) {
            $st = 'recu';
        }
        $bloc = self::resolveBloc($row + ['status' => $st]);
        $msgs = self::getMessages($code);
        $unreadAdmin = 0;
        foreach ($msgs as $m) {
            if (($m['from'] ?? '') === 'client' && empty($m['read_admin'])) {
                $unreadAdmin++;
            }
        }
        $destName = (string) ($row['destination'] ?? $row['pays'] ?? '');
        $offreCountry = trim((string) ($row['offre_country'] ?? ''));
        $hint = trim($offreCountry . ' ' . $destName);
        $iso = '';
        try {
            $iso = PfVoyageReservation::isoForCountry($destName);
            if ($iso === '' && $offreCountry !== '') {
                $iso = PfVoyageReservation::isoForCountry($offreCountry);
            }
            if ($iso === '' && $hint !== '') {
                $iso = PfVoyageReservation::isoForCountry(PfVoyageReservation::countryFromOfferText($hint));
            }
        } catch (Throwable $e) {
            $iso = '';
        }
        if ($offreCountry === '' || preg_match('/offre\s*sp[ée]ciale/iu', $offreCountry)) {
            $extracted = PfVoyageReservation::countryFromOfferText($hint);
            if ($extracted !== '') {
                $offreCountry = $extracted;
            }
        }
        return [
            'code' => $code,
            'nom' => (string) ($row['nom'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'telephone' => (string) ($row['telephone'] ?? ''),
            'dial' => (string) ($row['dial'] ?? ''),
            'destination' => $destName,
            'pays' => (string) ($row['pays'] ?? ''),
            'offre_code' => (string) ($row['offre_code'] ?? ''),
            'offre_country' => $offreCountry,
            'dest_flag' => $iso !== '' ? PfVoyageReservation::flagUrl($iso) : '',
            'type_visa' => (string) ($row['type_visa'] ?? ''),
            'type_voyage' => (string) ($row['type_voyage'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'status' => $st,
            'status_label' => self::statusLabels()[$st] ?? $st,
            'bloc' => $bloc,
            'messages' => count($msgs),
            'unread_admin' => $unreadAdmin,
            'allow_reply' => !empty($row['allow_reply']),
        ];
    }

    /** @return array<string,mixed>|null */
    public static function get(string $code): ?array
    {
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            return null;
        }
        $row = self::maybeExpireNouveau($row);
        if (empty($row['status']) || !in_array((string) $row['status'], self::STATUSES, true)) {
            $row['status'] = 'recu';
        }
        $row['bloc'] = self::resolveBloc($row);
        $row['status_label'] = self::statusLabels()[(string) $row['status']] ?? 'Nouveau';
        $row['files'] = self::listFiles($code);
        $row['files_count'] = count($row['files']);
        $row['has_pdf'] = is_file(self::pdfPath($code));
        if (!$row['has_pdf']) {
            try {
                $row['has_pdf'] = self::ensurePdf($code) !== '';
            } catch (Throwable $e) {
                $row['has_pdf'] = false;
            }
        }
        $row['messages'] = self::getMessages($code);
        $row['allow_reply'] = !empty($row['allow_reply']);
        $destName = (string) ($row['destination'] ?? $row['pays'] ?? '');
        $offreCountry = trim((string) ($row['offre_country'] ?? ''));
        $offerHint = trim($offreCountry . ' ' . $destName);
        $iso = '';
        try {
            $iso = PfVoyageReservation::isoForCountry($destName);
            if ($iso === '' && $offreCountry !== '') {
                $iso = PfVoyageReservation::isoForCountry($offreCountry);
            }
            if ($iso === '' && $offerHint !== '') {
                $extracted = PfVoyageReservation::countryFromOfferText($offerHint);
                if ($extracted !== '') {
                    $iso = PfVoyageReservation::isoForCountry($extracted);
                    if ($offreCountry === '' || preg_match('/offre\s*sp[ée]ciale/iu', $offreCountry)) {
                        $row['offre_country'] = $extracted;
                    }
                }
            }
        } catch (Throwable $e) {
            $iso = '';
        }
        $row['dest_iso'] = $iso;
        $row['dest_flag'] = $iso !== '' ? PfVoyageReservation::flagUrl($iso) : '';
        $row['has_photo'] = self::profilePhotoPath($code) !== null;
        try {
            $row['proofs'] = self::proofFiles($code);
        } catch (Throwable $e) {
            $row['proofs'] = array();
        }
        $row['pay_frais_dossier'] = !empty($row['pay_frais_dossier']);
        $row['pay_acompte'] = !empty($row['pay_acompte']);
        $row['pay_totalite'] = !empty($row['pay_totalite']);
        $row['reduction_pct'] = (int) ($row['reduction_pct'] ?? 0);
        $frais = trim((string) ($row['frais_ouverture'] ?? ''));
        $payInfo = (isset($row['paiement']) && is_array($row['paiement'])) ? $row['paiement'] : array();
        $choix = strtolower(trim((string) ($payInfo['frais'] ?? '')));
        if ($row['pay_frais_dossier']) {
            $row['frais_ouverture'] = 'payé';
        } elseif ($frais === '' || strcasecmp($frais, 'payé') === 0) {
            if ($choix === 'non_signale') {
                $row['frais_ouverture'] = 'OFF';
            } elseif ($choix === 'non_paye') {
                $row['frais_ouverture'] = 'aucun paiement';
            } else {
                $row['frais_ouverture'] = '—';
            }
        } else {
            $row['frais_ouverture'] = $frais;
        }
        try {
            $pay = PfVoyageReservation::payableForDossier($row);
            $row['prix_total_a_payer'] = (string) ($pay['prix_total_a_payer'] ?? '—');
            $row['prix_a_payer'] = (string) ($pay['prix_a_payer'] ?? '—');
            $row['prix_avance'] = (int) ($pay['avance'] ?? 0);
            $row['prix_apres_visa'] = (int) ($pay['apresVisa'] ?? 0);
            $row['prix_ouverture'] = (int) ($pay['ouverture'] ?? 0);
            $row['reduction_pct'] = (int) ($pay['reduction_pct'] ?? ($row['reduction_pct'] ?? 0));
        } catch (Throwable $e) {
            $row['prix_a_payer'] = '—';
            $row['prix_total_a_payer'] = '—';
        }
        return $row;
    }

    /** Photo espace utilisateur (même e-mail), sinon première photo jointe au dossier. */
    public static function profilePhotoPath(string $code): ?string
    {
        $row = PfVoyageReservation::loadRow($code);
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email !== '') {
            $esp = __DIR__ . '/PfEspaceUsers.php';
            if (is_file($esp)) {
                require_once $esp;
                if (class_exists('PfEspaceUsers', false)) {
                    $p = PfEspaceUsers::photoPathForEmail($email);
                    if ($p !== null && is_file($p)) {
                        return $p;
                    }
                }
            }
        }
        $safe = self::safeCode($code);
        $dir = dirname(__DIR__) . '/generated/voyage-uploads/' . $safe;
        if (!is_dir($dir)) {
            return null;
        }
        $ok = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $prefer = null;
        $fallback = null;
        foreach (self::listFiles($code) as $name) {
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $ok, true)) {
                continue;
            }
            $full = $dir . '/' . $name;
            if (!is_file($full)) {
                continue;
            }
            if (strpos($name, 'photo_') === 0 || strpos($name, 'photo.') === 0) {
                $prefer = $full;
                break;
            }
            if (strpos($name, 'fichier_image_') === 0) {
                $prefer = $full;
                break;
            }
            if ($fallback === null) {
                $fallback = $full;
            }
        }
        return $prefer ?: $fallback;
    }

    public static function pdfPath(string $code): string
    {
        require_once __DIR__ . '/PfVoyageReservationPdf.php';
        return PfVoyageReservationPdf::pathForCode($code);
    }

    /** Génère le PDF s’il manque. @return string chemin ou '' */
    public static function ensurePdf(string $code): string
    {
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            return '';
        }
        require_once __DIR__ . '/PfVoyageReservationPdf.php';
        $path = PfVoyageReservationPdf::generate($row);
        return is_file($path) ? $path : '';
    }

    /** ZIP de toutes les pièces jointes client. @return string|null */
    public static function zipUploads(string $code): ?string
    {
        $files = self::listFiles($code);
        if ($files === []) {
            return null;
        }
        $safe = self::safeCode($code);
        $srcDir = dirname(__DIR__) . '/generated/voyage-uploads/' . $safe;
        $zipPath = self::dir() . '/' . $safe . '-pieces.zip';
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('ZipArchive indisponible sur le serveur.');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer l’archive.');
        }
        $n = 0;
        foreach ($files as $name) {
            $full = $srcDir . '/' . $name;
            if (!is_file($full)) {
                continue;
            }
            $inner = sprintf('%02d-%s', ++$n, $name);
            $zip->addFile($full, $inner);
        }
        $zip->close();
        return ($n > 0 && is_file($zipPath)) ? $zipPath : null;
    }

    /**
     * @return list<string>
     */
    public static function listFiles(string $code): array
    {
        $safe = self::safeCode($code);
        $dir = dirname(__DIR__) . '/generated/voyage-uploads/' . $safe;
        if (!is_dir($dir)) {
            return [];
        }
        $names = [];
        foreach (scandir($dir) ?: [] as $n) {
            if ($n === '.' || $n === '..') {
                continue;
            }
            $names[] = $n;
        }
        return $names;
    }

    /**
     * Preuves de paiement client (frais, acompte, totalité).
     * @return list<array{which:string,name:string,stored:string,sent_at:string}>
     */
    public static function proofFiles(string $code): array
    {
        $map = [
            'frais' => ['prefix' => 'pay_preuve_frais', 'label' => 'preuve_frais_dossier'],
            'acompte' => ['prefix' => 'pay_preuve_acompte', 'label' => 'preuve_acompte'],
            'totalite' => ['prefix' => 'pay_preuve_totalite', 'label' => 'preuve_totalité'],
        ];
        $dir = dirname(__DIR__) . '/generated/voyage-uploads/' . self::safeCode($code);
        $out = [];
        foreach ($map as $which => $meta) {
            foreach (self::listFiles($code) as $name) {
                if (strpos($name, $meta['prefix'] . '_') !== 0 && $name !== $meta['prefix']) {
                    continue;
                }
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if ($ext === '') {
                    $ext = 'pdf';
                }
                $full = $dir . '/' . $name;
                $ts = is_file($full) ? (int) filemtime($full) : time();
                $out[] = [
                    'which' => $which,
                    'name' => $meta['label'] . '.' . $ext,
                    'stored' => $name,
                    'sent_at' => date('d/m/Y', $ts),
                ];
                break;
            }
        }
        return $out;
    }

    public static function proofPath(string $code, string $which): ?string
    {
        $which = strtolower(trim($which));
        foreach (self::proofFiles($code) as $p) {
            if (($p['which'] ?? '') !== $which) {
                continue;
            }
            $safe = self::safeCode($code);
            $full = dirname(__DIR__) . '/generated/voyage-uploads/' . $safe . '/' . (string) ($p['stored'] ?? '');
            return is_file($full) ? $full : null;
        }
        return null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function getMessages(string $code): array
    {
        $path = self::messagesPath($code);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) file_get_contents($path), true);
        return is_array($raw) ? $raw : [];
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function saveRow(array $row): void
    {
        $code = self::safeCode((string) ($row['code'] ?? ''));
        if (!self::validCode($code)) {
            throw new InvalidArgumentException('Code invalide.');
        }
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = $dir . '/' . $code . '.json';
        file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public static function setStatus(string $code, string $status): array
    {
        $st = strtolower(trim($status));
        if (!in_array($st, self::STATUSES, true)) {
            throw new InvalidArgumentException('Statut invalide.');
        }
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $row['status'] = $st;
        $row['status_label'] = self::statusLabels()[$st] ?? $st;
        $row['status_at'] = date('c');
        $row['admin_changed'] = true;
        self::saveRow($row);
        return self::get($code) ?? $row;
    }

    public static function markDeleted(string $code): array
    {
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $st = strtolower(trim((string) ($row['status'] ?? '')));
        if ($st === 'supprime') {
            return self::get($code) ?? $row;
        }
        $row['status_before_delete'] = $st !== '' ? $st : 'recu';
        $row['status'] = 'supprime';
        $row['status_label'] = 'Supprimé';
        $row['status_at'] = date('c');
        $row['deleted_at'] = date('c');
        $row['deleted_reason'] = 'absence_bureau';
        $row['admin_changed'] = true;
        self::saveRow($row);
        return self::get($code) ?? $row;
    }

    public static function restoreDeleted(string $code): array
    {
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $st = strtolower(trim((string) ($row['status'] ?? '')));
        if ($st !== 'supprime' && $st !== 'supprimer' && $st !== 'deleted') {
            return self::get($code) ?? $row;
        }
        $back = strtolower(trim((string) ($row['status_before_delete'] ?? 'recu')));
        if ($back === '' || $back === 'supprime' || $back === 'supprimer' || $back === 'deleted' || !in_array($back, self::STATUSES, true)) {
            $back = 'recu';
        }
        $row['status'] = $back;
        $row['status_label'] = self::statusLabels()[$back] ?? $back;
        $row['status_at'] = date('c');
        $row['restored_at'] = date('c');
        $row['admin_changed'] = true;
        unset($row['deleted_at'], $row['deleted_reason']);
        self::saveRow($row);
        return self::get($code) ?? $row;
    }

    public static function setPayFlag(string $code, string $flag, bool $on): array
    {
        $key = strtolower(trim($flag));
        $ok = array('frais_dossier', 'acompte', 'totalite');
        if (!in_array($key, $ok, true)) {
            throw new InvalidArgumentException('Indicateur invalide.');
        }
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        if ($key === 'frais_dossier') {
            $row['pay_frais_dossier'] = $on;
            $row['frais_ouverture'] = $on ? 'payé' : '';
        } elseif ($key === 'acompte') {
            $row['pay_acompte'] = $on;
        } else {
            $row['pay_totalite'] = $on;
        }
        $row['admin_changed'] = true;
        self::saveRow($row);
        return self::get($code) ?? $row;
    }

    public static function setReductionPct(string $code, int $pct): array
    {
        if ($pct < 0) {
            $pct = 0;
        }
        if ($pct > 100) {
            $pct = 100;
        }
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $row['reduction_pct'] = $pct;
        $row['admin_changed'] = true;
        self::saveRow($row);
        return self::get($code) ?? $row;
    }

    public static function authDocsDir(string $code): string
    {
        $safe = self::safeCode($code);
        $dir = self::dir() . '/' . $safe . '-auth-docs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Message visible dans l’icône Messages de utilisateurs.php.
     *
     * @param list<array<string,mixed>> $docsMeta
     * @return array<string,mixed>
     */
    public static function saveAuthMessage(string $code, string $texte, bool $allowReply, bool $allowFile, array $docsMeta = array()): array
    {
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $docs = is_array($row['auth_docs'] ?? null) ? $row['auth_docs'] : array();
        foreach ($docsMeta as $doc) {
            if (is_array($doc) && trim((string) ($doc['name'] ?? '')) !== '') {
                $docs[] = $doc;
            }
        }
        $row['auth_texte'] = trim($texte);
        $row['allow_reply'] = $allowReply;
        $row['allow_file'] = $allowFile;
        $row['auth_docs'] = $docs;
        $row['auth_updated_at'] = date('c');
        $row['auth_replied'] = false;
        $row['auth_reply_note'] = '';
        $row['admin_changed'] = true;
        self::saveRow($row);
        $fresh = self::get($code);
        return is_array($fresh) ? $fresh : $row;
    }

    /**
     * Dernier message agence pour l’e-mail du compte espace.
     *
     * @return array<string,mixed>|null
     */
    public static function authMessageForEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $best = null;
        $bestAt = '';
        foreach (self::listByEmail($email) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $texte = trim((string) ($row['auth_texte'] ?? ''));
            if ($texte === '') {
                continue;
            }
            $at = (string) ($row['auth_updated_at'] ?? $row['created_at'] ?? '');
            if ($best === null || strcmp($at, $bestAt) > 0) {
                $best = $row;
                $bestAt = $at;
            }
        }
        if (!is_array($best)) {
            return null;
        }
        $docs = array();
        foreach (is_array($best['auth_docs'] ?? null) ? $best['auth_docs'] : array() as $doc) {
            if (!is_array($doc)) {
                continue;
            }
            $name = trim((string) ($doc['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $docs[] = array('name' => $name, 'url' => '');
        }
        return array(
            'success' => true,
            'texte' => (string) ($best['auth_texte'] ?? ''),
            'allow_reply' => !empty($best['allow_reply']),
            'allow_file' => !empty($best['allow_file']),
            'already_replied' => !empty($best['auth_replied']),
            'docs' => $docs,
            'code' => (string) ($best['code'] ?? ''),
            'time' => (string) ($best['auth_updated_at'] ?? ''),
        );
    }

    /**
     * @param array<string,mixed>|null $file
     * @return array<string,mixed>
     */
    public static function clientAuthReply(string $code, string $email, string $note, $file = null): array
    {
        $code = self::safeCode($code);
        $email = strtolower(trim($email));
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null || strtolower((string) ($row['email'] ?? '')) !== $email) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $note = trim($note);
        if ($note !== '' && !empty($row['allow_reply'])) {
            self::addMessage($code, 'client', $note, (string) ($row['nom'] ?? ''));
        }
        if (is_array($file) && !empty($row['allow_file']) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $safe = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename((string) ($file['name'] ?? 'fichier')));
            $dest = self::authDocsDir($code) . DIRECTORY_SEPARATOR . 'reponse-' . $safe;
            if (is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
                @move_uploaded_file((string) $file['tmp_name'], $dest);
            }
        }
        $row = PfVoyageReservation::loadRow($code);
        if (!is_array($row)) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $row['auth_replied'] = true;
        $row['auth_reply_note'] = $note;
        $row['auth_replied_at'] = date('c');
        self::saveRow($row);
        $pub = self::authMessageForEmail($email);
        return is_array($pub) ? $pub : array('success' => true, 'texte' => '', 'code' => $code);
    }

    public static function setAllowReply(string $code, bool $allow): array
    {
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        $row['allow_reply'] = $allow;
        self::saveRow($row);
        return self::get($code) ?? $row;
    }

    /**
     * @return array<string,mixed>
     */
    public static function addMessage(string $code, string $from, string $text, string $by = ''): array
    {
        $text = trim($text);
        if ($text === '') {
            throw new InvalidArgumentException('Écrivez un message.');
        }
        if (!in_array($from, ['admin', 'client'], true)) {
            throw new InvalidArgumentException('Expéditeur invalide.');
        }
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null) {
            throw new InvalidArgumentException('Dossier introuvable.');
        }
        if ($from === 'client' && empty($row['allow_reply'])) {
            throw new InvalidArgumentException('Les réponses ne sont pas encore autorisées pour ce dossier.');
        }
        $msgs = self::getMessages($code);
        $msg = [
            'id' => bin2hex(random_bytes(6)),
            'from' => $from,
            'text' => $text,
            'by' => $by,
            'at' => date('c'),
            'read_admin' => $from === 'admin',
            'read_client' => $from === 'client',
        ];
        $msgs[] = $msg;
        $path = self::messagesPath($code);
        file_put_contents($path, json_encode($msgs, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $msg;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listByEmail(string $email): array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [];
        }
        $out = [];
        foreach (self::listAll() as $sum) {
            if (strtolower((string) ($sum['email'] ?? '')) !== $email) {
                continue;
            }
            $full = self::get((string) $sum['code']);
            if ($full) {
                $out[] = $full;
            }
        }
        return $out;
    }
}
