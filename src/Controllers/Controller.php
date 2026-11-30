<?php
namespace App\Controllers;

use App\Core\Response;
use App\Core\Session;
use App\Core\View;

/** Comportements partagés par tous les contrôleurs. */
abstract class Controller
{
    protected function render(string $view, array $data = [], string $layout = 'app'): void
    {
        $data['old']    ??= Session::oldInput();
        $data['errors'] ??= Session::takeErrors();
        View::render($view, $data, $layout);
    }

    /** Vérifie le jeton anti-CSRF de tout formulaire envoyé en POST. */
    protected function verifierCsrf(): void
    {
        if (!Session::checkCsrf($_POST['_csrf'] ?? null)) {
            Session::flash('error', 'Session expirée, veuillez réessayer.');
            Response::back();
        }
    }

    /** Renvoie vers le formulaire en conservant les saisies et les erreurs. */
    protected function echecValidation(array $errors, string $retour): void
    {
        Session::flashErrors($errors);
        Session::flashInput($_POST);
        Session::flash('error', 'Le formulaire contient des erreurs.');
        Response::redirect($retour);
    }

    protected function input(string $key, $default = '')
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($value) ? trim($value) : $value;
    }

    protected function query(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    protected function page(): int
    {
        return max(1, (int) ($_GET['page'] ?? 1));
    }
}
