<?php

declare(strict_types=1);

/**
 * Any error in production (display_errors off). The development view with
 * the trace is error_exception.php. The exception's message is never shown.
 *
 * @var int|null $code HTTP status code from the exception handler
 */
$statusCode    = isset($code) && is_int($code) && $code >= 400 && $code <= 599 ? $code : 500;
$statusTitle   = lang('ErrorPages.errorTitle');
$statusMessage = lang('ErrorPages.errorMessage');

include __DIR__ . DIRECTORY_SEPARATOR . '_page.php';
