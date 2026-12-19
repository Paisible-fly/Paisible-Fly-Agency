<?php
/**
 * Pont WhatsApp pour les formulaires / crons bourse absents de ce dépôt partiel.
 *
 * À appeler depuis :
 * — formulaire-bourse.php (après score ≥ 50) → onBourseApproved
 * — PfBourseCronRunner::run (après chaque mail de rappel) → onPaymentReminderSent
 * — formulaires site (voyage, passeport, contact…) → onSiteFormSubmitted
 */
class PfWaFormBridge
{
    /**
     * @param array<string,mixed>|null $meta
     * @return array<string,mixed>
     */
    public static function onBourseApproved(string $dossier, $meta = null, $cfg = null): array
    {
        if (!is_file(__DIR__ . '/PfWaNotify.php')) {
            return ['ok' => false, 'error' => 'PfWaNotify manquant'];
        }
        require_once __DIR__ . '/PfWaNotify.php';
        return PfWaNotify::notifyBourseApproved($dossier, $meta, $cfg, false);
    }

    /**
     * @param array<string,mixed>|null $meta
     * @return array<string,mixed>
     */
    public static function onPaymentReminderSent(string $dossier, $meta = null, string $kind = 'payment', $cfg = null): array
    {
        if (!is_file(__DIR__ . '/PfWaNotify.php')) {
            return ['ok' => false, 'error' => 'PfWaNotify manquant'];
        }
        require_once __DIR__ . '/PfWaNotify.php';
        return PfWaNotify::notifyPaymentReminder($dossier, $meta, $kind, $cfg, false);
    }

    /**
     * Accusé WhatsApp (+ PDF) après soumission d’un formulaire site.
     *
     * @param array<string,mixed> $payload  telephone|phone, nom|name, code|dossier, …
     * @return array<string,mixed>
     */
    public static function onSiteFormSubmitted(
        string $formLabel,
        array $payload,
        string $pdfPath = '',
        $cfg = null
    ): array {
        if (!is_file(__DIR__ . '/PfWaNotify.php')) {
            return ['ok' => false, 'error' => 'PfWaNotify manquant'];
        }
        require_once __DIR__ . '/PfWaNotify.php';
        $phone = trim((string) ($payload['telephone'] ?? $payload['phone'] ?? $payload['whatsapp'] ?? ''));
        if ($phone === '' && !empty($payload['dial'])) {
            $phone = trim((string) $payload['dial']) . trim((string) ($payload['tel'] ?? ''));
        }
        $nom = trim((string) ($payload['nom_complet'] ?? $payload['nom'] ?? $payload['name'] ?? ''));
        if ($nom === '') {
            $nom = trim(implode(' ', array_filter([
                (string) ($payload['prenom'] ?? ''),
                (string) ($payload['nom'] ?? ''),
                (string) ($payload['postnom'] ?? ''),
            ])));
        }
        $code = trim((string) ($payload['code'] ?? $payload['dossier'] ?? $payload['ref'] ?? ''));
        return PfWaNotify::notifyFormAck(
            $phone,
            $formLabel,
            $code,
            $nom,
            $pdfPath,
            $cfg,
            strtolower(preg_replace('/\s+/', '-', $formLabel) ?? 'form') . '|' . $code . '|' . preg_replace('/\D+/', '', $phone)
        );
    }

    /**
     * Envoi PDF seul (après génération billet / attestation / reçu).
     *
     * @return array<string,mixed>
     */
    public static function sendPdf(string $phone, string $pdfPath, string $caption = '', $cfg = null): array
    {
        if (!is_file(__DIR__ . '/PfWaNotify.php')) {
            return ['ok' => false, 'error' => 'PfWaNotify manquant'];
        }
        require_once __DIR__ . '/PfWaNotify.php';
        return PfWaNotify::sendPdfToPhone($phone, $pdfPath, $caption, $cfg);
    }
}
