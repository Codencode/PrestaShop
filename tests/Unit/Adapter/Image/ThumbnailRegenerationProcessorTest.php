<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Image;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationStorage;
use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\QueryResult\ProductImageForThumbnailGeneration;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\ValueObject\ImageId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\ImageType;
use PrestaShopBundle\Entity\Repository\ImageTypeRepository;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Translation\TranslatorInterface;

class ThumbnailRegenerationProcessorTest extends TestCase
{
    private ThumbnailRegenerationProcessor $processor;
    private ImageThumbnailsRegenerator&MockObject $regenerator;
    private ProductImageRepository&MockObject $images;
    private ImageTypeRepository&MockObject $types;
    private LanguageRepositoryInterface&MockObject $languages;
    private string $format;

    protected function setUp(): void
    {
        $this->format = 'jpg';
        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->method('get')->willReturnCallback(fn (string $key): mixed => match ($key) {
            'PS_IMAGE_FORMAT' => $this->format,
            'PS_LANG_DEFAULT' => 1,
            default => null,
        });
        $this->regenerator = $this->createMock(ImageThumbnailsRegenerator::class);
        $this->images = $this->createMock(ProductImageRepository::class);
        $this->types = $this->createMock(ImageTypeRepository::class);
        $this->languages = $this->createMock(LanguageRepositoryInterface::class);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $this->processor = new ThumbnailRegenerationProcessor(
            new ThumbnailRegenerationStorage(new ArrayAdapter(), new LockFactory(new InMemoryStore())),
            $this->regenerator,
            $this->images,
            $this->types,
            $this->languages,
            $configuration,
            $translator,
        );
    }

    public function testFilesAreDeletedBeforeGenerationAndCompletedBatchIsNotReplayed(): void
    {
        $type = $this->createMock(ImageType::class);
        $type->method('getId')->willReturn(1);
        $language = $this->createMock(LanguageInterface::class);
        $language->method('getId')->willReturn(1);
        $language->method('getIsoCode')->willReturn('en');
        $secondLanguage = $this->createMock(LanguageInterface::class);
        $secondLanguage->method('getId')->willReturn(2);
        $secondLanguage->method('getIsoCode')->willReturn('it');
        $this->types->method('findBy')->willReturn([$type]);
        $this->languages->method('findAll')->willReturn([$language, $secondLanguage]);
        $this->languages->expects(self::once())->method('findOneBy')->with(['id' => 1])->willReturn($language);
        $this->regenerator->expects(self::once())->method('getOriginalImageNames')->willReturn(['1.jpg', '1_thumb.jpg']);
        $this->regenerator->expects(self::once())->method('getThumbnailNames')->willReturn(['1-small.jpg', '2-small.webp']);

        $events = [];
        $this->regenerator->method('deleteThumbnail')->willReturnCallback(static function (string $path) use (&$events): void {
            $events[] = 'delete:' . basename($path);
        });
        $this->regenerator->method('regenerateImage')->willReturnCallback(static function (string $directory, string $name, array $types) use (&$events, $type): array {
            self::assertSame([$type], $types);
            $events[] = 'generate:' . $name;

            return [];
        });
        $placeholderLanguages = [];
        $this->regenerator->expects(self::exactly(2))->method('regenerateNoPictureImage')
            ->willReturnCallback(static function (string $directory, ImageType $actualType, LanguageInterface $actualLanguage, LanguageInterface $defaultLanguage) use (&$events, &$placeholderLanguages, $type, $language): bool {
                self::assertSame($type, $actualType);
                self::assertSame($language, $defaultLanguage);
                $placeholderLanguages[] = $actualLanguage;
                $events[] = 'placeholder';

                return false;
            });

        $run = $this->processor->start('files', 1, 'categories', 0, true, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1); // Preparation only.
        self::assertSame([], $events);
        $firstDeletion = $this->processor->runBatch($run['runId'], 1, 2, 0, ShopConstraint::allShops(), 1);
        self::assertSame(1, $firstDeletion['batchCount']);
        self::assertSame(1, $firstDeletion['processed']);
        self::assertFalse($firstDeletion['phaseFinished']);
        self::assertSame($firstDeletion, $this->batch($run['runId'], 2));
        for ($sequence = 3; $sequence <= 6; ++$sequence) {
            $result = $this->processor->runBatch($run['runId'], 1, $sequence, $sequence === 6 ? 2 : 1, ShopConstraint::allShops(), 1);
        }

        self::assertSame('finished', $result['status']);
        self::assertSame([$language, $secondLanguage], $placeholderLanguages);
        self::assertSame(['delete:1-small.jpg', 'delete:2-small.webp', 'generate:1.jpg', 'generate:1_thumb.jpg', 'placeholder', 'placeholder'], $events);
    }

