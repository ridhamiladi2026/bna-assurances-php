<?php
namespace App\Models;

use App\Core\Database;
use App\Services\ScoreFiabilite;

final class Client
{
    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM client WHERE id = ?', [$id]);
    }

    public static function findByCin(string $cin): ?array
    {
        return Database::first('SELECT * FROM client WHERE cin = ?', [trim($cin)]);
    }

    /** Liste paginée, avec recherche sur le nom, le prénom, le CIN ou le téléphone. */
    public static function paginer(string $recherche = '', int $page = 1, int $parPage = 15): array
    {
        $where  = '';
        $params = [];

        if (trim($recherche) !== '') {
            $where = "WHERE c.prenom ILIKE ? OR c.nom ILIKE ? OR c.cin ILIKE ? OR c.telephone ILIKE ?";
            $motif = '%' . trim($recherche) . '%';
            $params = [$motif, $motif, $motif, $motif];
        }

        $total = (int) Database::scalar("SELECT COUNT(*) FROM client c {$where}", $params);
        $pages = max(1, (int) ceil($total / $parPage));
        $page  = max(1, min($page, $pages));

        $lignes = Database::all(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM contrat ct WHERE ct.client_id = c.id)  AS nb_contrats,
                    (SELECT COUNT(*) FROM vehicule v WHERE v.client_id = c.id)   AS nb_vehicules
               FROM client c
               {$where}
               ORDER BY c.nom, c.prenom
               LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
            $params
        );

        foreach ($lignes as &$ligne) {
            $ligne['score'] = ScoreFiabilite::pour(
                $ligne['id'],
                $ligne['score_manuel'] !== null ? (int) $ligne['score_manuel'] : null
            );
        }

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Tous les clients, pour les listes déroulantes. */
    public static function pourSelection(): array
    {
        return Database::all('SELECT id, prenom, nom, cin, telephone FROM client ORDER BY nom, prenom');
    }

    public static function creer(array $data, ?string $acteurId): string
    {
        $id = Database::newId();
        Database::run(
            'INSERT INTO client (id, prenom, nom, cin, date_naissance, telephone,
                                 telephone_secondaire, email, adresse, ville, code_postal,
                                 score_manuel, champs_personnalises, cree_par_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['prenom'],
                $data['nom'],
                $data['cin'],
                $data['date_naissance'] ?: null,
                $data['telephone'],
                $data['telephone_secondaire'] ?: null,
                $data['email'] ?: null,
                $data['adresse'] ?: null,
                $data['ville'] ?: null,
                $data['code_postal'] ?: null,
                $data['score_manuel'] !== null && $data['score_manuel'] !== '' ? (int) $data['score_manuel'] : null,
                isset($data['champs_personnalises']) ? json_encode($data['champs_personnalises'], JSON_UNESCAPED_UNICODE) : null,
                $acteurId,
            ]
        );

        JournalAudit::ecrire('CREATE', 'client', $id, "Client créé : {$data['prenom']} {$data['nom']}", $acteurId);
        return $id;
    }

    public static function modifier(string $id, array $data, ?string $acteurId): void
    {
        Database::run(
            'UPDATE client
                SET prenom = ?, nom = ?, cin = ?, date_naissance = ?, telephone = ?,
                    telephone_secondaire = ?, email = ?, adresse = ?, ville = ?,
                    code_postal = ?, score_manuel = ?, maj_le = now()
              WHERE id = ?',
            [
                $data['prenom'],
                $data['nom'],
                $data['cin'],
                $data['date_naissance'] ?: null,
                $data['telephone'],
                $data['telephone_secondaire'] ?: null,
                $data['email'] ?: null,
                $data['adresse'] ?: null,
                $data['ville'] ?: null,
                $data['code_postal'] ?: null,
                $data['score_manuel'] !== null && $data['score_manuel'] !== '' ? (int) $data['score_manuel'] : null,
                $id,
            ]
        );

        JournalAudit::ecrire('UPDATE', 'client', $id, "Client modifié : {$data['prenom']} {$data['nom']}", $acteurId);
    }

    /** Fixe ou efface le score manuel. */
    public static function definirScoreManuel(string $id, ?int $score, ?string $acteurId): void
    {
        Database::run('UPDATE client SET score_manuel = ?, maj_le = now() WHERE id = ?', [$score, $id]);

        JournalAudit::ecrire(
            'UPDATE',
            'client',
            $id,
            $score === null ? 'Score remis en calcul automatique' : "Score fixé manuellement à {$score}",
            $acteurId
        );
    }

    public static function cinExiste(string $cin, ?string $saufId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM client WHERE cin = ?';
        $params = [trim($cin)];
        if ($saufId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $saufId;
        }
        return (int) Database::scalar($sql, $params) > 0;
    }

    public static function vehicules(string $clientId): array
    {
        return Database::all('SELECT * FROM vehicule WHERE client_id = ? ORDER BY cree_le DESC', [$clientId]);
    }

    public static function contrats(string $clientId): array
    {
        return Database::all(
            'SELECT c.*, v.matricule, v.marque
               FROM contrat c
               JOIN vehicule v ON v.id = c.vehicule_id
              WHERE c.client_id = ?
              ORDER BY c.cree_le DESC',
            [$clientId]
        );
    }
}
