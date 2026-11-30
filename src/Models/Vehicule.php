<?php
namespace App\Models;

use App\Core\Database;
use App\Services\ScoreFiabilite;

final class Vehicule
{
    /** Séries d'immatriculation tunisiennes. */
    public const TYPES_IMMATRICULATION = [
        'TU'      => 'Série normale (TU)',
        'RS'      => 'Régime suspensif (RS)',
        'MOTO'    => 'Moto',
        'TRAC'    => 'Tracteur',
        'PAT'     => 'Personnel administratif et technique',
        'CMD'     => 'Chef de mission diplomatique',
        'CD'      => 'Corps diplomatique',
        'MD'      => 'Mission diplomatique',
        'MC'      => 'Mission consulaire',
        'CC'      => 'Corps consulaire',
        'REM'     => 'Remorque',
        'AA'      => 'Appareil agricole',
        'ES'      => 'Engin spécial',
        'PE'      => "Propriété de l'État",
        'IT'      => 'Immatriculation temporaire',
        'FOREIGN' => 'Immatriculation étrangère',
    ];

    public const CARBURANTS = [
        'ESSENCE'  => 'Essence',
        'DIESEL'   => 'Diesel',
        'HYBRID'   => 'Hybride',
        'ELECTRIC' => 'Électrique',
        'GPL'      => 'GPL',
        'OTHER'    => 'Autre',
    ];

    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM vehicule WHERE id = ?', [$id]);
    }

    public static function findByMatricule(string $matricule): ?array
    {
        return Database::first('SELECT * FROM vehicule WHERE matricule = ?', [trim($matricule)]);
    }

    /**
     * Liste des véhicules telle qu'attendue à l'écran : le client
     * propriétaire, son score, l'année du véhicule, la date d'expiration du
     * contrat en cours et le contrat associé.
     */
    public static function paginer(string $recherche = '', int $page = 1, int $parPage = 15): array
    {
        $where  = '';
        $params = [];

        if (trim($recherche) !== '') {
            $where  = 'WHERE v.matricule ILIKE ? OR v.marque ILIKE ? OR cl.nom ILIKE ? OR cl.prenom ILIKE ?';
            $motif  = '%' . trim($recherche) . '%';
            $params = [$motif, $motif, $motif, $motif];
        }

        $total = (int) Database::scalar(
            "SELECT COUNT(*) FROM vehicule v JOIN client cl ON cl.id = v.client_id {$where}",
            $params
        );
        $pages = max(1, (int) ceil($total / $parPage));
        $page  = max(1, min($page, $pages));

        $lignes = Database::all(
            "SELECT v.id, v.matricule, v.marque, v.annee_fabrication,
                    cl.id AS client_id, cl.prenom, cl.nom, cl.score_manuel,
                    (SELECT MAX(c.date_fin) FROM contrat c
                      WHERE c.vehicule_id = v.id AND c.statut = 'ACTIVE') AS date_expiration,
                    (SELECT COUNT(*) FROM contrat c WHERE c.vehicule_id = v.id) AS nb_contrats
               FROM vehicule v
               JOIN client cl ON cl.id = v.client_id
               {$where}
               ORDER BY cl.nom, cl.prenom
               LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
            $params
        );

        foreach ($lignes as &$ligne) {
            $ligne['score'] = ScoreFiabilite::pour(
                $ligne['client_id'],
                $ligne['score_manuel'] !== null ? (int) $ligne['score_manuel'] : null
            );
            $ligne['contrats'] = Database::all(
                'SELECT id, numero_contrat, statut FROM contrat
                  WHERE vehicule_id = ? ORDER BY cree_le DESC LIMIT 3',
                [$ligne['id']]
            );
        }

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function parClient(string $clientId): array
    {
        return Database::all(
            'SELECT id, matricule, marque, modele, annee_fabrication
               FROM vehicule WHERE client_id = ? ORDER BY cree_le DESC',
            [$clientId]
        );
    }

    public static function creer(array $data, ?string $acteurId): string
    {
        $id = Database::newId();
        Database::run(
            'INSERT INTO vehicule (id, client_id, type_immatriculation, matricule,
                                   numero_carte_grise, marque, modele, annee_fabrication,
                                   type_carburant, valeur_estimee, champs_personnalises)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['client_id'],
                $data['type_immatriculation'] ?? 'TU',
                trim($data['matricule']),
                $data['numero_carte_grise'] ?: null,
                $data['marque'],
                $data['modele'] ?? null,
                (int) $data['annee_fabrication'],
                $data['type_carburant'] ?: null,
                $data['valeur_estimee'] !== '' && $data['valeur_estimee'] !== null ? (float) $data['valeur_estimee'] : null,
                isset($data['champs_personnalises']) ? json_encode($data['champs_personnalises'], JSON_UNESCAPED_UNICODE) : null,
            ]
        );

        JournalAudit::ecrire('CREATE', 'vehicule', $id, "Véhicule ajouté : {$data['matricule']}", $acteurId);
        return $id;
    }

    public static function modifier(string $id, array $data, ?string $acteurId): void
    {
        Database::run(
            'UPDATE vehicule
                SET type_immatriculation = ?, matricule = ?, numero_carte_grise = ?,
                    marque = ?, modele = ?, annee_fabrication = ?, type_carburant = ?,
                    valeur_estimee = ?, maj_le = now()
              WHERE id = ?',
            [
                $data['type_immatriculation'] ?? 'TU',
                trim($data['matricule']),
                $data['numero_carte_grise'] ?: null,
                $data['marque'],
                $data['modele'] ?: null,
                (int) $data['annee_fabrication'],
                $data['type_carburant'] ?: null,
                $data['valeur_estimee'] !== '' && $data['valeur_estimee'] !== null ? (float) $data['valeur_estimee'] : null,
                $id,
            ]
        );

        JournalAudit::ecrire('UPDATE', 'vehicule', $id, "Véhicule modifié : {$data['matricule']}", $acteurId);
    }

    public static function matriculeExiste(string $matricule, ?string $saufId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM vehicule WHERE matricule = ?';
        $params = [trim($matricule)];
        if ($saufId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $saufId;
        }
        return (int) Database::scalar($sql, $params) > 0;
    }

    public static function contrats(string $vehiculeId): array
    {
        return Database::all(
            'SELECT * FROM contrat WHERE vehicule_id = ? ORDER BY cree_le DESC',
            [$vehiculeId]
        );
    }
}
