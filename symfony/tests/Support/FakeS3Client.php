<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Aws\S3\S3Client;

/**
 * Test double для S3Client.
 * S3Client использует __call, поэтому addMethods() в PHPUnit 13 не работает.
 */
final class FakeS3Client extends S3Client
{
    private ?\Closure $getObjectHandler = null;
    private bool $deleteObjectCalled = false;
    private ?string $deletedKey = null;
    private bool $putObjectCalled = false;

    public function __construct() {}

    public function willCopyFileOnGetObject(string $fixturePath): void
    {
        $this->getObjectHandler = static function (array $args) use ($fixturePath): void {
            copy($fixturePath, $args['SaveAs']);
        };
    }

    public function willThrowOnGetObject(\Throwable $e): void
    {
        $this->getObjectHandler = static function () use ($e): void {
            throw $e;
        };
    }

    public function wasDeleteObjectCalled(): bool
    {
        return $this->deleteObjectCalled;
    }

    public function getDeletedKey(): ?string
    {
        return $this->deletedKey;
    }

    public function wasPutObjectCalled(): bool
    {
        return $this->putObjectCalled;
    }

    public function __call($name, $args): mixed
    {
        $args = $args[0] ?? [];

        return match ($name) {
            'getObject'    => $this->handleGetObject($args),
            'deleteObject' => $this->handleDeleteObject($args),
            'putObject'    => $this->putObjectCalled = true,
            default        => null,
        };
    }

    private function handleGetObject(array $args): void
    {
        if ($this->getObjectHandler !== null) {
            ($this->getObjectHandler)($args);
        }
    }

    private function handleDeleteObject(array $args): void
    {
        $this->deleteObjectCalled = true;
        $this->deletedKey = $args['Key'] ?? null;
    }
}
