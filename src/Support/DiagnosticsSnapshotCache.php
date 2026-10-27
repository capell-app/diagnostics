<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support;

use Closure;
use Illuminate\Cache\RedisTaggedCache;
use Illuminate\Cache\TaggedCache;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\LaravelData\Data;
use Throwable;
use UnexpectedValueException;

final class DiagnosticsSnapshotCache
{
    private const string GENERATION_KEY = 'capell-diagnostics:snapshot-generation';

    private const string LOCK_KEY = 'capell-diagnostics:snapshot-publication';

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        return self::rememberSnapshot($key, $callback, fn (mixed $value): mixed => $value, fn (mixed $value): mixed => $value);
    }

    /**
     * @template TData of Data
     *
     * @param  class-string<TData>  $dataClass
     * @param  Closure(): TData  $callback
     * @return TData
     */
    public static function rememberData(string $key, string $dataClass, Closure $callback): Data
    {
        return self::rememberSnapshot(
            $key,
            $callback,
            function (mixed $payload) use ($dataClass): Data {
                if (! is_array($payload)) {
                    throw new UnexpectedValueException('Invalid diagnostics snapshot.');
                }

                return $dataClass::from($payload);
            },
            fn (Data $data): array => $data->toArray(),
        );
    }

    /**
     * @template TData of Data
     *
     * @param  class-string<TData>  $dataClass
     * @param  Closure(): array<int, TData>  $callback
     * @return array<int, TData>
     */
    public static function rememberDataList(string $key, string $dataClass, Closure $callback): array
    {
        return self::rememberSnapshot(
            $key,
            $callback,
            function (mixed $payload) use ($dataClass): array {
                if (! is_array($payload)) {
                    throw new UnexpectedValueException('Invalid diagnostics snapshot list.');
                }

                $items = [];
                foreach ($payload as $itemPayload) {
                    if (! is_array($itemPayload)) {
                        throw new UnexpectedValueException('Invalid diagnostics snapshot list item.');
                    }

                    $items[] = $dataClass::from($itemPayload);
                }

                return $items;
            },
            fn (array $items): array => array_map(fn (Data $item): array => $item->toArray(), $items),
        );
    }

    public static function flush(): void
    {
        try {
            $store = Cache::store();
            $backend = $store->getStore();

            if ($backend instanceof LockProvider) {
                $backend->lock(self::LOCK_KEY, 10)->block(5, function () use ($store): void {
                    $store->forever(self::GENERATION_KEY, (string) Str::uuid());
                    self::taggedStore()?->flush();
                });
            }
        } catch (Throwable) {
            //
        }
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @param  Closure(mixed): TValue  $fromPayload
     * @param  Closure(TValue): mixed  $toPayload
     * @return TValue
     */
    private static function rememberSnapshot(string $key, Closure $callback, Closure $fromPayload, Closure $toPayload): mixed
    {
        $store = Cache::store();
        $backend = $store->getStore();

        // A custom store without atomic locks cannot safely publish across invalidation.
        if (! $backend instanceof LockProvider) {
            return $callback();
        }

        // A separate format key prevents old workers from reading the generation envelope.
        // One physical key per snapshot bounds file/database storage across flushes.
        $snapshotKey = 'capell-diagnostics:snapshot:v2:' . $key;
        $lock = $backend->lock(self::LOCK_KEY, 10);
        $lock->block(5);
        try {
            // Resolve native tags once; an external tag flush cannot redirect a late write.
            $taggedStore = self::taggedStore();
            $cacheKey = $taggedStore?->taggedItemKey($snapshotKey) ?? $snapshotKey;
            $generationStore = $taggedStore instanceof RedisTaggedCache ? $taggedStore : null;
            $generation = $store->get(self::GENERATION_KEY);
            // Redis keeps a stable tag namespace and flushes registered entries instead.
            // Register the marker through the tagged repository so native flushes fence
            // both cached reads and scans that finish after the flush. Rotating tag
            // stores already fence via physical keys and must not retain forever markers.
            if (! is_string($generation) || $generation === ''
                || ($generationStore instanceof RedisTaggedCache && $generationStore->get(self::GENERATION_KEY) !== $generation)) {
                $generation = (string) Str::uuid();
                $store->forever(self::GENERATION_KEY, $generation);
                $generationStore?->forever(self::GENERATION_KEY, $generation);
            }

            $snapshot = $store->get($cacheKey);
            $payload = is_array($snapshot) && ($snapshot['generation'] ?? null) === $generation
                ? ($snapshot['value'] ?? null)
                : null;
        } finally {
            $lock->release();
        }

        if ($payload !== null) {
            try {
                return $fromPayload($payload);
            } catch (Throwable) {
                // Replace malformed snapshots by scanning again.
            }
        }

        // Scans run outside the lock so flushes and other scans can proceed.
        $value = $callback();
        $payload = $toPayload($value);
        $backend->lock(self::LOCK_KEY, 10)->block(5, function () use ($store, $generationStore, $cacheKey, $generation, $payload): void {
            // The check and write share the flush lock: late scans cannot overwrite new data.
            if ($store->get(self::GENERATION_KEY) === $generation
                && (! $generationStore instanceof RedisTaggedCache || $generationStore->get(self::GENERATION_KEY) === $generation)) {
                $store->put($cacheKey, ['generation' => $generation, 'value' => $payload], now()->addSeconds(self::ttlSeconds()));
            }
        });

        return $value;
    }

    private static function taggedStore(): ?TaggedCache
    {
        try {
            $store = Cache::tags(['diagnostics']);

            return $store instanceof TaggedCache ? $store : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function ttlSeconds(): int
    {
        $ttl = config('capell-diagnostics.expensive_scan_cache_ttl_seconds', 300);

        if (is_int($ttl)) {
            return max(1, $ttl);
        }

        return is_string($ttl) && ctype_digit($ttl) ? max(1, (int) $ttl) : 300;
    }
}
