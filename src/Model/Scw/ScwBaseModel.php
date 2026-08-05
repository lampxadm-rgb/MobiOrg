<?php

declare(strict_types=1);

namespace App\Model\Scw;

/**
 * ScwBaseModel — Base model for Star Citizen Wiki (scw_*) data.
 *
 * Hydration from associative arrays (PDO fetch_assoc) with Reflection-based
 * type casting. PDO with PostgreSQL returns numeric columns as strings, so we
 * inspect each property's declared type and cast the value accordingly.
 */
abstract class ScwBaseModel
{
    public static function fromArray(array $data): static
    {
        $instance = new static();
        $reflection = new \ReflectionClass($instance);

        foreach ($data as $key => $value) {
            if (property_exists($instance, $key) && $value !== null) {
                $prop = $reflection->getProperty($key);
                $type = $prop->getType();

                if ($type) {
                    $allowedTypes = [];
                    if ($type instanceof \ReflectionUnionType) {
                        foreach ($type->getTypes() as $t) {
                            $allowedTypes[] = $t->getName();
                        }
                    } elseif ($type instanceof \ReflectionNamedType) {
                        $allowedTypes[] = $type->getName();
                    }

                    // 1. PDO Postgres can convert small ints (0/1) or SQL bools to PHP booleans
                    if (is_bool($value) && in_array('int', $allowedTypes) && !in_array('bool', $allowedTypes)) {
                        $value = $value ? 1 : 0;
                    }
                    // 2. PDO fetch_assoc returns floats as strings — cast to float
                    elseif (is_string($value) && in_array('float', $allowedTypes) && is_numeric($value)) {
                        $value = (float)$value;
                    }
                    // 3. PDO can return ints as strings ("123") — cast to int
                    elseif (is_string($value) && in_array('int', $allowedTypes) && is_numeric($value) && strpos($value, '.') === false) {
                        $value = (int)$value;
                    }
                }

                $instance->{$key} = $value;
            }
        }
        return $instance;
    }

    /**
     * Serialize the model to an associative array (public properties only).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}