<?php
namespace App\Models;

use App\Core\Database;
use App\Services\Echeancier;

final class Contrat
{
    public const STATUTS = [
        'DRAFT'      => 'Brouillon',
        'ACTIVE'     => 'Actif',
        'EXPIRED'    => 'Expiré',
        'TERMINATED' => 'Résilié',
    ];

    public const TYPES_ASSURANCE = [
        'THIRD_PARTY'    => 'Tiers (RC)',
        'ALL_RISK'       => 'Tous risques',
        'THEFT'          => 'Vol',
        'FIRE'           => 'Incendie',
        'GLASS_BREAKAGE' => 'Bris de glace',
        'OTHER'          => 'Autre',
    ];

    public const MODES_PAIEMENT = [
        'CASH'          => 'Espèces',
        'CHECK'         => 'Chèque',
        'BANK_TRANSFER' => 'Virement bancaire',
        'CREDIT_CARD'   => 'Carte bancaire',
    ];

    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM contrat WHERE id = ?', [$id]);
    }

    /** Contrat enrichi du client, du véhicule et de l'agent. */
    public static function findDetaille(string $id): ?array
    {
        return Database::first(
            'SELECT c.*,
                    cl.prenom, cl.nom, cl.cin, cl.telephone, cl.email AS client_email,
                    cl.score_manuel,
                    v.matricule, v.marque, v.modele, v.annee_fabrication,
                    v.type_immatriculation, v.type_carburant,
                    u.nom AS agent_nom
               FROM contrat c
               JOIN client   cl ON cl.id = c.client_id
               JOIN vehicule v  ON v.id  = c.vehicule_id
               LEFT JOIN utilisateur u ON u.id = c.agent_assigne_id
              WHERE c.id = ?',
            [$id]
        );
    }

    public static function paginer(string $recherche = '', string $statut = '', int $page = 1, int $parPage = 15): array
    {
        $conditions = [];
        $params     = [];

        if (trim($recherche) !== '') {
            $conditions[] = '(c.numero_contrat ILIKE ? OR cl.nom ILIKE ? OR cl.prenom ILIKE ?
                              OR cl.cin ILIKE ? OR v.matricule ILIKE ?)';
            $motif = '%' . trim($recherche) . '%';
            array_push($params, $motif, $motif, $motif, $motif, $motif);
        }
        if ($statut !== '' && isset(self::STATUTS[$statut])) {
            $conditions[] = 'c.statut = ?';
            $params[]     = $statut;
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        $total = (int) Database::scalar(
            "SELECT COUNT(*)
               FROM contrat c
               JOIN client cl   ON cl.id = c.client_id
               JOIN vehicule v  ON v.id  = c.vehicule_id
               {$where}",
            $params
        );
        $pages = max(1, (int) ceil($total / $parPage));
        $page  = max(1, min($page, $pages));

        $lignes = Database::all(
            "SELECT c.*, cl.prenom, cl.nom, cl.cin, v.matricule, v.marque
               FROM contrat c
               JOIN client cl   ON cl.id = c.client_id
               JOIN vehicule v  ON v.id  = c.vehicule_id
               {$where}
               ORDER BY c.cree_le DESC
               LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
            $params
        );

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Numéro affiché du contrat, de la forme CTR-2026-0007. */
    public static function prochainNumero(): string
    {
        $annee = date('Y');
        $dernier = Database::scalar(
            "SELECT numero_contrat FROM contrat
              WHERE numero_contrat LIKE ?
              ORDER BY numero_contrat DESC LIMIT 1",
            ["CTR-{$annee}-%"]
        );

        $suivant = 1;
        if ($dernier !== null && preg_match('/(\d+)$/', $dernier, $m)) {
            $suivant = (int) $m[1] + 1;
        }
        return sprintf('CTR-%s-%04d', $annee, $suivant);
    }

    /**
     * Enregistre un contrat, son échéancier et son premier versement.
     * L'ensemble est encadré par une transaction : un incident ne peut pas
     * laisser un contrat sans son échéancier.
     */
    public static function creer(array $data, array $echeances, ?string $acteurId): string
    {
        return Database::transaction(static function () use ($data, $echeances, $acteurId): string {
            $id     = Database::newId();
            $numero = self::prochainNumero();

            Database::run(
                'INSERT INTO contrat (id, numero_contrat, client_id, vehicule_id, compagnie,
                                      type_assurance, garanties, agent_assigne_id, statut,
                                      date_debut, date_fin, prime_totale, premier_versement,
                                      solde_restant, periodicite, mode_paiement,
                                      notes_internes, champs_personnalises, cree_par_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id,
                    $numero,
                    $data['client_id'],
                    $data['vehicule_id'],
                    $data['compagnie'] ?: 'BNA Assurances',
                    $data['type_assurance'] ?: null,
                    $data['garanties'] ?: null,
                    $data['agent_assigne_id'] ?: $acteurId,
                    $data['statut'] ?? 'ACTIVE',
                    $data['date_debut'] ?: null,
                    $data['date_fin'] ?: null,
                    $data['prime_totale'] !== '' ? (float) $data['prime_totale'] : null,
                    $data['premier_versement'] !== '' ? (float) $data['premier_versement'] : 0,
                    $data['solde_restant'],
                    $data['periodicite'] ?: null,
                    $data['mode_paiement'] ?: null,
                    $data['notes_internes'] ?: null,
                    isset($data['champs_personnalises']) ? json_encode($data['champs_personnalises'], JSON_UNESCAPED_UNICODE) : null,
                    $acteurId,
                ]
            );

            foreach ($echeances as $echeance) {
                Database::run(
                    'INSERT INTO echeance (id, contrat_id, numero_echeance, date_echeance, montant)
                     VALUES (?, ?, ?, ?, ?)',
                    [Database::newId(), $id, $echeance['numero'], $echeance['date'], $echeance['montant']]
                );
            }

            // Le premier versement est encaissé immédiatement, il est donc
            // enregistré comme un paiement à part entière.
            $premier = (float) ($data['premier_versement'] ?: 0);
            if ($premier > 0) {
                Database::run(
                    'INSERT INTO paiement (id, contrat_id, echeance_id, montant, mode, date_paiement, enregistre_par_id)
                     VALUES (?, ?, NULL, ?, ?, now(), ?)',
                    [Database::newId(), $id, $premier, $data['mode_paiement'] ?: 'CASH', $acteurId]
                );
            }

            JournalAudit::ecrire('CREATE', 'contrat', $id, "Contrat créé : {$numero}", $acteurId);
            return $id;
        });
    }

    public static function modifier(string $id, array $data, ?string $acteurId): void
    {
        Database::run(
            'UPDATE contrat
                SET compagnie = ?, type_assurance = ?, garanties = ?, statut = ?,
                    date_debut = ?, date_fin = ?, mode_paiement = ?,
                    notes_internes = ?, maj_le = now()
              WHERE id = ?',
            [
                $data['compagnie'] ?: 'BNA Assurances',
                $data['type_assurance'] ?: null,
                $data['garanties'] ?: null,
                $data['statut'],
                $data['date_debut'] ?: null,
                $data['date_fin'] ?: null,
                $data['mode_paiement'] ?: null,
                $data['notes_internes'] ?: null,
                $id,
            ]
        );

        JournalAudit::ecrire('UPDATE', 'contrat', $id, 'Contrat modifié', $acteurId);
    }

    /**
     * Réactive un contrat expiré en repoussant sa date de fin.
     * La nouvelle date est choisie par l'agent, soit par une durée
     * prédéfinie, soit au calendrier.
     */
    public static function reactiver(string $id, string $nouvelleFin, ?string $acteurId): void
    {
        Database::run(
            "UPDATE contrat
                SET statut = 'ACTIVE', date_fin = ?, maj_le = now()
              WHERE id = ?",
            [$nouvelleFin, $id]
        );

        JournalAudit::ecrire(
            'UPDATE',
            'contrat',
            $id,
            'Contrat réactivé jusqu\'au ' . date_fr($nouvelleFin),
            $acteurId
        );
    }

    /**
     * Passe à « expiré » tout contrat actif dont la date de fin est dépassée.
     * Appelé à l'affichage des listes, ce qui tient les statuts à jour sans
     * tâche planifiée.
     */
    public static function expirerLesEchus(): int
    {
        $stmt = Database::run(
            "UPDATE contrat
                SET statut = 'EXPIRED', maj_le = now()
              WHERE statut = 'ACTIVE' AND date_fin IS NOT NULL AND date_fin < CURRENT_DATE"
        );
        return $stmt->rowCount();
    }

    public static function echeances(string $contratId): array
    {
        return Database::all(
            'SELECT e.*,
                    COALESCE((SELECT SUM(p.montant) FROM paiement p WHERE p.echeance_id = e.id), 0) AS regle
               FROM echeance e
              WHERE e.contrat_id = ?
              ORDER BY e.numero_echeance',
            [$contratId]
        );
    }

    public static function paiements(string $contratId): array
    {
        return Database::all(
            'SELECT p.*, e.numero_echeance, u.nom AS agent
               FROM paiement p
               LEFT JOIN echeance e     ON e.id = p.echeance_id
               LEFT JOIN utilisateur u  ON u.id = p.enregistre_par_id
              WHERE p.contrat_id = ?
              ORDER BY p.date_paiement DESC',
            [$contratId]
        );
    }

    public static function sinistres(string $contratId): array
    {
        return Database::all(
            'SELECT * FROM sinistre WHERE contrat_id = ? ORDER BY date_incident DESC',
            [$contratId]
        );
    }

    /** Recalcule le solde restant à partir des paiements enregistrés. */
    public static function recalculerSolde(string $contratId): void
    {
        Database::run(
            'UPDATE contrat
                SET solde_restant = GREATEST(0, COALESCE(prime_totale, 0) -
                      COALESCE((SELECT SUM(montant) FROM paiement WHERE contrat_id = ?), 0)),
                    maj_le = now()
              WHERE id = ?',
            [$contratId, $contratId]
        );
    }

    public static function libelleDuree(?string $debut, ?string $fin): string
    {
        $mois = Echeancier::dureeEnMois($debut, $fin);
        if ($mois === null) {
            return '—';
        }
        return $mois % 12 === 0
            ? ($mois / 12) . ($mois === 12 ? ' an' : ' ans')
            : $mois . ' mois';
    }
}
