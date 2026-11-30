<?php
/**
 * Fonctions d'aide disponibles partout, notamment dans les vues.
 */

use App\Core\App;
use App\Core\Lang;
use App\Core\Session;

/** Échappement HTML — à utiliser pour toute donnée affichée. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Traduction d'un libellé. */
function __(string $key, array $replace = []): string
{
    return Lang::get($key, $replace);
}

function url(string $path = ''): string
{
    return App::url($path);
}

/** Champ caché contenant le jeton anti-CSRF. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Session::csrfToken()) . '">';
}

/** Valeur précédemment saisie, réaffichée après un refus de validation. */
function old(array $values, string $key, $default = '')
{
    return $values[$key] ?? $default;
}

/** 1 234,500 TND */
function money($amount, string $currency = 'TND'): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }
    return number_format((float) $amount, 3, ',', ' ') . ' ' . $currency;
}

function number_fr($value, int $decimals = 0): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    return number_format((float) $value, $decimals, ',', ' ');
}

/** 05/03/2026 */
function date_fr(?string $value): string
{
    if (empty($value)) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? '—' : date('d/m/Y', $ts);
}

/** 05/03/2026 à 14:32 — utilisé pour la date exacte d'un encaissement. */
function datetime_fr(?string $value): string
{
    if (empty($value)) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? '—' : date('d/m/Y \à H:i', $ts);
}

/** Valeur d'un champ date pour un <input type="date">. */
function date_input(?string $value): string
{
    if (empty($value)) {
        return '';
    }
    $ts = strtotime($value);
    return $ts === false ? '' : date('Y-m-d', $ts);
}

/** Nombre de jours entre deux dates (positif si $to est après $from). */
function days_between(string $from, string $to): int
{
    $a = new DateTimeImmutable(date('Y-m-d', strtotime($from)));
    $b = new DateTimeImmutable(date('Y-m-d', strtotime($to)));
    return (int) $a->diff($b)->format('%r%a');
}

/** Classe CSS de la pastille correspondant à un statut. */
function badge_class(string $status): string
{
    return match ($status) {
        'ACTIVE', 'PAID', 'APPROVED'        => 'badge badge-success',
        'DRAFT', 'PENDING', 'SUBMITTED'     => 'badge badge-muted',
        'EXPIRED', 'OVERDUE', 'UNDER_REVIEW' => 'badge badge-warning',
        'TERMINATED', 'CANCELLED', 'REJECTED' => 'badge badge-danger',
        default                              => 'badge badge-muted',
    };
}

/** Couleur de la pastille du score de fiabilité. */
function score_class(?int $score): string
{
    if ($score === null) {
        return 'badge badge-muted';
    }
    if ($score >= 80) return 'badge badge-success';
    if ($score >= 65) return 'badge badge-info';
    if ($score >= 50) return 'badge badge-warning';
    return 'badge badge-danger';
}

/** Marque un lien du menu comme actif. */
function nav_active(string $prefix): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($prefix === '/') {
        return $path === '/' ? ' active' : '';
    }
    return str_starts_with($path, $prefix) ? ' active' : '';
}
