<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Core\Services\RunsInTransaction;
use Throwable;

/**
 * Product photos: upload, edit, reorder and delete, files included. The
 * files themselves are checked and written by ImageProcessor.
 *
 * @internal
 */
final readonly class ProductImageService
{
    use RunsInTransaction;

    private ProductImages $config;
    private ProductImageModel $images;
    private ImageProcessor $processor;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?ProductImages $config = null, ?ProductImageModel $images = null)
    {
        $this->config    = $config ?? config(ProductImages::class);
        $this->images    = $images ?? model(ProductImageModel::class, false);
        $this->processor = new ImageProcessor($this->config);
        $this->db        = Database::connect();
    }

    /**
     * Whether GD can read and write WebP here.
     */
    public static function supportsWebp(): bool
    {
        return ImageProcessor::supportsWebp();
    }

    /**
     * Stores an uploaded image as the product's last one.
     *
     * @param string $file a readable file, e.g. UploadedFile::getTempName() after isValid()
     *
     * @throws CatalogValidationException
     */
    public function upload(int $productId, string $file, ?int $variantId = null, ?string $alt = null): ProductImage
    {
        $this->assertVariant($productId, $variantId);

        $stored                            = $this->processor->store($file);
        [$path, $width, $height, $hasWebp] = [$stored['path'], $stored['width'], $stored['height'], $stored['hasWebp']];

        try {
            $imageId = $this->transaction($this->db, function () use ($productId, $variantId, $path, $alt, $width, $height, $hasWebp): int {
                $id = $this->images->insert([
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'path'       => $path,
                    'alt'        => self::cleanAlt($alt),
                    'width'      => $width,
                    'height'     => $height,
                    'has_webp'   => $hasWebp ? 1 : 0,
                    'position'   => $this->nextPosition($productId),
                ]);

                if ($id === false) {
                    throw CatalogValidationException::withErrors($this->images->errors());
                }

                return (int) $id;
            });
        } catch (Throwable $e) {
            ImageProcessor::unlinkAll($stored['files']);

            throw $e;
        }

        /** @var ProductImage */
        return $this->images->find($imageId);
    }

    /**
     * Adds an image to another product (duplicating a product): its stored
     * original goes through the same processing as an upload, so the copy
     * gets files of its own and never shares them with the source.
     *
     * @throws CatalogValidationException when the original is missing or refused
     */
    public function copy(ProductImage $image, int $toProductId, ?int $variantId = null): ProductImage
    {
        $original = $this->processor->originalOf($image->path);

        if ($original === null) {
            throw CatalogValidationException::withErrors(['images' => lang('Catalog.images.errors.missing')]);
        }

        return $this->upload($toProductId, $original, $variantId, $image->alt);
    }

    /**
     * Saves the alt text, variant and position of the product's images and
     * renumbers them 0, 1, 2, … in the resulting order.
     *
     * @param array<int, array{alt?: string|null, kind?: string, variant_id?: int|null, position?: int}> $changes image id => fields
     *
     * @throws CatalogValidationException
     */
    public function update(int $productId, array $changes): void
    {
        $this->transaction($this->db, function () use ($productId, $changes): void {
            $images = $this->images->ofProducts([$productId]);
            $order  = [];

            foreach ($images as $index => $image) {
                $fields                  = $changes[(int) $image->id] ?? null;
                $order[(int) $image->id] = [$fields['position'] ?? $image->position, $index];

                if ($fields === null) {
                    continue;
                }

                $row = [];

                if (array_key_exists('alt', $fields)) {
                    $row['alt'] = self::cleanAlt($fields['alt']);
                }

                // An unknown kind is ignored, never stored
                if (isset($fields['kind']) && in_array($fields['kind'], ProductImage::KINDS, true)) {
                    $row['kind'] = $fields['kind'];
                }

                if (array_key_exists('variant_id', $fields)) {
                    $this->assertVariant($productId, $fields['variant_id']);
                    $row['variant_id'] = $fields['variant_id'];
                }

                if ($row !== [] && $this->images->update($image->id, $row) === false) {
                    throw CatalogValidationException::withErrors($this->images->errors());
                }
            }

            uasort($order, static fn (array $a, array $b): int => $a <=> $b);
            $this->renumber(array_keys($order));
        });
    }

    /**
     * Deletes an image and its files.
     *
     * @throws CatalogValidationException
     */
    public function delete(int $productId, int $imageId): void
    {
        $image = $this->find($productId, $imageId);

        $this->transaction($this->db, function () use ($image, $productId): void {
            $this->images->delete($image->id);
            $remaining = array_map(static fn (ProductImage $image): int => (int) $image->id, $this->images->ofProducts([$productId]));
            $this->renumber($remaining);
        });

        ImageProcessor::unlinkAll($this->filesOf($image));
    }

    /**
     * An image of the product, or a validation error.
     *
     * @throws CatalogValidationException
     */
    public function find(int $productId, int $imageId): ProductImage
    {
        $image = $this->images->where('product_id', $productId)->find($imageId);

        if (! $image instanceof ProductImage) {
            throw CatalogValidationException::withErrors(['images' => lang('Catalog.images.notFound')]);
        }

        return $image;
    }

    /**
     * Every file written for an image: its original and its renditions.
     *
     * @return list<string>
     */
    public function filesOf(ProductImage $image): array
    {
        return $this->processor->filesOf($image->path, $image->width);
    }

    /**
     * @throws CatalogValidationException
     */
    private function assertVariant(int $productId, ?int $variantId): void
    {
        if ($variantId === null) {
            return;
        }

        $exists = model(ProductVariantModel::class, false)
            ->where('product_id', $productId)
            ->where('id', $variantId)
            ->countAllResults() > 0;

        if (! $exists) {
            throw CatalogValidationException::withErrors(['images' => lang('Catalog.images.errors.variant')]);
        }
    }

    private function nextPosition(int $productId): int
    {
        $row = $this->db->table('product_images')
            ->selectMax('position', 'last')
            ->where('product_id', $productId)
            ->get()
            ->getRowArray();

        return $row === null || $row['last'] === null ? 0 : (int) $row['last'] + 1;
    }

    /**
     * @param list<int> $imageIds in their new order
     */
    private function renumber(array $imageIds): void
    {
        foreach ($imageIds as $position => $imageId) {
            $this->db->table('product_images')->where('id', $imageId)->update(['position' => $position]);
        }
    }

    private static function cleanAlt(?string $alt): ?string
    {
        $alt = trim((string) preg_replace('/\s+/u', ' ', (string) $alt));

        return $alt === '' ? null : mb_substr($alt, 0, 255);
    }
}
