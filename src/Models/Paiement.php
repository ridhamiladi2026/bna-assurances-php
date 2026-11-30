<?php
namespace App\Models;

use App\Core\Database;

/**
 * Encaissements.
 *
 * Un versement s'impute d'abord sur l'échéance visée ; si le montant dépasse
 * ce qui restait dû, l'excédent est reporté automatiquement sur les échéances
 * suivantes. Le statut des échéances est ensuite recalculé à partir des
 * paiements réellement enregistrés, de sorte qu'une erreur de saisie se
 * corrige simplement en supprimant le paiement fautif.
 */
final class Paiement
{
    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM paiement WHERE id = ?', [$id]);
    }

    /** Ce qui reste dû sur une échéance. */
    public static function resteAPayer(string $echeanceId): float
    {
        $row = Database::first(
            'SELECT e.montant,
                    COALESCE((SELECT SUM(p.montant) FROM paiement p WHERE p.echeance_id = e.id), 0) AS regle
               FROM echeance e WHERE e.id = ?',
            [$echeanceId]
        );
        if ($row === null) {
            return 0.0;
        }
        return round(max(0, (float) $row['montant'] - (float) $row['regle']), 3);
    }

    /**
     * Décrit l'effet d'un versement avant de le valider : quelle part solde
     * l'échéance visée, et comment l'excédent se répartit sur les suivantes.
     */
    public static function simuler(string $echeanceId, float $montant): array
    {
        $echeance = Database::first('SELECT * FROM echeance WHERE id = ?', [$echeanceId]);
        if ($echeance === null) {
            throw new \RuntimeException('Échéance introuvable.');
        }

        $reste      = self::resteAPayer($echeanceId);
        $surCeleCi  = min($montant, $reste);
        $excedent   = round($montant - $surCeleCi, 3);
        $repartition = [];

        if ($excedent > 0.0009) {
            $suivantes = Database::all(
                "SELECT e.id, e.numero_echeance, e.montant,
                        COALESCE((SELECT SUM(p.montant) FROM paiement p WHERE p.echeance_id = e.id), 0) AS regle
                   FROM echeance e
                  WHERE e.contrat_id = ?
                    AND e.numero_echeance > ?
                    AND e.statut IN ('PENDING', 'OVERDUE')
                  ORDER BY e.numero_echeance",
                [$echeance['contrat_id'], $echeance['numero_echeance']]
            );

            $restant = $excedent;
            foreach ($suivantes as $suivante) {
                if ($restant <= 0.0009) {
                    break;
                }
                $du       = round((float) $suivante['montant'] - (float) $suivante['regle'], 3);
                $applique = min($restant, $du);
                if ($applique <= 0.0009) {
                    continue;
                }
                $repartition[] = [
                    'echeance_id' => $suivante['id'],
                    'numero'      => (int) $suivante['numero_echeance'],
                    'montant'     => $applique,
                    'solde'       => $applique >= $du - 0.0009,
                ];
                $restant = round($restant - $applique, 3);
            }
            $excedent = $restant; // ce qui ne se place sur aucune échéance
        }

        return [
            'echeance'    => $echeance,
            'reste_avant' => $reste,
            'sur_celle_ci' => $surCeleCi,
            'solde_echeance' => $surCeleCi >= $reste - 0.0009,
            'repartition' => $repartition,
            'non_affecte' => max(0, $excedent),
        ];
    }

    /**
     * Enregistre l'encaissement. La date et l'heure exactes du règlement
     * sont conservées telles que saisies par l'agent.
     */
    public static function enregistrer(
        string $echeanceId,
        float $montant,
        string $mode,
        string $dateHeure,
        ?string $acteurId
    ): void {
        $plan = self::simuler($echeanceId, $montant);

        Database::transaction(static function () use ($plan, $echeanceId, $montant, $mode, $dateHeure, $acteurId): void {
            $contratId = $plan['echeance']['contrat_id'];

            if ($plan['sur_celle_ci'] > 0.0009) {
                self::inserer($contratId, $echeanceId, $plan['sur_celle_ci'], $mode, $dateHeure, $acteurId);
            }

            foreach ($plan['repartition'] as $part) {
                self::inserer($contratId, $part['echeance_id'], $part['montant'], $mode, $dateHeure, $acteurId);
            }

            // Un reliquat ne correspondant à aucune échéance reste rattaché
            // au contrat : il diminue malgré tout le solde dû.
            if ($plan['non_affecte'] > 0.0009) {
                self::inserer($contratId, null, $plan['non_affecte'], $mode, $dateHeure, $acteurId);
            }

            self::rafraichirEcheances($contratId);
            Contrat::recalculerSolde($contratId);

            JournalAudit::ecrire(
                'CREATE',
                'paiement',
                $contratId,
                sprintf('Paiement de %s encaissé le %s', money($montant), datetime_fr($dateHeure)),
                $acteurId
            );
        });
    }

    private static function inserer(
        string $contratId,
        ?string $echeanceId,
        float $montant,
        string $mode,
        string $dateHeure,
        ?string $acteurId
    ): void {
        Database::run(
            'INSERT INTO paiement (id, contrat_id, echeance_id, montant, mode, date_paiement, enregistre_par_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [Database::newId(), $contratId, $echeanceId, $montant, $mode, $dateHeure, $acteurId]
        );
    }

    /** Supprime un paiement et remet les statuts en cohérence. */
    public static function supprimer(string $id, ?string $acteurId): void
    {
        $paiement = self::find($id);
        if ($paiement === null) {
            return;
        }

        Database::transaction(static function () use ($paiement, $id, $acteurId): void {
            Database::run('DELETE FROM paiement WHERE id = ?', [$id]);
            self::rafraichirEcheances($paiement['contrat_id']);
            Contrat::recalculerSolde($paiement['contrat_id']);

            JournalAudit::ecrire(
                'DELETE',
                'paiement',
                $paiement['contrat_id'],
                sprintf('Paiement de %s supprimé', money($paiement['montant'])),
                $acteurId
            );
        });
    }

    /**
     * Recalcule le statut de chaque échéance d'un contrat : payée si elle est
     * entièrement réglée, en retard si sa date est passée, en attente sinon.
     * Les échéances annulées ne sont pas touchées.
     */
    public static function rafraichirEcheances(string $contratId): void
    {
        Database::run(
            "UPDATE echeance e
                SET statut = CASE
                        WHEN regle.total >= e.montant - 0.0009 THEN 'PAID'
                        WHEN e.date_echeance < CURRENT_DATE     THEN 'OVERDUE'
                        ELSE 'PENDING'
                    END,
                    date_paiement = CASE
                        WHEN regle.total >= e.montant - 0.0009 THEN regle.dernier
                        ELSE NULL
                    END,
                    maj_le = now()
               FROM (
                    SELECT e2.id,
                           COALESCE(SUM(p.montant), 0) AS total,
                           MAX(p.date_paiement)        AS dernier
                      FROM echeance e2
                      LEFT JOIN paiement p ON p.echeance_id = e2.id
                     WHERE e2.contrat_id = ?
                     GROUP BY e2.id
               ) AS regle
              WHERE e.id = regle.id
                AND e.contrat_id = ?
                AND e.statut <> 'CANCELLED'",
            [$contratId, $contratId]
        );
    }

    /** Contrats présentant encore un solde, pour la page des encaissements. */
    public static function contratsAvecSolde(string $recherche = ''): array
    {
        $where  = "WHERE c.statut IN ('ACTIVE', 'EXPIRED')";
        $params = [];

        if (trim($recherche) !== '') {
            $where .= ' AND (c.numero_contrat ILIKE ? OR cl.nom ILIKE ? OR cl.prenom ILIKE ? OR cl.cin ILIKE ?)';
            $motif  = '%' . trim($recherche) . '%';
            array_push($params, $motif, $motif, $motif, $motif);
        }

        return Database::all(
            "SELECT c.id, c.numero_contrat, c.prime_totale, c.devise,
                    cl.prenom, cl.nom, cl.cin, v.matricule,
                    COALESCE((SELECT SUM(p.montant) FROM paiement p WHERE p.contrat_id = c.id), 0) AS total_verse,
                    (SELECT COUNT(*) FROM echeance e
                      WHERE e.contrat_id = c.id AND e.statut IN ('PENDING','OVERDUE')) AS echeances_dues,
                    (SELECT COUNT(*) FROM echeance e
                      WHERE e.contrat_id = c.id AND e.statut = 'OVERDUE') AS echeances_retard
               FROM contrat c
               JOIN client cl  ON cl.id = c.client_id
               JOIN vehicule v ON v.id  = c.vehicule_id
               {$where}
               ORDER BY echeances_retard DESC, c.cree_le DESC",
            $params
        );
    }
}
