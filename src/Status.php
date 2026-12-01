<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

/**
 * Conversion status of one PDF attachment, stored as post meta.
 */
final class Status
{
    public const META_KEY = '_mindtwo_flipbook';

    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public function __construct(
        public readonly ?string $state = null,
        public readonly ?string $version = null,
        public readonly ?string $run = null,
        public readonly int $attempts = 0,
        public readonly ?string $active = null,
        public readonly int $progress = 0,
        public readonly ?int $total = null,
        public readonly ?int $pages = null,
        public readonly ?bool $tagged = null,
        public readonly ?string $error = null,
        public readonly ?int $updated = null,
    ) {}

    public static function fromArray(mixed $data): self
    {
        if (! is_array($data)) {
            return new self;
        }

        $string = static fn (string $key): ?string => isset($data[$key]) && is_scalar($data[$key]) && $data[$key] !== '' ? (string) $data[$key] : null;
        $int = static fn (string $key): ?int => isset($data[$key]) && is_numeric($data[$key]) ? (int) $data[$key] : null;

        return new self(
            state: $string('state'),
            version: $string('version'),
            run: $string('run'),
            attempts: $int('attempts') ?? 0,
            active: $string('active'),
            progress: $int('progress') ?? 0,
            total: $int('total'),
            pages: $int('pages'),
            tagged: isset($data['tagged']) ? (bool) $data['tagged'] : null,
            error: $string('error'),
            updated: $int('updated'),
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'version' => $this->version,
            'run' => $this->run,
            'attempts' => $this->attempts,
            'active' => $this->active,
            'progress' => $this->progress,
            'total' => $this->total,
            'pages' => $this->pages,
            'tagged' => $this->tagged,
            'error' => $this->error,
            'updated' => $this->updated,
        ];
    }

    /**
     * @param  array<string, scalar|null>  $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray(array_merge($this->toArray(), $changes));
    }

    public function isPending(): bool
    {
        return in_array($this->state, [self::QUEUED, self::PROCESSING], true);
    }

    /**
     * Queued or running, but without progress for longer than $seconds: the conversion was
     * abandoned (cron request killed, PHP timeout) and may be started again.
     */
    public function isStale(int $now, int $seconds): bool
    {
        return $this->isPending() && ($this->updated === null || $this->updated < $now - $seconds);
    }

    /** Ready, but the file changed since the active build was made. */
    public function isOutdated(string $fingerprint): bool
    {
        return $this->state === self::READY && $this->version !== $fingerprint;
    }
}
