<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Contracts\MetaSuggesterInterface;
use IgniterShop\Catalog\Data\MetaSubject;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Shop\ViewModels\CategoryView;

/**
 * Builds the views of categories: texts with the SEO fallbacks, the image
 * and whether its prices are shown without VAT.
 *
 * @internal
 */
final readonly class CategoryViewFactory
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(
        private CatalogTexts $texts,
        private VisibleCategoryTree $categories,
        private CategoryPaths $paths,
        private MetaSuggesterInterface $suggester,
        ?BaseConnection $db = null,
    ) {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Views of the given categories in their order; those without a text
     * are left out. Visibility is the caller's concern.
     *
     * @param list<int> $categoryIds
     *
     * @return list<CategoryView>
     */
    public function views(array $categoryIds, string $locale): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $texts  = $this->texts->translations('category_translations', 'category_id', $categoryIds, $locale);
        $images = [];
        $views  = [];

        foreach ($this->db->table('categories')->select('id, image_path, image_width, image_height, image_has_webp')->whereIn('id', $categoryIds)->where('image_path IS NOT NULL')->get()->getResultArray() as $row) {
            $images[(int) $row['id']] = $row;
        }

        $renditions = $images === [] ? null : new ImageRenditions(config(CategoryImages::class));

        foreach ($categoryIds as $categoryId) {
            if (! isset($texts[$categoryId])) {
                continue;
            }

            $text        = $texts[$categoryId];
            $name        = (string) $text['name'];
            $description = (string) ($text['description'] ?? '');
            $metaTitle   = (string) ($text['meta_title'] ?? '');
            $metaText    = (string) ($text['meta_description'] ?? '');
            $suggestion  = $this->suggester->suggest(new MetaSubject(MetaSubject::CATEGORY, $name, $description, $locale));

            $views[] = new CategoryView(
                $categoryId,
                $name,
                (string) $text['slug'],
                $description,
                $metaTitle !== '' ? $metaTitle : $suggestion->title,
                $metaText !== '' ? $metaText : $suggestion->description,
                // Prices without VAT only where the seller charges VAT
                business: $this->categories->isBusiness($categoryId) && (new VatMode())->isVatPayer(),
                path: $this->paths->path($categoryId, $locale) ?? '',
                image: isset($images[$categoryId]) && $renditions instanceof ImageRenditions ? StorefrontImages::view(
                    $categoryId,
                    (string) $images[$categoryId]['image_path'],
                    (int) $images[$categoryId]['image_width'],
                    (int) $images[$categoryId]['image_height'],
                    (int) $images[$categoryId]['image_has_webp'] === 1,
                    null,
                    $name,
                    $renditions,
                ) : null,
            );
        }

        return $views;
    }
}
