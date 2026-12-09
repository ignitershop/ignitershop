<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Catalog admin. session and permission:admin.access already guard admin*
 * (app Registrar); these routes also need catalog.manage.
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/catalog', ['filter' => 'permission:catalog.manage', 'namespace' => 'IgniterShop\Catalog\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('products', 'ProductController::index', ['as' => 'admin-catalog-products']);
    $routes->get('products/new', 'ProductController::new', ['as' => 'admin-catalog-product-new']);
    $routes->post('products/bulk-categories', 'ProductController::bulkCategories', ['as' => 'admin-catalog-products-bulk-categories']);
    $routes->post('products/bulk-status', 'ProductController::bulkStatus', ['as' => 'admin-catalog-products-bulk-status']);
    $routes->post('products/bulk-price', 'ProductController::bulkPrice', ['as' => 'admin-catalog-products-bulk-price']);
    $routes->get('products/export', 'ProductController::export', ['as' => 'admin-catalog-products-export']);
    $routes->get('products/import', 'ProductCsvController::upload', ['as' => 'admin-catalog-products-import']);
    $routes->post('products/import', 'ProductCsvController::preview', ['as' => 'admin-catalog-products-import-preview']);
    $routes->post('products/import/apply', 'ProductCsvController::apply', ['as' => 'admin-catalog-products-import-apply']);
    $routes->get('products/(:num)/row', 'ProductController::row/$1', ['as' => 'admin-catalog-product-row']);
    $routes->post('products/(:num)/quick', 'ProductController::quickUpdate/$1', ['as' => 'admin-catalog-product-quick']);
    $routes->post('products/(:num)/price', 'ProductController::price/$1', ['as' => 'admin-catalog-product-price']);
    $routes->post('products/(:num)/duplicate', 'ProductController::duplicate/$1', ['as' => 'admin-catalog-product-duplicate']);
    $routes->post('products', 'ProductController::create', ['as' => 'admin-catalog-product-create']);
    $routes->get('products/(:num)', 'ProductController::edit/$1', ['as' => 'admin-catalog-product-edit']);
    $routes->post('products/(:num)', 'ProductController::update/$1', ['as' => 'admin-catalog-product-update']);
    $routes->post('products/(:num)/archive', 'ProductController::archive/$1', ['as' => 'admin-catalog-product-archive']);
    $routes->post('products/(:num)/restore', 'ProductController::restore/$1', ['as' => 'admin-catalog-product-restore']);

    $routes->post('products/(:num)/images', 'ProductImageController::upload/$1', ['as' => 'admin-catalog-product-images-upload']);
    $routes->post('products/(:num)/images/update', 'ProductImageController::update/$1', ['as' => 'admin-catalog-product-images-update']);
    $routes->post('products/(:num)/images/order', 'ProductImageController::order/$1', ['as' => 'admin-catalog-product-images-order']);
    $routes->post('products/(:num)/images/(:num)', 'ProductImageController::save/$1/$2', ['as' => 'admin-catalog-product-image-save']);
    $routes->post('products/(:num)/images/(:num)/delete', 'ProductImageController::delete/$1/$2', ['as' => 'admin-catalog-product-image-delete']);

    $routes->post('products/(:num)/documents', 'ProductDocumentController::upload/$1', ['as' => 'admin-catalog-product-documents-upload']);
    $routes->post('products/(:num)/documents/order', 'ProductDocumentController::order/$1', ['as' => 'admin-catalog-product-documents-order']);
    $routes->post('products/(:num)/documents/(:num)', 'ProductDocumentController::save/$1/$2', ['as' => 'admin-catalog-product-document-save']);
    $routes->post('products/(:num)/documents/(:num)/delete', 'ProductDocumentController::delete/$1/$2', ['as' => 'admin-catalog-product-document-delete']);

    $routes->get('products/(:num)/variants/new', 'VariantController::new/$1', ['as' => 'admin-catalog-variant-new']);
    $routes->post('products/(:num)/variants', 'VariantController::create/$1', ['as' => 'admin-catalog-variant-create']);
    $routes->get('products/(:num)/variants/(:num)', 'VariantController::edit/$1/$2', ['as' => 'admin-catalog-variant-edit']);
    $routes->post('products/(:num)/variants/(:num)', 'VariantController::update/$1/$2', ['as' => 'admin-catalog-variant-update']);
    $routes->post('products/(:num)/variants/(:num)/delete', 'VariantController::delete/$1/$2', ['as' => 'admin-catalog-variant-delete']);

    $routes->get('stock', 'StockController::index', ['as' => 'admin-catalog-stock']);
    $routes->post('stock/(:num)', 'StockController::adjust/$1', ['as' => 'admin-catalog-stock-adjust']);

    $routes->get('categories', 'CategoryController::index', ['as' => 'admin-catalog-categories']);
    $routes->get('categories/new', 'CategoryController::new', ['as' => 'admin-catalog-category-new']);
    $routes->post('categories', 'CategoryController::create', ['as' => 'admin-catalog-category-create']);
    $routes->post('categories/place', 'CategoryController::place', ['as' => 'admin-catalog-category-place']);
    $routes->get('categories/(:num)', 'CategoryController::edit/$1', ['as' => 'admin-catalog-category-edit']);
    $routes->post('categories/(:num)', 'CategoryController::update/$1', ['as' => 'admin-catalog-category-update']);
    $routes->post('categories/(:num)/delete', 'CategoryController::delete/$1', ['as' => 'admin-catalog-category-delete']);
    $routes->post('categories/(:num)/active', 'CategoryController::active/$1', ['as' => 'admin-catalog-category-active']);
    $routes->get('categories/(:num)/products', 'CategoryController::products/$1', ['as' => 'admin-catalog-category-products']);
    $routes->post('categories/(:num)/products', 'CategoryController::orderProducts/$1', ['as' => 'admin-catalog-category-products-order']);

    $routes->get('seo-preview', 'SeoController::preview', ['as' => 'admin-catalog-seo-preview']);
    $routes->get('rich-text-preview', 'RichTextController::preview', ['as' => 'admin-catalog-rich-text-preview']);

    $routes->get('options', 'OptionController::index', ['as' => 'admin-catalog-options']);
    $routes->get('options/new', 'OptionController::new', ['as' => 'admin-catalog-option-new']);
    $routes->post('options', 'OptionController::create', ['as' => 'admin-catalog-option-create']);
    $routes->get('options/(:num)', 'OptionController::edit/$1', ['as' => 'admin-catalog-option-edit']);
    $routes->post('options/(:num)', 'OptionController::update/$1', ['as' => 'admin-catalog-option-update']);
    $routes->post('options/(:num)/delete', 'OptionController::delete/$1', ['as' => 'admin-catalog-option-delete']);
    $routes->get('options/(:num)/values/new', 'OptionController::newValue/$1', ['as' => 'admin-catalog-option-value-new']);
    $routes->post('options/(:num)/values', 'OptionController::createValue/$1', ['as' => 'admin-catalog-option-value-create']);
    $routes->get('options/(:num)/values/(:num)', 'OptionController::editValue/$1/$2', ['as' => 'admin-catalog-option-value-edit']);
    $routes->post('options/(:num)/values/(:num)', 'OptionController::updateValue/$1/$2', ['as' => 'admin-catalog-option-value-update']);
    $routes->post('options/(:num)/values/(:num)/delete', 'OptionController::deleteValue/$1/$2', ['as' => 'admin-catalog-option-value-delete']);
});
