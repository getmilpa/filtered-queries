<?php

/**
 * This file is part of milpa/filtered-queries — zero-ORM filtered queries and natural-key uniqueness for Milpa apps.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/filtered-queries
 */

declare(strict_types=1);

namespace Milpa\FilteredQueries;

use Milpa\Data\EntityInterface;

/**
 * Typed outcome returned by {@see UniqueIndex::assertAvailable()}, representing either an available
 * natural key or a conflict with an existing stored entity.
 *
 * @template-covariant T of EntityInterface
 */
final readonly class UniquenessResult
{
    /**
     * @param bool        $ok       true when the key is available to use
     * @param string      $key      normalized key that was checked
     * @param T|null      $existing colliding entity when {@see self::$ok} is false
     * @param string|null $error    human-readable refusal reason when {@see self::$ok} is false
     */
    private function __construct(
        public bool $ok,
        public string $key,
        public ?EntityInterface $existing,
        public ?string $error,
    ) {
    }

    /**
     * Creates an available result indicating no colliding entity holds `$key`.
     *
     * @return self<never>
     */
    public static function available(string $key): self
    {
        /** @var self<never> $result */
        $result = new self(true, $key, null, null);

        return $result;
    }

    /**
     * Creates a conflict result naming the normalized `$key` and the colliding `$existing` entity.
     *
     * @template E of EntityInterface
     *
     * @param E $existing
     *
     * @return self<E>
     */
    public static function conflict(string $key, EntityInterface $existing, ?string $message = null): self
    {
        $error = $message ?? \sprintf('Key "%s" is already in use.', $key);

        return new self(false, $key, $existing, $error);
    }

    /**
     * Projects this result into a consistent Milpa operation payload.
     *
     * @return array<string, mixed>
     */
    public function toResponse(): array
    {
        if ($this->ok) {
            return [
                'ok' => true,
                'code' => 'available',
                'key' => $this->key,
            ];
        }

        return [
            'ok' => false,
            'code' => 'duplicate_key',
            'key' => $this->key,
            'error' => $this->error,
            'existing_id' => $this->existing?->id(),
        ];
    }
}
