<?php
namespace App\Services;

use App\Core\Database;

/**
 * Résiliation anticipée d'un contrat et calcul du remboursement.
 *
 * Lorsqu'un client vend son véhicule, le contrat s'arrête avant son terme.
 * Le remboursement correspond à la part non consommée de ce que le client a
 * réellement versé, au prorata des jours de couverture restants :
 *
 *     remboursement = total versé × (jours restants / jours de couverture)
 *
 * Les indemnités déjà réglées au titre d'un sinistre sont calculées et
 * affichées à titre indicatif : l'agent reste libre d'ajuster le montant
 * proposé avant de valider.
 */
final class Remboursement
{
    /**
     * Simule la résiliation sans rien écrire.
     *
     * @return array{total_verse:float, jours_total:int, jours_restants:int,
     *               jours_consommes:int, remboursement:float,
     *               indemnites_versees:float, echeances_a_annuler:int,
     *               proportion:float}
     */
    public static function simuler(string $contratId, string $dateResiliation): array
    {
        $contrat = Database::first('SELECT * FROM contrat WHERE id = ?', [$contratId]);
        if ($contrat === null) {
            throw new \RuntimeException('Contrat introuvable.');
        }

        $totalVerse = (float) Database::scalar(
            'SELECT COALESCE(SUM(montant), 0) FROM paiement WHERE contrat_id = ?',
            [$contratId]
        );

        $indemnites = (float) Database::scalar(
            "SELECT COALESCE(SUM(montant_approuve), 0)
               FROM sinistre WHERE contrat_id = ? AND statut = 'PAID'",
            [$contratId]
        );

        $aAnnuler = (int) Database::scalar(
            "SELECT COUNT(*) FROM echeance
              WHERE contrat_id = ? AND statut IN ('PENDING', 'OVERDUE')",
            [$contratId]
        );

        $debut = $contrat['date_debut'] ?? null;
        $fin   = $contrat['date_fin'] ?? null;

        // Sans période de couverture connue, aucun prorata n'est calculable.
        if (empty($debut) || empty($fin)) {
            return [
                'total_verse'        => $totalVerse,
                'jours_total'        => 0,
                'jours_restants'     => 0,
                'jours_consommes'    => 0,
                'proportion'         => 0.0,
                'remboursement'      => 0.0,
                'indemnites_versees' => $indemnites,
                'echeances_a_annuler' => $aAnnuler,
            ];
        }

        // La date de fin est incluse dans la couverture, d'où le +1 jour.
        $joursTotal = max(1, days_between($debut, $fin) + 1);

        $resiliation    = date('Y-m-d', strtotime($dateResiliation));
        $joursConsommes = min($joursTotal, max(0, days_between($debut, $resiliation)));
        $joursRestants  = max(0, $joursTotal - $joursConsommes);

        $proportion    = $joursRestants / $joursTotal;
        $remboursement = round($totalVerse * $proportion, 3);

        return [
            'total_verse'         => $totalVerse,
            'jours_total'         => $joursTotal,
            'jours_restants'      => $joursRestants,
            'jours_consommes'     => $joursConsommes,
            'proportion'          => $proportion,
            'remboursement'       => $remboursement,
            'indemnites_versees'  => $indemnites,
            'echeances_a_annuler' => $aAnnuler,
        ];
    }

    /**
     * Résilie le contrat. L'ensemble est encadré par une transaction pour
     * qu'un incident ne laisse jamais un contrat résilié dont les échéances
     * seraient restées exigibles.
     */
    public static function resilier(
        string $contratId,
        string $dateResiliation,
        ?string $motif,
        float $montantRembourse,
        ?string $acteurId
    ): void {
        Database::transaction(static function () use (
            $contratId, $dateResiliation, $motif, $montantRembourse, $acteurId
        ): void {
            // Les échéances non réglées ne sont plus dues.
            Database::run(
                "UPDATE echeance
                    SET statut = 'CANCELLED', maj_le = now()
                  WHERE contrat_id = ? AND statut IN ('PENDING', 'OVERDUE')",
                [$contratId]
            );

            Database::run(
                "UPDATE contrat
                    SET statut                = 'TERMINATED',
                        date_resiliation      = ?,
                        motif_resiliation     = ?,
                        montant_remboursement = ?,
                        date_fin              = LEAST(date_fin, ?::date),
                        solde_restant         = 0,
                        maj_le                = now()
                  WHERE id = ?",
                [$dateResiliation, $motif, $montantRembourse, date('Y-m-d', strtotime($dateResiliation)), $contratId]
            );

            \App\Models\JournalAudit::ecrire(
                'UPDATE',
                'contrat',
                $contratId,
                sprintf('Contrat résilié — remboursement de %s', money($montantRembourse)),
                $acteurId
            );
        });
    }
}
