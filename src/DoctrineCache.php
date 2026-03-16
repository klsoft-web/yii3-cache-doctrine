<?php

namespace Klsoft\Yii3CacheDoctrine;

use Throwable;
use Traversable;
use DateInterval;
use DateTime;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LogLevel;
use Psr\SimpleCache\CacheInterface;
use Doctrine\ORM\EntityManagerInterface;
use Klsoft\Yii3CacheDoctrine\Entities\YiiCache;

final class DoctrineCache implements CacheInterface
{
    use LoggerAwareTrait;

    /**
     * @param EntityManagerInterface $entityManager The EntityManager instance.
     */
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @inheritDoc
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $this->validateKey($key);
        $qb = $this->entityManager->createQueryBuilder();
        $value = $qb
            ->select('cache')
            ->from(YiiCache::class, 'cache')
            ->where(
                $qb->expr()->eq('cache.id', ':key'),
                $qb->expr()->orX(
                    $qb->expr()->isNull('cache.expire'),
                    $qb->expr()->gt('cache.expire', ':time')))
            ->setParameter('key', $key)
            ->setParameter('time', time())
            ->getQuery()
            ->getOneOrNullResult();

        return $value === null ? $default : unserialize($value->getData());
    }

    /**
     * @throws InvalidArgumentException
     */
    private function validateKey(string $key): void
    {
        if ($key === '' || strpbrk($key, '{}()/\@:')) {
            throw new InvalidArgumentException('Invalid key value.');
        }
    }

    /**
     * @inheritDoc
     */
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $this->validateKey($key);
        $ttl = $this->normalizeTtl($ttl);

        if ($this->isExpiredTtl($ttl)) {
            return $this->delete($key);
        }

        try {
            $yiiCache = $this->entityManager->find(YiiCache::class, $key);
            if ($yiiCache === null) {
                $yiiCache = new YiiCache();
                $yiiCache->setId($key);
            }
            $yiiCache->setData(serialize($value));
            $yiiCache->setExpire($this->convertToTimestamp($ttl));
            $this->entityManager->persist($yiiCache);
            $this->entityManager->flush();

            $this->gc();

            return true;
        } catch (Throwable $e) {
            $this->logger?->log(LogLevel::ERROR, $e->getMessage());

            return false;
        }
    }

    /**
     * @param DateInterval|int|null $ttl
     *
     * @return int|null TTL value as UNIX timestamp.
     */
    private function normalizeTtl(DateInterval|int|null $ttl): ?int
    {
        if ($ttl === null) {
            return null;
        }

        if ($ttl instanceof DateInterval) {
            return (new DateTime('@0'))
                ->add($ttl)
                ->getTimestamp();
        }

        return $ttl;
    }

    /**
     * @param int|null $ttl
     * @return int|null
     */
    private function convertToTimestamp(?int $ttl): ?int
    {
        if ($ttl !== null) {
            return $ttl + time();
        }
        return null;
    }

    private function isExpiredTtl(?int $ttl): bool
    {
        return $ttl !== null && $ttl <= 0;
    }

    /**
     * Removes the expired data values.
     *
     * @throws Throwable
     */
    private function gc(): void
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->delete(YiiCache::class, 'cache')
            ->where(
                $qb->expr()->gt('cache.expire', ':zero'),
                $qb->expr()->lt('cache.expire', ':time'))
            ->setParameter('zero', 0)
            ->setParameter('time', time())
            ->getQuery()
            ->execute();
        $this->entityManager->clear();
    }

    /**
     * @inheritDoc
     */
    public function delete(string $key): bool
    {
        $this->validateKey($key);
        try {
            $yiiCache = $this->entityManager->find(YiiCache::class, $key);
            if ($yiiCache !== null) {
                $this->entityManager->remove($yiiCache);
                $this->entityManager->flush();
            }

            return true;
        } catch (Throwable $e) {
            $this->logger?->log(LogLevel::ERROR, $e->getMessage());

            return false;
        }
    }

    /**
     * @inheritDoc
     */
    public function clear(): bool
    {
        try {
            $this->entityManager->createQueryBuilder()
                ->delete(YiiCache::class, 'cache')
                ->getQuery()
                ->execute();
            $this->entityManager->clear();

            return true;
        } catch (Throwable $e) {
            $this->logger?->log(LogLevel::ERROR, $e->getMessage());

            return false;
        }
    }

    /**
     * @inheritDoc
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keys = $this->iterableToArray($keys);
        $this->validateKeys($keys);
        $values = array_fill_keys($keys, $default);

        $qb = $this->entityManager->createQueryBuilder();
        $result = $qb
            ->select('cache')
            ->from(YiiCache::class, 'cache')
            ->where(
                $qb->expr()->in('cache.id', ':keys'),
                $qb->expr()->orX(
                    $qb->expr()->isNull('cache.expire'),
                    $qb->expr()->gt('cache.expire', ':time')))
            ->setParameter('keys', $keys)
            ->setParameter('time', time())
            ->getQuery()
            ->getResult();
        foreach ($result as $item) {
            $values[$item->getId()] = unserialize($item->getData());
        }

        return $values;
    }

    /**
     * Converts iterable to array.
     *
     * @param iterable $iterable
     * @return array
     */
    private function iterableToArray(iterable $iterable): array
    {
        return $iterable instanceof Traversable ? iterator_to_array($iterable) : (array)$iterable;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function validateKeys(array $keys): void
    {
        foreach ($keys as $key) {
            $this->validateKey($key);
        }
    }

    /**
     * @inheritDoc
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        $ttl = $this->normalizeTtl($ttl);
        $values = $this->iterableToArray($values);
        $keys = array_map('\strval', array_keys($values));
        $this->validateKeys($keys);

        try {
            $qb = $this->entityManager->createQueryBuilder();
            $qb->delete(YiiCache::class, 'cache')
                ->where($qb->expr()->in('cache.id', ':keys'))
                ->setParameter('keys', $keys)
                ->getQuery()
                ->execute();
            $this->entityManager->clear();

            if (!$this->isExpiredTtl($ttl)) {
                foreach ($values as $key => $value) {
                    $yiiCache = new YiiCache();
                    $yiiCache->setId($key);
                    $yiiCache->setData(serialize($value));
                    $yiiCache->setExpire($this->convertToTimestamp($ttl));
                    $this->entityManager->persist($yiiCache);
                }
                $this->entityManager->flush();
            }

            $this->gc();

            return true;
        } catch (Throwable $e) {
            $this->logger?->log(LogLevel::ERROR, $e->getMessage());

            return false;
        }
    }

    /**
     * @inheritDoc
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $keys = $this->iterableToArray($keys);
        $this->validateKeys($keys);
        try {
            $qb = $this->entityManager->createQueryBuilder();
            $qb->delete(YiiCache::class, 'cache')
                ->where($qb->expr()->in('cache.id', ':keys'))
                ->setParameter('keys', $keys)
                ->getQuery()
                ->execute();
            $this->entityManager->clear();

            return true;
        } catch (Throwable $e) {
            $this->logger?->log(LogLevel::ERROR, $e->getMessage());

            return false;
        }
    }

    /**
     * @inheritDoc
     */
    public function has(string $key): bool
    {
        $this->validateKey($key);

        $qb = $this->entityManager->createQueryBuilder();
        return $qb
            ->select('count(cache.id)')
            ->from(YiiCache::class, 'cache')
            ->where(
                $qb->expr()->eq('cache.id', ':key'),
                $qb->expr()->orX(
                    $qb->expr()->isNull('cache.expire'),
                    $qb->expr()->gt('cache.expire', ':time')))
            ->setParameter('key', $key)
            ->setParameter('time', time())
            ->getQuery()
            ->getSingleScalarResult();
    }
}