    public function testProductKeysetFinishesByExhaustionAndWatermarksEvenWithoutTypes(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        // The estimate can exceed the remaining rows after an external deletion.
        $this->images->method('getThumbnailGenerationBounds')->willReturn(['maximumId' => 7, 'count' => 3]);
        $this->images->method('getImagesForThumbnailGeneration')->willReturnCallback(static function (int $last, int $maximum, int $limit): array {
            self::assertSame(7, $maximum);
            $ids = array_slice(array_values(array_filter([2, 7, 9], static fn (int $id): bool => $id > $last && $id <= $maximum)), 0, $limit);

            return array_map(static fn (int $id): ProductImageForThumbnailGeneration => new ProductImageForThumbnailGeneration(new ImageId($id), new ProductId(1)), $ids);
        });
        $modules = [['name' => 'watermark'], ['name' => 'watermark']];
        $this->regenerator->method('getWatermarkModules')->willReturn($modules);
        $events = [];
        $this->regenerator->method('deleteProductImageThumbnails')->willReturnCallback(static function (ImageId $id) use (&$events): void {
            $events[] = 'delete:' . $id->getValue();
        });
        $this->regenerator->method('regenerateProductImage')->willReturnCallback(static function (ProductImageForThumbnailGeneration $image) use (&$events): array {
            $events[] = 'generate:' . $image->getImageId()->getValue();

            return [];
        });
        $this->regenerator->method('regenerateImageWatermark')->willReturnCallback(static function (ProductImageForThumbnailGeneration $image, array $actualModules, array $types) use (&$events, $modules): bool {
            self::assertSame($modules, $actualModules);
            self::assertSame([], $types);
            $events[] = 'watermark:' . $image->getImageId()->getValue();

            return true;
        });
        $run = $this->processor->start('products', 1, 'products', 0, true, ShopConstraint::allShops(), 1);
        for ($sequence = 1; $sequence <= 12; ++$sequence) {
            $result = $this->batch($run['runId'], $sequence);
            if ($result['status'] !== 'running') {
                break;
            }
        }

        self::assertSame('finished', $result['status']);
        self::assertSame(['delete:2', 'delete:7', 'generate:2', 'generate:7', 'watermark:2', 'watermark:7'], $events);
    }

    public function testChangedConfigurationStopsBeforeImageWork(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $this->regenerator->expects(self::never())->method('getOriginalImageNames');
        $run = $this->processor->start('changed', 1, 'categories', 0, true, ShopConstraint::allShops(), 1);
        $this->format = 'jpg,webp';

        $result = $this->batch($run['runId'], 1);

        self::assertSame('failed', $result['status']);
        self::assertSame(RegenerateThumbnailsException::CONTEXT_CHANGED, $result['errorCode']);
        self::assertSame($result, $this->batch($run['runId'], 1));
    }

    public function testWriteErrorStopsBeforePlaceholders(): void
    {
        $type = $this->createMock(ImageType::class);
        $type->method('getId')->willReturn(1);
        $language = $this->createMock(LanguageInterface::class);
        $language->method('getId')->willReturn(1);
        $this->types->method('findBy')->willReturn([$type]);
        $this->languages->method('findAll')->willReturn([$language]);
        $this->regenerator->method('getOriginalImageNames')->willReturn(['1.jpg']);
        $this->regenerator->method('regenerateImage')->willReturn(['write error']);
        $this->regenerator->expects(self::never())->method('regenerateNoPictureImage');
        $run = $this->processor->start('error', 1, 'categories', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);

        $result = $this->batch($run['runId'], 2);

        self::assertSame('failed', $result['status']);
        self::assertSame(0, $result['processed']);
        self::assertSame(['write error'], $result['errors']);
    }

    public function testCancellationAndItsDuplicatesReturnTheSameCheckpoint(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $this->regenerator->expects(self::once())->method('getOriginalImageNames')->willReturn(['1.jpg', '2.jpg']);
        $this->regenerator->expects(self::once())->method('regenerateImage')->willReturn([]);
        $run = $this->processor->start('cancel', 1, 'categories', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);
        $this->batch($run['runId'], 2);

        $cancelled = $this->processor->cancel($run['runId'], 1);

        self::assertSame('cancelled', $cancelled['status']);
        self::assertSame(2, $cancelled['sequence']);
        self::assertSame(1, $cancelled['processed']);
        self::assertSame(0, $cancelled['batchCount']);
        self::assertSame(0, $cancelled['errorCode']);
        self::assertSame([], $cancelled['errors']);
        self::assertSame($cancelled, $this->processor->cancel($run['runId'], 1));
        self::assertSame($cancelled, $this->batch($run['runId'], 2));
        self::assertSame($cancelled, $this->batch($run['runId'], 3));
    }

    public function testExpiredCooperativeBudgetStillProcessesOneImage(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $first = new ProductImageForThumbnailGeneration(new ImageId(2), new ProductId(1));
        $second = new ProductImageForThumbnailGeneration(new ImageId(7), new ProductId(1));
        $this->images->method('getThumbnailGenerationBounds')->willReturn(['maximumId' => 7, 'count' => 2]);
        $this->images->expects(self::once())->method('getImagesForThumbnailGeneration')->willReturnCallback(static function () use ($first, $second): array {
            // Exhaust the real cooperative budget before the first image, without a test-only clock.
            usleep(5100000);

            return [$first, $second];
        });
        $this->regenerator->expects(self::once())->method('regenerateProductImage')->with($first, [])->willReturn([]);
        $run = $this->processor->start('budget', 1, 'products', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);

        $result = $this->processor->runBatch($run['runId'], 1, 2, 100, ShopConstraint::allShops(), 1);

        self::assertSame('running', $result['status']);
        self::assertSame(1, $result['batchCount']);
        self::assertSame(1, $result['processed']);
        self::assertFalse($result['phaseFinished']);
        self::assertSame([], $result['errors']);
    }

    private function batch(string $runId, int $sequence): array
    {
        return $this->processor->runBatch($runId, 1, $sequence, 1, ShopConstraint::allShops(), 1);
    }
}
