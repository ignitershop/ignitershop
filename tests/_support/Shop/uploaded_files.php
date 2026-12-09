<?php

declare(strict_types=1);

/*
 * Lets UploadedFile::isValid() accept the files a feature test put into
 * $_FILES (Tests\Support\Shop\FakeUploads); everything else still goes
 * through PHP's own check. UploadedFile calls is_uploaded_file() without a
 * leading backslash, so PHP looks in its namespace first. Required by the
 * test files that upload, which PHPUnit loads before running any test.
 */

namespace CodeIgniter\HTTP\Files;

use Tests\Support\Shop\FakeUploads;

if (! function_exists(__NAMESPACE__ . '\is_uploaded_file')) {
    function is_uploaded_file(string $filename): bool
    {
        return FakeUploads::isUploaded($filename) || \is_uploaded_file($filename);
    }
}
