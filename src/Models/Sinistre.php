<?php
namespace App\Models;

use App\Core\Database;

final class Sinistre
{
    public const STATUTS = [
        'SUBMITTED'    => 'Déclaré',
        'UNDER_REVIEW' => 'En cours d\'examen',
        'APPROVED'     => 'Approuvé',
        'REJECTED'     => 'Rejeté',
        'PAID'         => 'Indemnisé',
    ];

    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM sinistre WHERE id = ?', [$id]);
    }

    public static function paginer(string $recherche = '', string $statut = '', int $page = 1, int $parPage = 15): array
    {
        $conditions = [];
        $params     = [];

        if (trim($recherche) !== '') {
            $conditions[] = '(s.numero_sinistre ILIKE ? OR c.numero_contrat ILIKE ? OR cl.nom ILIKE ?)';
            $motif = '%' . trim($recherche) . '%';
            array_push($params, $motif, $motif, $motif);
        }
        if ($statut !== '' && isset(self::STATUTS[$statut])) {
            $conditions[] = 's.statut = ?';
            $params[]     = $statut;
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        $total = (int) Database::scalar(
            "SELECT COUNT(*) FROM sinistre s
               JOIN contrat c ON c.id = s.contrat_id
               JOIN client cl ON cl.id = c.client_id
               {$where}",
            $params
        );
        $pages = max(1, (int) ceil($total / $parPage));
        $page  = max(1, min($page, $pages));

        $lignes = Database::all(
            "SELECT s.*, c.numero_contrat, c.id AS contrat_id, cl.prenom, cl.nom, v.matricule
               FROM sinistre s
               JOIN contrat c  ON c.id  = s.contrat_id
               JOIN client cl  ON cl.id = c.client_id
               JOIN vehicule v ON v.id  = c.vehicule_id
               {$where}
               ORDER BY s.date_incident DESC
               LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
            $params
        );

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function prochainNumero(): string
    {
        $annee   = date('Y');
        $dernier = Database::scalar(
            'SELECT numero_sinistre FROM sinistre WHERE numero_sinistre LIKE ?
              ORDER BY numero_sinistre DESC LIMIT 1',
            ["SIN-{$annee}-%"]
        );

        $suivant = 1;
        if ($dernier !== null && preg_match('/(\d+)$/', $dernier, $m)) {
            $suivant = (int) $m[1] + 1;
        }
        return sprintf('SIN-%s-%04d', $annee, $suivant);
    }

    public static function creer(array $data, ?string $acteurId): string
    {
        $id     = Database::newId();
        $numero = self::prochainNumero();

        Database::run(
            'INSERT INTO sinistre (id, numero_sinistre, contrat_id, date_incident,
                                   description, montant_reclame, cree_par_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $numero,
                $data['contrat_id'],
                $data['date_incident'],
                $data['description'],
                (float) $data['montant_reclame'],
                $acteurId,
            ]
        );

        JournalAudit::ecrire('CREATE', 'sinistre', $id, "Sinistre déclaré : {$numero}", $acteurId);
        return $id;
    }

    public static function changerStatut(string $id, string $statut, ?float $montantApprouve, ?string $acteurId): void
    {
        Database::run(
            'UPDATE sinistre SET statut = ?, montant_approuve = ?, maj_le = now() WHERE id = ?',
            [$statut, $montantApprouve, $id]
        );

        JournalAudit::ecrire(
            'UPDATE',
            'sinistre',
            $id,
            'Sinistre : statut passé à « ' . (self::STATUTS[$statut] ?? $statut) . ' »',
            $acteurId
        );
    }
}
