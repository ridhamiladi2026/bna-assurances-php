<?php
namespace App\Models;

use App\Core\Database;

final class Echeance
{
    public const STATUTS = [
        'PENDING'   => 'En attente',
        'PAID'      => 'Payée',
        'OVERDUE'   => 'En retard',
        'CANCELLED' => 'Annulée',
    ];

    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM echeance WHERE id = ?', [$id]);
    }

    /** Échéance enrichie du contrat et du client. */
    public static function findDetaillee(string $id): ?array
    {
        return Database::first(
            'SELECT e.*, c.numero_contrat, c.devise, c.mode_paiement,
                    cl.prenom, cl.nom, v.matricule,
                    COALESCE((SELECT SUM(p.montant) FROM paiement p WHERE p.echeance_id = e.id), 0) AS regle
               FROM echeance e
               JOIN contrat c  ON c.id  = e.contrat_id
               JOIN client cl  ON cl.id = c.client_id
               JOIN vehicule v ON v.id  = c.vehicule_id
              WHERE e.id = ?',
            [$id]
        );
    }

    /**
     * État de consultation de toutes les échéances, avec filtres sur le
     * statut et sur une date limite.
     */
    public static function paginer(
        string $recherche = '',
        string $statut = '',
        string $avant = '',
        int $page = 1,
        int $parPage = 20
    ): array {
        $conditions = [];
        $params     = [];

        if (trim($recherche) !== '') {
            $conditions[] = '(c.numero_contrat ILIKE ? OR cl.nom ILIKE ? OR cl.prenom ILIKE ?)';
            $motif = '%' . trim($recherche) . '%';
            array_push($params, $motif, $motif, $motif);
        }
        if ($statut !== '' && isset(self::STATUTS[$statut])) {
            $conditions[] = 'e.statut = ?';
            $params[]     = $statut;
        }
        if ($avant !== '' && strtotime($avant) !== false) {
            $conditions[] = 'e.date_echeance <= ?';
            $params[]     = date('Y-m-d', strtotime($avant));
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        $total = (int) Database::scalar(
            "SELECT COUNT(*)
               FROM echeance e
               JOIN contrat c ON c.id = e.contrat_id
               JOIN client cl ON cl.id = c.client_id
               {$where}",
            $params
        );
        $pages = max(1, (int) ceil($total / $parPage));
        $page  = max(1, min($page, $pages));

        $lignes = Database::all(
            "SELECT e.*, c.numero_contrat, c.id AS contrat_id, c.devise,
                    cl.prenom, cl.nom, v.matricule,
                    COALESCE((SELECT SUM(p.montant) FROM paiement p WHERE p.echeance_id = e.id), 0) AS regle
               FROM echeance e
               JOIN contrat c  ON c.id  = e.contrat_id
               JOIN client cl  ON cl.id = c.client_id
               JOIN vehicule v ON v.id  = c.vehicule_id
               {$where}
               ORDER BY e.date_echeance
               LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
            $params
        );

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Marque en retard les échéances échues et non réglées.
     * Exécuté à l'ouverture des listes, ce qui évite une tâche planifiée.
     */
    public static function marquerLesRetards(): int
    {
        $stmt = Database::run(
            "UPDATE echeance
                SET statut = 'OVERDUE', maj_le = now()
              WHERE statut = 'PENDING' AND date_echeance < CURRENT_DATE"
        );
        return $stmt->rowCount();
    }

    /** Prochaines échéances à venir, pour le tableau de bord. */
    public static function prochaines(int $limite = 6): array
    {
        return Database::all(
            "SELECT e.*, c.numero_contrat, c.id AS contrat_id, c.devise,
                    cl.prenom, cl.nom
               FROM echeance e
               JOIN contrat c ON c.id = e.contrat_id
               JOIN client cl ON cl.id = c.client_id
              WHERE e.statut IN ('PENDING', 'OVERDUE')
              ORDER BY e.date_echeance
              LIMIT {$limite}"
        );
    }
}
