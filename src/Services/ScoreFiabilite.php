<?php
namespace App\Services;

use App\Core\Database;

/**
 * Score de fiabilité de paiement d'un client, entre 0 et 100.
 *
 * Le principe : chaque échéance réglée dans les délais fait monter le score,
 * chaque retard et chaque impayé le font descendre. Le score n'est pas
 * stocké mais recalculé à partir de l'historique, ce qui évite toute
 * incohérence entre la note affichée et les paiements réellement enregistrés.
 *
 * Un score saisi manuellement par l'agent (client.score_manuel) remplace
 * entièrement la valeur calculée.
 */
final class ScoreFiabilite
{
    private const BASE = 60;

    /** Points gagnés par échéance réglée à temps. */
    private const BONUS_A_TEMPS = 6;

    /** Points perdus par échéance réglée en retard, selon l'ampleur du retard. */
    private const MALUS_RETARD_LEGER = 3;   // jusqu'à 15 jours
    private const MALUS_RETARD_LOURD = 7;   // au-delà

    /** Points perdus par échéance échue et toujours impayée. */
    private const MALUS_IMPAYE = 12;

    /**
     * @return array{score:int, categorie:string, recommandation:string,
     *               manuel:bool, a_temps:int, en_retard:int, impayees:int, total:int}
     */
    public static function pour(string $clientId, ?int $scoreManuel = null): array
    {
        $stats = self::statistiques($clientId);

        if ($scoreManuel !== null) {
            return self::habiller($scoreManuel, $stats, true);
        }

        // Sans aucune échéance échue, le client n'a pas encore d'historique :
        // on lui laisse le score de départ plutôt que de le pénaliser.
        if ($stats['total'] === 0) {
            return self::habiller(self::BASE, $stats, false);
        }

        $score = self::BASE
            + $stats['a_temps']         * self::BONUS_A_TEMPS
            - $stats['retard_leger']    * self::MALUS_RETARD_LEGER
            - $stats['retard_lourd']    * self::MALUS_RETARD_LOURD
            - $stats['impayees']        * self::MALUS_IMPAYE;

        return self::habiller(max(0, min(100, (int) round($score))), $stats, false);
    }

    /**
     * Compte, pour toutes les échéances échues du client, celles réglées à
     * temps, celles réglées en retard et celles restées impayées.
     */
    private static function statistiques(string $clientId): array
    {
        $rows = Database::all(
            "SELECT e.statut,
                    e.date_echeance,
                    (SELECT MAX(p.date_paiement) FROM paiement p WHERE p.echeance_id = e.id) AS regle_le
               FROM echeance e
               JOIN contrat c ON c.id = e.contrat_id
              WHERE c.client_id = ?
                AND e.statut <> 'CANCELLED'
                AND e.date_echeance <= CURRENT_DATE",
            [$clientId]
        );

        $s = ['a_temps' => 0, 'retard_leger' => 0, 'retard_lourd' => 0, 'impayees' => 0];

        foreach ($rows as $row) {
            if ($row['statut'] !== 'PAID' || empty($row['regle_le'])) {
                $s['impayees']++;
                continue;
            }
            $retard = days_between($row['date_echeance'], $row['regle_le']);
            if ($retard <= 0) {
                $s['a_temps']++;
            } elseif ($retard <= 15) {
                $s['retard_leger']++;
            } else {
                $s['retard_lourd']++;
            }
        }

        $s['en_retard'] = $s['retard_leger'] + $s['retard_lourd'];
        $s['total']     = count($rows);

        return $s;
    }

    private static function habiller(int $score, array $stats, bool $manuel): array
    {
        [$categorie, $recommandation] = match (true) {
            $score >= 85 => ['Excellent', 'Paiement échelonné accordé sans réserve.'],
            $score >= 70 => ['Bon',       'Paiement échelonné accordé.'],
            $score >= 55 => ['Moyen',     'Échelonnement possible avec un premier versement renforcé.'],
            $score >= 35 => ['Risqué',    'Premier versement élevé recommandé.'],
            default      => ['Très risqué', 'Paiement comptant recommandé.'],
        };

        return [
            'score'          => $score,
            'categorie'      => $categorie,
            'recommandation' => $recommandation,
            'manuel'         => $manuel,
            'a_temps'        => $stats['a_temps'],
            'en_retard'      => $stats['en_retard'],
            'impayees'       => $stats['impayees'],
            'total'          => $stats['total'],
        ];
    }

    /** Valeurs proposées dans la liste déroulante « Score du client ». */
    public static function optionsManuelles(): array
    {
        return [
            95 => '95 — Excellent',
            85 => '85 — Très bon',
            75 => '75 — Bon',
            65 => '65 — Correct',
            55 => '55 — Moyen',
            45 => '45 — Risqué',
            30 => '30 — Très risqué',
            15 => '15 — Défaillant',
        ];
    }
}
