<?php

declare(strict_types=1);

namespace IgniterShop\Media\Libraries;

use CodeIgniter\HTTP\DownloadResponse;
use Override;

/**
 * A stored file as a response: streamed from the store in 1 MB chunks,
 * a byte range of it (206) or nothing at all (304, 416, HEAD).
 *
 * It is a DownloadResponse, so the framework sends it as it is: the app's
 * page Content-Security-Policy is not added (FileServer sets the file's own)
 * and the body is not read into memory. Every header is set up front by
 * FileServer, so what a test sees is what is sent.
 *
 * @internal
 */
final class FileResponse extends DownloadResponse
{
    /**
     * @var resource|null
     */
    private $stream;

    private int $offset = 0;
    private int $length = 0;

    /**
     * @param string $filename the name the file is sent with
     *
     * @not-deprecated only the parent's $config parameter is
     */
    public function __construct(string $filename)
    {
        // The framework marks the whole Response constructor deprecated for
        // its unused $config parameter; DownloadResponse passes it itself.
        parent::__construct($filename, false); // @phpstan-ignore method.deprecated
    }

    /**
     * The bytes to send: $length bytes from $offset of the stream.
     *
     * @param resource $stream
     */
    public function setStream($stream, int $offset, int $length): static
    {
        $this->stream = $stream;
        $this->offset = $offset;
        $this->length = $length;

        return $this;
    }

    /**
     * Unlike a plain download, a file answers 206, 304 or 416 too.
     */
    #[Override]
    public function setStatusCode(int $code, string $reason = '')
    {
        $this->statusCode = $code;
        $this->reason     = $reason;

        return $this;
    }

    #[Override]
    public function getContentLength(): int
    {
        return $this->stream === null ? 0 : $this->length;
    }

    /**
     * The headers are already complete (FileServer).
     */
    #[Override]
    public function buildHeaders()
    {
    }

    #[Override]
    public function sendBody()
    {
        if ($this->stream === null) {
            return $this;
        }

        fseek($this->stream, $this->offset);
        $left = $this->length;

        while ($left > 0 && ! feof($this->stream)) {
            $chunk = fread($this->stream, min(1_048_576, $left));

            if ($chunk === false || $chunk === '') {
                break;
            }

            echo $chunk;
            $left -= strlen($chunk);

            if (ENVIRONMENT !== 'testing') {
                flush();
            }
        }

        fclose($this->stream);
        $this->stream = null;

        return $this;
    }
}
