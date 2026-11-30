<?php
namespace App\Services;

use App\Core\App;

/**
 * Envoi des courriers électroniques via l'API Resend.
 *
 * Sans clé API configurée, le message est écrit dans storage/logs/mail.log :
 * le lien de réinitialisation reste ainsi consultable en développement.
 */
final class Mailer
{
    public static function envoyer(string $destinataire, string $sujet, string $html): bool
    {
        $cle = App::config('mail', 'resend_api_key');

        if (empty($cle)) {
            self::journaliser($destinataire, $sujet, $html, 'AUCUNE CLÉ API — message non envoyé');
            return false;
        }

        $payload = json_encode([
            'from'    => App::config('mail', 'from'),
            'to'      => [$destinataire],
            'subject' => $sujet,
            'html'    => $html,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $cle,
                'Content-Type: application/json',
            ],
        ]);

        $reponse = curl_exec($ch);
        $status  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $ok = $status >= 200 && $status < 300;
        self::journaliser($destinataire, $sujet, $html, $ok ? "envoyé ({$status})" : "échec ({$status}) {$reponse}");

        return $ok;
    }

    private static function journaliser(string $destinataire, string $sujet, string $html, string $resultat): void
    {
        $dossier = App::root() . '/storage/logs';
        if (!is_dir($dossier)) {
            @mkdir($dossier, 0777, true);
        }

        $ligne = sprintf(
            "[%s] %s | à: %s | sujet: %s\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $resultat,
            $destinataire,
            $sujet,
            strip_tags(str_replace(['<br>', '</p>'], "\n", $html)),
            str_repeat('-', 70)
        );

        @file_put_contents($dossier . '/mail.log', $ligne, FILE_APPEND);
    }

    /** Corps du courrier de réinitialisation du mot de passe. */
    public static function gabaritReinitialisation(string $nom, string $lien, int $heures): string
    {
        return '<div style="font-family:Arial,sans-serif;font-size:15px;color:#1a1a1a">'
            . '<h2 style="color:#1F3864">Réinitialisation de votre mot de passe</h2>'
            . '<p>Bonjour ' . e($nom) . ',</p>'
            . '<p>Vous avez demandé à définir un nouveau mot de passe pour votre compte '
            . 'BNA Assurances. Cliquez sur le bouton ci-dessous :</p>'
            . '<p style="margin:24px 0"><a href="' . e($lien) . '" '
            . 'style="background:#5750F1;color:#fff;padding:12px 22px;border-radius:6px;'
            . 'text-decoration:none;display:inline-block">Choisir un nouveau mot de passe</a></p>'
            . '<p>Ce lien est valable ' . $heures . ' heure(s) et ne peut être utilisé qu\'une seule fois.</p>'
            . '<p style="color:#666;font-size:13px">Si vous n\'êtes pas à l\'origine de cette demande, '
            . 'vous pouvez ignorer ce message : votre mot de passe restera inchangé.</p>'
            . '</div>';
    }
}
