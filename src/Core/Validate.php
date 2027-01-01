<?php
namespace App\Core;

/**
 * Validation serveur minimale des corps JSON : présence, type et valeurs permises. Les règles sont des chaînes :
 *   'required'          présent et non vide
 *   'datetime'          date/heure lisible (AAAA-MM-JJ[ HH:MM[:SS]])
 *   'date'              date AAAA-MM-JJ
 *   'number'            nombre (virgule décimale acceptée)
 *   'in:a,b'            l'une de ces valeurs
 *   'url:http,https'    URL absolue d'un de ces schémas (webcal accepté s'il figure dans la liste)
 * Usage : Validate::fields($data, ['title' => ['Titre', 'required'], 'type' => ['Type', 'required', 'in:income,expense']]);
 */
final class Validate
{
    /** @param array<string, array> $rules champ => [libellé, règle…] ; lève ValidationException au premier lot d'erreurs. */
    public static function fields(array $data, array $rules): void
    {
        $errors = [];
        foreach ($rules as $key => $spec) {
            $label = array_shift($spec);
            $value = $data[$key] ?? null;
            $empty = $value === null || (is_string($value) && trim($value) === '') || $value === [];
            $isRequired = in_array('required', $spec, true);
            if ($empty) {
                if ($isRequired) $errors[$key] = "$label est obligatoire.";
                continue;
            }
            if (!is_scalar($value)) { $errors[$key] = "$label n'a pas un format valide."; continue; }
            foreach ($spec as $rule) {
                if ($rule === 'required') continue;
                $msg = self::check($rule, $value, $label);
                if ($msg !== null) { $errors[$key] = $msg; break; }
            }
        }
        if ($errors) throw new ValidationException(implode(' ', $errors), array_keys($errors));
    }

    private static function check(string $rule, mixed $value, string $label): ?string
    {
        if (!is_scalar($value)) return "$label n'a pas un format valide.";
        $v = trim((string)$value);
        if ($rule === 'datetime') {
            return preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $v) && strtotime($v) !== false ? null : "$label n'est pas une date valide.";
        }
        if ($rule === 'date') {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? null : "$label n'est pas une date valide.";
        }
        if ($rule === 'number') {
            return is_numeric(str_replace(',', '.', $v)) ? null : "$label doit être un nombre.";
        }
        if (str_starts_with($rule, 'in:')) {
            return in_array($v, explode(',', substr($rule, 3)), true) ? null : "$label n'a pas une valeur permise.";
        }
        if (str_starts_with($rule, 'url:')) {
            $schemes = explode(',', substr($rule, 4));
            $p = parse_url($v);
            return ($p && !empty($p['scheme']) && !empty($p['host']) && in_array(strtolower($p['scheme']), $schemes, true)) ? null : "$label doit être une adresse web valide.";
        }
        return null;
    }
}
