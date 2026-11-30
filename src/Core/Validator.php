<?php
namespace App\Core;

/**
 * Validation des données reçues.
 *
 * Toute donnée envoyée par un formulaire est contrôlée ici avant d'atteindre
 * la base : types attendus, champs obligatoires, bornes des valeurs.
 */
final class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function make(array $data): self
    {
        return new self($data);
    }

    /** Règles séparées par « | », ex. 'required|max:80'. */
    public function rules(array $rules, array $labels = []): self
    {
        foreach ($rules as $field => $ruleString) {
            $label = $labels[$field] ?? $field;
            $value = $this->data[$field] ?? null;

            foreach (explode('|', $ruleString) as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $this->apply($field, $label, $value, $name, $param);
            }
        }
        return $this;
    }

    private function apply(string $field, string $label, $value, string $rule, ?string $param): void
    {
        $isEmpty = $value === null || $value === '' || (is_array($value) && $value === []);

        // Les autres règles ne s'appliquent pas à un champ facultatif vide.
        if ($rule !== 'required' && $isEmpty) {
            return;
        }

        switch ($rule) {
            case 'required':
                if ($isEmpty) {
                    $this->fail($field, "Le champ « {$label} » est obligatoire.");
                }
                break;

            case 'email':
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->fail($field, "« {$label} » doit être une adresse e-mail valide.");
                }
                break;

            case 'numeric':
                if (!is_numeric($value)) {
                    $this->fail($field, "« {$label} » doit être un nombre.");
                }
                break;

            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->fail($field, "« {$label} » doit être un nombre entier.");
                }
                break;

            case 'min':
                if (is_numeric($value)) {
                    if ((float) $value < (float) $param) {
                        $this->fail($field, "« {$label} » doit être supérieur ou égal à {$param}.");
                    }
                } elseif (strlen((string) $value) < (int) $param) {
                    $this->fail($field, "« {$label} » doit comporter au moins {$param} caractères.");
                }
                break;

            case 'max':
                if (is_numeric($value)) {
                    if ((float) $value > (float) $param) {
                        $this->fail($field, "« {$label} » doit être inférieur ou égal à {$param}.");
                    }
                } elseif (strlen((string) $value) > (int) $param) {
                    $this->fail($field, "« {$label} » ne doit pas dépasser {$param} caractères.");
                }
                break;

            case 'date':
                if (strtotime((string) $value) === false) {
                    $this->fail($field, "« {$label} » doit être une date valide.");
                }
                break;

            case 'in':
                $allowed = explode(',', (string) $param);
                if (!in_array((string) $value, $allowed, true)) {
                    $this->fail($field, "La valeur de « {$label} » n'est pas autorisée.");
                }
                break;

            case 'same':
                if ((string) $value !== (string) ($this->data[$param] ?? null)) {
                    $this->fail($field, "« {$label} » ne correspond pas.");
                }
                break;
        }
    }

    private function fail(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function addError(string $field, string $message): self
    {
        $this->fail($field, $message);
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
