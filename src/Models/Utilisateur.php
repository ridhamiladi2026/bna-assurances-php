<?php
namespace App\Models;

use App\Core\Database;

final class Utilisateur
{
    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM utilisateur WHERE id = ?', [$id]);
    }

    /** Recherche par adresse e-mail ou par nom d'utilisateur. */
    public static function findByIdentifier(string $identifiant): ?array
    {
        return Database::first(
            'SELECT * FROM utilisateur
              WHERE lower(email) = lower(?) OR lower(nom_utilisateur) = lower(?)
              LIMIT 1',
            [$identifiant, $identifiant]
        );
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::first('SELECT * FROM utilisateur WHERE lower(email) = lower(?)', [$email]);
    }

    public static function all(): array
    {
        return Database::all('SELECT * FROM utilisateur ORDER BY nom');
    }

    public static function emailExiste(string $email, ?string $saufId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM utilisateur WHERE lower(email) = lower(?)';
        $params = [$email];
        if ($saufId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $saufId;
        }
        return (int) Database::scalar($sql, $params) > 0;
    }

    public static function nomUtilisateurExiste(string $nomUtilisateur, ?string $saufId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM utilisateur WHERE lower(nom_utilisateur) = lower(?)';
        $params = [$nomUtilisateur];
        if ($saufId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $saufId;
        }
        return (int) Database::scalar($sql, $params) > 0;
    }

    public static function creer(array $data): string
    {
        $id = Database::newId();
        Database::run(
            'INSERT INTO utilisateur (id, nom, email, nom_utilisateur, mot_de_passe, role, telephone)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['nom'],
                $data['email'],
                $data['nom_utilisateur'],
                password_hash($data['mot_de_passe'], PASSWORD_DEFAULT),
                $data['role'] ?? 'AGENT',
                $data['telephone'] ?? null,
            ]
        );
        return $id;
    }

    public static function majProfil(string $id, array $data): void
    {
        Database::run(
            'UPDATE utilisateur
                SET nom = ?, email = ?, telephone = ?, bio = ?, maj_le = now()
              WHERE id = ?',
            [$data['nom'], $data['email'], $data['telephone'] ?? null, $data['bio'] ?? null, $id]
        );
    }

    public static function majPhoto(string $id, string $chemin): void
    {
        Database::run('UPDATE utilisateur SET image = ?, maj_le = now() WHERE id = ?', [$chemin, $id]);
    }

    public static function majRole(string $id, string $role): void
    {
        Database::run('UPDATE utilisateur SET role = ?, maj_le = now() WHERE id = ?', [$role, $id]);
    }

    public static function majMotDePasse(string $id, string $motDePasse): void
    {
        Database::run(
            'UPDATE utilisateur SET mot_de_passe = ?, maj_le = now() WHERE id = ?',
            [password_hash($motDePasse, PASSWORD_DEFAULT), $id]
        );
        // Toute mémorisation en cours est invalidée après un changement de mot de passe.
        Database::run('DELETE FROM jeton_memorisation WHERE utilisateur_id = ?', [$id]);
    }

    /** Nombre de contrats établis par chaque agent. */
    public static function statistiques(): array
    {
        $rows = Database::all(
            'SELECT cree_par_id AS id, COUNT(*) AS total
               FROM contrat WHERE cree_par_id IS NOT NULL GROUP BY cree_par_id'
        );
        $stats = [];
        foreach ($rows as $row) {
            $stats[$row['id']] = (int) $row['total'];
        }
        return $stats;
    }
}
