<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Image;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationStorage;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

class ThumbnailRegenerationStorageTest extends TestCase
{
    private string $directory;
    private FilesystemAdapter $cache;
    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/thumbnail-storage-' . bin2hex(random_bytes(6));
        $this->cache = new FilesystemAdapter('thumbnails', 0, $this->directory . '/state');
        $this->lockFactory = new LockFactory(new FlockStore($this->directory . '/locks'));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testGlobalLockExcludesAnotherStorage(): void
    {
        $first = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $second = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $first->acquire();
        try {
            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING);
            $second->acquire();
        } finally {
            $lock->release();
        }
    }

    public function testCompletedBatchIsReplayedAndRunRemainsReservedBetweenRequests(): void
    {
        $first = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $first->acquire();
        try {
            $state = $first->start('request', 1, ['shopId' => 1], ['image' => 'products']);
            self::assertSame($state, $first->start('request', 1, ['shopId' => 1], ['image' => 'products']));
            self::assertTrue($first->beginBatch($state['runId'], 1, ['shopId' => 1], 1)['inProgress']);
            $first->completeBatch($state['runId'], 1, 1, ['offset' => 1], ['doneCount' => 1]);
        } finally {
            $lock->release();
        }

        $second = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $second->acquire();
        try {
            $replayed = $second->beginBatch($state['runId'], 1, ['shopId' => 1], 1);
            self::assertFalse($replayed['inProgress']);
            self::assertSame(['doneCount' => 1], $replayed['result']);

            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING);
            $second->assertAvailable();
        } finally {
            $lock->release();
        }
    }

    public function testInterruptedBatchIsRejectedInsteadOfReplayed(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('request', 1, [], []);
            $storage->beginBatch($state['runId'], 1, [], 1);
        } finally {
            // Simulate a request ending without a completed batch checkpoint.
            $lock->release();
        }

        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::PROCESS_INTERRUPTED);
            $storage->beginBatch($state['runId'], 1, [], 1);
        } finally {
            $lock->release();
        }
    }

    public function testMarkerSaveFailureIsReportedBeforeBatchCanStart(): void
    {
        $storage = new ThumbnailRegenerationStorage($this->cache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $state = $storage->start('request', 1, [], []);
        } finally {
            $lock->release();
        }

        $failingCache = $this->createMock(CacheItemPoolInterface::class);
        $failingCache->method('getItem')->with('state')->willReturn($this->cache->getItem('state'));
        $failingCache->method('save')->willReturn(false);
        $storage = new ThumbnailRegenerationStorage($failingCache, $this->lockFactory);
        $lock = $storage->acquire();
        try {
            $this->expectException(RegenerateThumbnailsException::class);
            $this->expectExceptionCode(RegenerateThumbnailsException::STATE_STORAGE_ERROR);
            $storage->beginBatch($state['runId'], 1, [], 1);
        } finally {
            $lock->release();
        }
    }
}
