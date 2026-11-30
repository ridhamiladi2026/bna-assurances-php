<?php
namespace App\Core;

final class Response
{
    public static function redirect(string $path): void
    {
        header('Location: ' . (str_starts_with($path, 'http') ? $path : App::url($path)));
        exit;
    }

    public static function back(string $fallback = '/'): void
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        self::redirect($ref !== '' ? $ref : $fallback);
    }

    public static function json($data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function notFound(): void
    {
        http_response_code(404);
        View::render('errors/404', ['title' => 'Page introuvable'], 'auth');
        exit;
    }

    public static function forbidden(): void
    {
        http_response_code(403);
        View::render('errors/403', ['title' => 'Accès refusé'], 'auth');
        exit;
    }
}
