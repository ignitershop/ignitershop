<?php

declare(strict_types=1);

/**
 * @var string|null $message
 */
$statusCode  = 404;
$statusTitle = lang('ErrorPages.notFoundTitle');

// Outside production the exception's message helps debugging; in
// production it could reveal internals, so the friendly text is shown.
$statusMessage = ENVIRONMENT !== 'production' && isset($message) && $message !== ''
    ? $message
    : lang('ErrorPages.notFoundMessage');

include __DIR__ . DIRECTORY_SEPARATOR . '_page.php';
