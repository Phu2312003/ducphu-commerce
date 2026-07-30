<?php

declare(strict_types=1);

namespace App\Support;

final class Validator
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            $rulesList = is_array($fieldRules) ? $fieldRules : explode('|', (string) $fieldRules);
            $nullable = in_array('nullable', $rulesList, true);

            if ($nullable && self::isEmpty($value)) {
                continue;
            }

            foreach ($rulesList as $rule) {
                $parameter = null;

                if (str_contains((string) $rule, ':')) {
                    [$rule, $parameter] = explode(':', (string) $rule, 2);
                }

                if ($rule === 'required' && self::isEmpty($value)) {
                    $errors[$field][] = 'Trường này là bắt buộc.';
                }

                if (self::isEmpty($value)) {
                    continue;
                }

                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field][] = 'Email không hợp lệ.';
                }

                if ($rule === 'numeric' && !is_numeric($value)) {
                    $errors[$field][] = 'Giá trị phải là số.';
                }

                if ($rule === 'integer' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $errors[$field][] = 'Giá trị phải là số nguyên.';
                }

                if ($rule === 'boolean' && !in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                    $errors[$field][] = 'Giá trị boolean không hợp lệ.';
                }

                if ($rule === 'array' && !is_array($value)) {
                    $errors[$field][] = 'Giá trị phải là mảng.';
                }

                if ($rule === 'string' && !is_string($value)) {
                    $errors[$field][] = 'Giá trị phải là chuỗi.';
                }

                if ($rule === 'min' && self::length($value) < (int) $parameter) {
                    $errors[$field][] = sprintf('Tối thiểu %d ký tự.', (int) $parameter);
                }

                if ($rule === 'max' && self::length($value) > (int) $parameter) {
                    $errors[$field][] = sprintf('Tối đa %d ký tự.', (int) $parameter);
                }

                if ($rule === 'max_bytes' && strlen((string) $value) > (int) $parameter) {
                    $errors[$field][] = sprintf('Tối đa %d byte.', (int) $parameter);
                }

                if ($rule === 'min_value' && is_numeric($value) && (float) $value < (float) $parameter) {
                    $errors[$field][] = sprintf('Giá trị tối thiểu là %s.', (string) $parameter);
                }

                if ($rule === 'max_value' && is_numeric($value) && (float) $value > (float) $parameter) {
                    $errors[$field][] = sprintf('Giá trị tối đa là %s.', (string) $parameter);
                }

                if ($rule === 'lte_field'
                    && is_numeric($value)
                    && isset($data[(string) $parameter])
                    && is_numeric($data[(string) $parameter])
                    && (float) $value > (float) $data[(string) $parameter]) {
                    $errors[$field][] = sprintf(
                        'Giá trị phải nhỏ hơn hoặc bằng %s.',
                        (string) $parameter
                    );
                }

                if ($rule === 'in' && !in_array((string) $value, explode(',', (string) $parameter), true)) {
                    $errors[$field][] = 'Giá trị không hợp lệ.';
                }

                if ($rule === 'image_reference') {
                    try {
                        ImageReference::normalizeNullable($value);
                    } catch (\InvalidArgumentException $exception) {
                        $errors[$field][] = $exception->getMessage();
                    }
                }
            }
        }

        return $errors;
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null
            || (is_string($value) && trim($value) === '')
            || (is_array($value) && $value === []);
    }

    private static function length(mixed $value): int
    {
        return is_array($value) ? count($value) : mb_strlen((string) $value);
    }
}
